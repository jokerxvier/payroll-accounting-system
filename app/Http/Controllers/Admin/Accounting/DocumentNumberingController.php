<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Actions\Accounting\UpdateDocumentNumbering;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\DocumentNumberingRequest;
use App\Models\Pas\InternalNumberCounter;
use App\Models\Pas\InternalNumberSeries;
use App\Models\Pas\School;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DocumentNumberingController extends Controller
{
    public function index(Request $request, InternalDocumentNumberAllocator $numbers): Response
    {
        abort_unless($request->user()?->hasAnyRole(['super-admin', 'platform-admin']) ?? false, 403);
        $school = School::current();
        abort_unless($school instanceof School, 404);
        $year = max(2000, min(2199, $request->integer('year', (int) now()->format('Y'))));
        $rows = [];
        foreach (InternalDocumentNumberAllocator::DEFAULTS as $type => $prefix) {
            $series = InternalNumberSeries::query()->where('type', $type)->first()
                ?? new InternalNumberSeries(['school_id' => $school->id, 'type' => $type, 'prefix' => $prefix, 'padding' => 5, 'reset_annually' => true]);
            $counter = $series->exists ? InternalNumberCounter::query()->where('series_id', $series->id)->where('year', $series->reset_annually ? $year : 0)->first() : null;
            $rows[] = ['type' => $type, 'label' => ['sales' => 'Sales invoices', 'purchase' => 'Supplier bills', 'credit_note' => 'Credit notes', 'payment_acknowledgement' => 'Payment acknowledgements', 'contact_statement' => 'Statements of account'][$type], 'prefix' => $series->prefix, 'padding' => $series->padding, 'reset_annually' => $series->reset_annually, 'next_number' => max($counter->next_number ?? 1, $numbers->nextUnused($series, $series->reset_annually ? $year : 0)), 'year' => $year];
        }

        return Inertia::render('admin/accounting/document-numbering/index', ['series' => $rows, 'year' => $year]);
    }

    public function update(DocumentNumberingRequest $request, UpdateDocumentNumbering $action): RedirectResponse
    {
        try {
            $action->execute(['type' => $request->string('type')->toString(), 'prefix' => $request->string('prefix')->toString(), 'padding' => $request->integer('padding'), 'reset_annually' => $request->boolean('reset_annually'), 'next_number' => $request->integer('next_number'), 'year' => $request->integer('year')]);
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['next_number' => $error->getMessage()]);
        }

        return back()->with('success', 'Future document references updated. Existing references are preserved.');
    }
}
