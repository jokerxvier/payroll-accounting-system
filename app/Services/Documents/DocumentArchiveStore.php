<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Pas\CreditNote;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Multitenancy\Models\Tenant;

final class DocumentArchiveStore
{
    public function assertTenant(Invoice|Payslip|CreditNote|PaymentAcknowledgement $document): School
    {
        $school = Tenant::current();

        if (! $school instanceof School || ! $document->exists || (int) $document->getAttribute('school_id') !== $school->id) {
            throw new DomainException('This document does not belong to the current organisation.');
        }

        return $school;
    }

    public function find(Invoice|Payslip|CreditNote|PaymentAcknowledgement $document): ?DocumentArchive
    {
        $school = $this->assertTenant($document);

        return DocumentArchive::query()->where('school_id', $school->id)
            ->where('document_type', $this->documentType($document))
            ->where('document_id', $document->id)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();
    }

    /** @param array<string, mixed> $metadata */
    public function capture(Invoice|Payslip|CreditNote|PaymentAcknowledgement $document, string $html, array $metadata, string $currency, string $display, bool $reconstructed = false): DocumentArchive
    {
        $school = $this->assertTenant($document);

        return DB::transaction(function () use ($school, $document, $html, $metadata, $currency, $display, $reconstructed): DocumentArchive {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();

            if ($existing = $this->find($document)) {
                return $existing;
            }

            $pdf = $this->render($html);

            return DocumentArchive::query()->create([
                'school_id' => $school->id,
                'document_type' => $this->documentType($document),
                'document_id' => $document->id,
                'currency' => $currency,
                'currency_display' => $display,
                'reconstructed' => $reconstructed,
                'html' => $html,
                'metadata' => $metadata,
                'pdf_base64' => base64_encode($pdf),
                'sha256' => hash('sha256', $pdf),
            ]);
        });
    }

    private function documentType(Invoice|Payslip|CreditNote|PaymentAcknowledgement $document): string
    {
        return match (true) {
            $document instanceof Invoice => 'invoice',
            $document instanceof CreditNote => 'credit_note',
            $document instanceof PaymentAcknowledgement => 'payment_ack',
            default => 'payslip',
        };
    }

    public function bytes(DocumentArchive $archive, bool $voided = false): string
    {
        $school = Tenant::current();
        if (! $school instanceof School || $archive->school_id !== $school->id) {
            throw new DomainException('This archive does not belong to the current organisation.');
        }

        $bytes = base64_decode($archive->pdf_base64, true);
        if ($bytes === false || ! hash_equals($archive->sha256, hash('sha256', $bytes))) {
            throw new DomainException('The issued document archive failed its integrity check.');
        }

        // Preserve the original artifact, but never present a voided issue as valid.
        return $voided
            ? $this->render(str_replace('<body>', '<body><p style="border:2px solid #b91c1c;padding:8px;color:#b91c1c">VOID — retained copy of the original document. This document is no longer valid.</p>', $archive->html))
            : $bytes;
    }

    public function render(string $html): string
    {
        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadHTML($html)->setPaper('a4')->output();
    }
}
