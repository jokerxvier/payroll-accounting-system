<?php

declare(strict_types=1);

use App\Actions\Accounting\UpdateDocumentNumbering;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('reserves consecutive internal references even before a document is saved', function (): void {
    $numbers = app(InternalDocumentNumberAllocator::class);
    $date = CarbonImmutable::parse('2026-11-01');
    expect(DB::transaction(fn () => $numbers->allocate('credit_note', $date)))->toBe('CN-2026-00001')
        ->and(DB::transaction(fn () => $numbers->allocate('credit_note', $date)))->toBe('CN-2026-00002');
});

it('preserves legacy numbers and continues above the highest saved reference', function (): void {
    $invoice = Invoice::factory()->create(['number' => 'INV-2026-00019', 'type' => 'sales']);
    $number = DB::transaction(fn () => app(InternalDocumentNumberAllocator::class)->allocate('sales', CarbonImmutable::parse('2026-11-01')));
    expect($number)->toBe('INV-2026-00020')->and($invoice->fresh()->number)->toBe('INV-2026-00019');
});

it('configures future references without resetting reserved numbers', function (): void {
    app(UpdateDocumentNumbering::class)->execute(['type' => 'credit_note', 'prefix' => 'CR', 'padding' => 3, 'reset_annually' => false, 'next_number' => 12, 'year' => 2026]);
    $number = DB::transaction(fn () => app(InternalDocumentNumberAllocator::class)->allocate('credit_note', CarbonImmutable::parse('2026-11-01')));
    expect($number)->toBe('CR-012');
    expect(fn () => app(UpdateDocumentNumbering::class)->execute(['type' => 'credit_note', 'prefix' => 'CR', 'padding' => 3, 'reset_annually' => false, 'next_number' => 12, 'year' => 2026]))->toThrow(DomainException::class);
});

it('rolls reference reservations back with their failed transaction', function (): void {
    $numbers = app(InternalDocumentNumberAllocator::class);
    $date = CarbonImmutable::parse('2026-11-01');
    try {
        DB::transaction(function () use ($numbers, $date): void {
            $numbers->allocate('credit_note', $date);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    expect(DB::transaction(fn () => $numbers->allocate('credit_note', $date)))->toBe('CN-2026-00001');
});

it('isolates reference counters by school and issue year', function (): void {
    $numbers = app(InternalDocumentNumberAllocator::class);
    $date = CarbonImmutable::parse('2026-11-01');
    expect(DB::transaction(fn () => $numbers->allocate('credit_note', $date)))->toBe('CN-2026-00001');
    $other = School::factory()->create();
    $other->execute(function () use ($numbers, $date): void {
        expect(DB::transaction(fn () => $numbers->allocate('credit_note', $date)))->toBe('CN-2026-00001');
    });
    expect(DB::transaction(fn () => $numbers->allocate('credit_note', CarbonImmutable::parse('2027-01-01'))))->toBe('CN-2027-00001');
});
