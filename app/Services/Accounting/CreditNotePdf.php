<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use App\Services\SchoolLogo;
use App\Support\CurrencyFormatter;
use DomainException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class CreditNotePdf
{
    public function __construct(private readonly DocumentArchiveStore $archives, private readonly SchoolLogo $logos) {}

    public function captureIssued(CreditNote $note): void
    {
        $school = $this->archives->assertTenant($note);
        DB::transaction(function () use ($school, $note): void {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $current = CreditNote::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($note->id);
            if (! $current->isApproved()) {
                throw new DomainException('Only approved credit notes can be issued.');
            }
            $this->archive($current, false);
        });
    }

    public function bytes(CreditNote $note): string
    {
        $school = $this->archives->assertTenant($note);

        return DB::transaction(function () use ($note, $school): string {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $current = CreditNote::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($note->id);
            if ($current->status === CreditNote::STATUS_DRAFT) {
                return $this->archives->render(view('credit-notes.pdf', $this->viewData($current))->render());
            }

            return $this->archives->bytes($this->archive($current, true), $current->status === CreditNote::STATUS_VOIDED);
        });
    }

    public function download(CreditNote $note): Response
    {
        return response($this->bytes($note), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($note).'"',
        ]);
    }

    public function filename(CreditNote $note): string
    {
        $number = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) ($note->number ?? $note->id));

        return 'credit-note-'.$number.($note->status === CreditNote::STATUS_DRAFT ? '-draft' : '').'.pdf';
    }

    /** @return array<string, mixed> */
    public function metadata(CreditNote $note): array
    {
        $this->archives->assertTenant($note);
        if ($note->status !== CreditNote::STATUS_DRAFT && ($archive = $this->archives->find($note))) {
            return $archive->metadata;
        }

        return $this->viewData($note)['document'];
    }

    private function archive(CreditNote $note, bool $reconstructed): DocumentArchive
    {
        if ($archive = $this->archives->find($note)) {
            return $archive;
        }
        $data = $this->viewData($note);
        $data['documentNotice'] = $reconstructed
            ? 'Reconstructed copy — the original issued appearance was not archived. Archived on '.now()->toDateString().'.'
            : null;

        return $this->archives->capture($note, view('credit-notes.pdf', $data)->render(),
            $data['document'], $note->currency, $data['document']['currency_display'], $reconstructed);
    }

    /** @return array<string, mixed> */
    private function viewData(CreditNote $note): array
    {
        $tenant = $this->archives->assertTenant($note);
        $school = School::query()->findOrFail($tenant->id);
        $note->load(['sourceInvoice', 'contact', 'lines']);
        if ($note->sourceInvoice === null || $note->contact === null
            || (int) $note->sourceInvoice->getAttribute('school_id') !== $school->id
            || (int) $note->contact->getAttribute('school_id') !== $school->id) {
            throw new DomainException('Credit note parties must belong to the current organisation.');
        }

        return [
            'note' => $note,
            'school' => $school,
            'logo' => $this->logos->dataUri($school),
            'documentNotice' => null,
            'document' => [
                'school_name' => $school->registered_name ?: $school->name,
                'school_email' => $school->email,
                'logo_url' => $this->logos->absoluteUrl($school),
                'payer_name' => $note->contact->name,
                'number' => $note->number ?? ('Credit note #'.$note->id),
                'source_invoice_number' => $note->sourceInvoice->number ?? ('Invoice #'.$note->sourceInvoice->id),
                'issue_date' => $note->issue_date->format('j F Y'),
                'total_centavos' => $note->total_centavos,
                'currency' => $note->currency,
                'currency_display' => $note->status === CreditNote::STATUS_DRAFT
                    ? $school->currency_display
                    : ($note->currency_display ?? CurrencyFormatter::display()),
                'filename' => $this->filename($note),
            ],
        ];
    }
}
