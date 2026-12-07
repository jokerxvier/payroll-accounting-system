<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Exports\ContactStatementExport;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as Writer;
use Maatwebsite\Excel\Facades\Excel;

final class ContactStatementDocuments
{
    public function __construct(private readonly DocumentArchiveStore $pdf, private readonly StringEncrypter $encrypter) {}

    public function captureIssued(ContactStatement $statement): void
    {
        if (DB::transactionLevel() === 0 || ! $statement->wasRecentlyCreated) {
            throw new DomainException('A statement must be archived in its original creation transaction.');
        }
        $current = $this->lockStatement($statement);
        if ($this->findArchive($current) !== null) {
            throw new DomainException('This statement already has its issued copies.');
        }
        $document = $this->issuedMetadata($current);
        $pdf = $this->pdf->render(view('contact-statements.pdf', ['document' => $document])->render());
        $xlsx = Excel::raw(new ContactStatementExport($document), Writer::XLSX);
        if (! str_starts_with($pdf, '%PDF-') || ! str_starts_with($xlsx, 'PK')) {
            throw new DomainException('The statement documents could not be generated.');
        }

        ContactStatementArchive::create([
            'school_id' => $current->school_id, 'contact_statement_id' => $current->id,
            'pdf_content' => base64_encode($pdf), 'pdf_sha256' => hash('sha256', $pdf),
            'xlsx_content' => base64_encode($xlsx), 'xlsx_sha256' => hash('sha256', $xlsx),
            'metadata' => $document,
        ]);
    }

    public function bytes(ContactStatement $statement, string $format): string
    {
        $this->assertFormat($format);

        return DB::transaction(function () use ($statement, $format): string {
            $archive = $this->archive($this->lockStatement($statement));
            try {
                $encoded = $this->encryptedContent($archive, $format);
            } catch (DecryptException $exception) {
                throw new DomainException('The issued statement archive failed its integrity check.', previous: $exception);
            }
            $bytes = base64_decode($encoded, true);
            $hash = $format === 'pdf' ? $archive->pdf_sha256 : $archive->xlsx_sha256;
            if ($bytes === false || ! hash_equals($hash, hash('sha256', $bytes))) {
                throw new DomainException('The issued statement archive failed its integrity check.');
            }

            return $bytes;
        });
    }

    public function download(ContactStatement $statement, string $format): Response
    {
        return response($this->bytes($statement, $format), 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($statement, $format).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function filename(ContactStatement $statement, string $format): string
    {
        $this->assertFormat($format);
        $number = preg_replace('/[^A-Za-z0-9._-]/', '-', $statement->number);

        return 'statement-'.$number.'.'.$format;
    }

    /** @return array<string, mixed> */
    public function metadata(ContactStatement $statement): array
    {
        return DB::transaction(function () use ($statement): array {
            try {
                return $this->archive($this->lockStatement($statement))->metadata;
            } catch (DecryptException $exception) {
                throw new DomainException('The issued statement archive failed its integrity check.', previous: $exception);
            }
        });
    }

    private function assertFormat(string $format): void
    {
        if (! in_array($format, ['pdf', 'xlsx'], true)) {
            throw new DomainException('Choose a PDF or Excel statement.');
        }
    }

    /** @throws DecryptException */
    private function encryptedContent(ContactStatementArchive $archive, string $format): string
    {
        $encrypted = $archive->getRawOriginal($format.'_content');
        if (! is_string($encrypted)) {
            throw new DomainException('The issued statement archive failed its integrity check.');
        }

        return $this->encrypter->decryptString($encrypted);
    }

    private function lockStatement(ContactStatement $statement): ContactStatement
    {
        $school = School::current();
        if (! $school instanceof School || ! $statement->exists || $statement->school_id !== $school->id) {
            throw new DomainException('This statement does not belong to the current organisation.');
        }
        School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();

        return ContactStatement::query()->where('school_id', $school->id)->lockForUpdate()->find($statement->id)
            ?? throw new DomainException('The issued statement is unavailable.');
    }

    private function findArchive(ContactStatement $statement): ?ContactStatementArchive
    {
        return ContactStatementArchive::query()->where('school_id', $statement->school_id)
            ->where('contact_statement_id', $statement->id)->lockForUpdate()->first();
    }

    private function archive(ContactStatement $statement): ContactStatementArchive
    {
        return $this->findArchive($statement)
            ?? throw new DomainException('The original statement archive is unavailable. It cannot be reconstructed.');
    }

    /** @return array<string, mixed> */
    private function issuedMetadata(ContactStatement $statement): array
    {
        $snapshot = $statement->snapshot;

        return [
            'number' => $statement->number, 'type' => $statement->type,
            'title' => $statement->type === 'customer' ? 'Customer statement' : 'Supplier statement',
            'from_date' => $statement->from_date->toDateString(), 'to_date' => $statement->to_date->toDateString(),
            'issued_at' => $statement->issued_at->toIso8601String(),
            'currency' => $statement->currency, 'currency_display' => $statement->currency_display,
            'organisation' => array_intersect_key($snapshot['organisation'], array_flip(['name', 'email', 'address', 'tin', 'logo_data_uri'])),
            'contact' => array_intersect_key($snapshot['contact'], array_flip(['name', 'code', 'email', 'address', 'tin'])),
            'opening' => $this->balance($snapshot['opening']), 'closing' => $this->balance($snapshot['closing']),
            'activity' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
                'date', 'type', 'reference', 'description', 'increase_centavos', 'decrease_centavos', 'running_balance_centavos',
            ])), $snapshot['activity']),
            'invoices' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
                'number', 'issue_date', 'due_date', 'original_centavos', 'paid_centavos', 'credited_centavos', 'due_centavos', 'is_opening_item',
            ])), $snapshot['invoices']),
            'credits' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
                'number', 'issue_date', 'total_centavos', 'applied_centavos', 'available_centavos',
            ])), $snapshot['credits']),
            'advances' => array_map(static fn (array $row): array => [
                'reference' => $row['reference'] ?? 'PAY-'.$row['payment_id'],
                'payment_date' => $row['payment_date'], 'amount_centavos' => $row['amount_centavos'],
            ], $snapshot['advances']),
        ];
    }

    /** @param array<string, int> $balance
     * @return array<string, int>
     */
    private function balance(array $balance): array
    {
        return array_intersect_key($balance, array_flip(['unpaid_centavos', 'unapplied_credit_centavos', 'advance_centavos', 'net_centavos']));
    }
}
