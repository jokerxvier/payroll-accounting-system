<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\SaveContactStatement;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\ContactStatementDocuments;
use App\Services\Accounting\Reports\ContactStatementService;
use App\Services\SchoolLogo;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00:00'));
    Storage::fake(SchoolLogo::DISK);
    $this->school = School::current();
    $this->school->update(['registered_name' => 'Original Organisation', 'base_currency' => 'AED', 'currency_display' => 'code']);
    $this->contact = Contact::factory()->create(['name' => 'Original Customer', 'is_customer' => true, 'is_supplier' => true]);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->documents = app(ContactStatementDocuments::class);
});

/** @return array<string, mixed> */
function statementDocumentSnapshot(Contact $contact): array
{
    return [
        'organisation' => ['name' => 'Original Organisation', 'address' => 'Original organisation address', 'email' => 'office@example.test', 'tin' => 'ORG-TIN', 'logo_data_uri' => null],
        'contact' => ['id' => $contact->id, 'name' => $contact->name, 'code' => 'CUSTOMER-01', 'email' => 'payer@example.test', 'address' => 'Original customer address', 'tin' => 'CONTACT-TIN'],
        'opening' => ['unpaid_centavos' => 100_050, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 0, 'net_centavos' => 100_050],
        'closing' => ['unpaid_centavos' => 90_050, 'unapplied_credit_centavos' => 30_025, 'advance_centavos' => 12_525, 'net_centavos' => 47_500],
        'activity' => [
            ['id' => 'invoice:1', 'date' => '2026-11-01', 'type' => 'invoice', 'reference' => 'INV-001', 'description' => 'Invoice issued', 'increase_centavos' => 110_000, 'decrease_centavos' => 0, 'running_balance_centavos' => 210_050],
            ['id' => 'payment:1', 'date' => '2026-11-02', 'type' => 'payment', 'reference' => 'PAY-001', 'description' => 'Payment received', 'increase_centavos' => 0, 'decrease_centavos' => 110_000, 'running_balance_centavos' => 100_050, 'fee_centavos' => 2_500],
            ['id' => 'credit:1', 'date' => '2026-11-03', 'type' => 'credit_note', 'reference' => 'CN-001', 'description' => 'Credit issued', 'increase_centavos' => 0, 'decrease_centavos' => 40_025, 'running_balance_centavos' => 60_025],
            ['id' => 'allocation:1', 'date' => '2026-11-04', 'type' => 'credit_allocation', 'reference' => 'CN-001', 'description' => 'Credit applied to INV-001', 'increase_centavos' => 0, 'decrease_centavos' => 0, 'running_balance_centavos' => 60_025],
            ['id' => 'payment:2', 'date' => '2026-11-05', 'type' => 'payment', 'reference' => 'ADV-001', 'description' => 'Advance received', 'increase_centavos' => 0, 'decrease_centavos' => 12_525, 'running_balance_centavos' => 47_500],
        ],
        'invoices' => [['id' => 1, 'number' => 'INV-001', 'issue_date' => '2026-11-01', 'due_date' => '2026-11-30', 'original_centavos' => 210_050, 'paid_centavos' => 110_000, 'credited_centavos' => 10_000, 'due_centavos' => 90_050, 'is_opening_item' => false]],
        'credits' => [['id' => 1, 'number' => 'CN-001', 'issue_date' => '2026-11-03', 'total_centavos' => 40_025, 'applied_centavos' => 10_000, 'available_centavos' => 30_025]],
        'advances' => [['payment_id' => 2, 'reference' => 'ADV-001', 'payment_date' => '2026-11-05', 'amount_centavos' => 12_525]],
        'warnings' => ['Internal reconciliation note'], 'blocking_errors' => [], 'source_fingerprint' => str_repeat('a', 64),
        'evidence' => ['account_id' => 99, 'internal_note' => 'Internal posting evidence'],
    ];
}

/** @param array<string, mixed> $attributes */
function issueStatementDocument(Contact $contact, User $actor, array $attributes = []): ContactStatement
{
    return DB::transaction(function () use ($contact, $actor, $attributes): ContactStatement {
        $statement = ContactStatement::factory()->create(array_replace([
            'school_id' => $contact->school_id, 'contact_id' => $contact->id, 'type' => 'customer',
            'number' => 'ST-2026-'.Str::random(8), 'from_date' => '2026-11-01', 'to_date' => '2026-11-30',
            'issued_at' => now(), 'issued_by_user_id' => $actor->id, 'currency' => 'AED', 'currency_display' => 'code',
            'source_fingerprint' => str_repeat('a', 64), 'creation_key' => (string) Str::uuid(),
            'snapshot' => statementDocumentSnapshot($contact),
        ], $attributes));
        app(ContactStatementDocuments::class)->captureIssued($statement);

        return $statement;
    });
}

function readStatementWorkbook(string $bytes): Spreadsheet
{
    $path = tempnam(sys_get_temp_dir(), 'statement-xlsx-');
    if ($path === false) {
        throw new RuntimeException('A temporary workbook file could not be created.');
    }
    try {
        file_put_contents($path, $bytes);

        return IOFactory::createReader('Xlsx')->load($path);
    } finally {
        unlink($path);
    }
}

it('saves both encrypted documents from the same exact statement projection', function (): void {
    $statement = issueStatementDocument($this->contact, $this->actor);
    $archive = ContactStatementArchive::query()->sole();
    $metadata = $this->documents->metadata($statement);
    $html = view('contact-statements.pdf', ['document' => $metadata])->render();
    $workbook = readStatementWorkbook($this->documents->bytes($statement, 'xlsx'));
    $text = json_encode($workbook->getActiveSheet()->toArray(), JSON_THROW_ON_ERROR);
    expect($this->documents->bytes($statement, 'pdf'))->toStartWith('%PDF-')
        ->and($archive->pdf_sha256)->toBe(hash('sha256', $this->documents->bytes($statement, 'pdf')))
        ->and($archive->xlsx_sha256)->toBe(hash('sha256', $this->documents->bytes($statement, 'xlsx')))
        ->and($metadata)->not->toHaveKeys(['warnings', 'blocking_errors', 'evidence', 'source_fingerprint'])
        ->and($metadata['activity'][1])->not->toHaveKeys(['id', 'fee_centavos'])
        ->and($html)->toContain('AED 1,000.50', 'AED 900.50', 'AED 300.25', 'AED 125.25', 'AED 475.00', 'INV-001', 'CN-001', 'ADV-001')
        ->not->toContain('Internal reconciliation note', 'Internal posting evidence', '2,500', '25.00')
        ->and($text)->toContain('1000.50', '900.50', '300.25', '125.25', '475.00', 'INV-001', 'CN-001', 'ADV-001')
        ->not->toContain('Internal reconciliation note', 'Internal posting evidence', 'fee_centavos')
        ->and($workbook->getProperties()->getDescription())->toContain('Currency: AED', 'exact decimal text')
        ->and($archive->getRawOriginal('metadata'))->not->toContain('Original Customer')
        ->and($archive->getRawOriginal('pdf_content'))->not->toBe($archive->pdf_content)
        ->and($archive->getRawOriginal('xlsx_content'))->not->toBe($archive->xlsx_content)
        ->and($archive->statement->id)->toBe($statement->id);
});

it('identifies advances without a supplied payment reference in both saved documents', function (): void {
    $snapshot = statementDocumentSnapshot($this->contact);
    $snapshot['advances'][0]['reference'] = null;
    $statement = issueStatementDocument($this->contact, $this->actor, ['snapshot' => $snapshot]);
    $metadata = $this->documents->metadata($statement);
    $html = view('contact-statements.pdf', ['document' => $metadata])->render();
    $rows = readStatementWorkbook($this->documents->bytes($statement, 'xlsx'))->getActiveSheet()->toArray();
    expect($metadata['advances'][0]['reference'])->toBe('PAY-2')
        ->and($metadata['advances'][0])->not->toHaveKey('payment_id')
        ->and($html)->toContain('PAY-2')
        ->and(json_encode($rows, JSON_THROW_ON_ERROR))->toContain('PAY-2');
});

it('preserves exact issued bytes and logo after branding contact and display changes', function (): void {
    $logos = app(SchoolLogo::class);
    $this->school->update(['logo_path' => $logos->store($this->school, UploadedFile::fake()->image('original.png'))]);
    $snapshot = statementDocumentSnapshot($this->contact);
    $snapshot['organisation']['logo_data_uri'] = $logos->dataUri($this->school);
    $statement = issueStatementDocument($this->contact, $this->actor, ['snapshot' => $snapshot]);
    $pdf = $this->documents->bytes($statement, 'pdf');
    $xlsx = $this->documents->bytes($statement, 'xlsx');
    $this->school->update(['registered_name' => 'Changed Organisation', 'currency_display' => 'hidden', 'logo_path' => $logos->store($this->school, UploadedFile::fake()->image('new.png'))]);
    $this->contact->update(['name' => 'Changed contact']);
    expect($this->documents->bytes($statement, 'pdf'))->toBe($pdf)
        ->and($this->documents->bytes($statement, 'xlsx'))->toBe($xlsx)
        ->and($this->documents->metadata($statement)['organisation']['name'])->toBe('Original Organisation')
        ->and($this->documents->metadata($statement)['contact']['name'])->toBe('Original Customer')
        ->and($this->documents->metadata($statement)['currency_display'])->toBe('code')
        ->and(readStatementWorkbook($xlsx)->getActiveSheet()->getDrawingCollection())->toHaveCount(1);
    expect(fn () => ContactStatementArchive::query()->sole()->update(['pdf_sha256' => str_repeat('0', 64)]))->toThrow(DomainException::class)
        ->and(fn () => ContactStatementArchive::query()->sole()->delete())->toThrow(DomainException::class);
});

it('retains the original pair when later backdated activity changes a newly issued version', function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'STATEMENT-DOC-2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $from = CarbonImmutable::parse('2026-11-01');
    $to = CarbonImmutable::parse('2026-11-30');
    $preview = app(ContactStatementService::class)->build($this->contact, 'customer', $from, $to);
    $statement = app(SaveContactStatement::class)->execute($this->contact, 'customer', $from, $to, $this->actor->id, $preview['source_fingerprint'], (string) Str::uuid());
    $pdf = $this->documents->bytes($statement, 'pdf');
    $xlsx = $this->documents->bytes($statement, 'xlsx');
    $invoice = Invoice::factory()->create(['contact_id' => $this->contact->id, 'issue_date' => '2026-11-15']);
    InvoiceLine::factory()->forInvoice($invoice)->create([
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id,
        'quantity' => '1.0000', 'unit_price_centavos' => 100_050, 'tax_rate_id' => null,
    ]);
    app(ApproveInvoice::class)->execute($invoice, $this->actor->id);
    $preview = app(ContactStatementService::class)->build($this->contact, 'customer', $from, $to);
    $replacement = app(SaveContactStatement::class)->execute($this->contact, 'customer', $from, $to, $this->actor->id, $preview['source_fingerprint'], (string) Str::uuid());
    expect($replacement->number)->not->toBe($statement->number)
        ->and($this->documents->bytes($statement, 'pdf'))->toBe($pdf)
        ->and($this->documents->bytes($statement, 'xlsx'))->toBe($xlsx)
        ->and($this->documents->metadata($statement)['closing']['net_centavos'])->toBe(0)
        ->and($this->documents->metadata($replacement)['closing']['net_centavos'])->toBe(100_050)
        ->and(ContactStatementArchive::query()->count())->toBe(2);
});

it('states supplier signs and advances without changing their amounts', function (): void {
    $snapshot = statementDocumentSnapshot($this->contact);
    $snapshot['opening'] = ['unpaid_centavos' => 0, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 0, 'net_centavos' => 0];
    $snapshot['closing'] = ['unpaid_centavos' => 0, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 10_050, 'net_centavos' => -10_050];
    $snapshot['activity'] = [
        ['date' => '2026-11-01', 'type' => 'bill', 'reference' => 'BILL-001', 'description' => 'Supplier bill', 'increase_centavos' => 200_050, 'decrease_centavos' => 0, 'running_balance_centavos' => 200_050],
        ['date' => '2026-11-02', 'type' => 'payment', 'reference' => 'PAY-SUPPLIER', 'description' => 'Supplier payment', 'increase_centavos' => 0, 'decrease_centavos' => 210_100, 'running_balance_centavos' => -10_050],
    ];
    $snapshot['invoices'] = [];
    $snapshot['credits'] = [];
    $snapshot['advances'] = [['reference' => 'PAY-SUPPLIER', 'payment_date' => '2026-11-02', 'amount_centavos' => 10_050]];
    $statement = issueStatementDocument($this->contact, $this->actor, ['type' => 'supplier', 'snapshot' => $snapshot]);
    $html = view('contact-statements.pdf', ['document' => $this->documents->metadata($statement)])->render();
    $text = json_encode(readStatementWorkbook($this->documents->bytes($statement, 'xlsx'))->getActiveSheet()->toArray(), JSON_THROW_ON_ERROR);
    expect($html)->toContain('Supplier statement', 'Unpaid bills', 'owed by the organisation to the supplier', '-AED 100.50', 'AED 2,101.00')
        ->and($text)->toContain('Supplier statement', '-100.50', '2101.00', 'organisation owes the supplier');
});

it('always identifies currency even when amounts use hidden display', function (string $currency, string $display, string $expected): void {
    $statement = issueStatementDocument($this->contact, $this->actor, ['currency' => $currency, 'currency_display' => $display]);
    $html = view('contact-statements.pdf', ['document' => $this->documents->metadata($statement)])->render();
    expect($html)->toContain('Currency: '.$currency, $expected)
        ->and(readStatementWorkbook($this->documents->bytes($statement, 'xlsx'))->getProperties()->getDescription())->toContain('Currency: '.$currency);
})->with([['PHP', 'code', 'PHP 475.00'], ['USD', 'symbol', '$475.00'], ['AED', 'hidden', '>475.00<']]);

it('binds spreadsheet strings safely and preserves cents above Excel numeric precision', function (): void {
    $snapshot = statementDocumentSnapshot($this->contact);
    $snapshot['contact']['name'] = '=HYPERLINK("https://example.invalid","Click")';
    $snapshot['activity'][0]['reference'] = '+SUM(1,2)';
    $snapshot['activity'][0]['description'] = '=1+1';
    $snapshot['closing']['net_centavos'] = 9_000_000_000_000_001;
    $statement = issueStatementDocument($this->contact, $this->actor, ['snapshot' => $snapshot]);
    $sheet = readStatementWorkbook($this->documents->bytes($statement, 'xlsx'))->getActiveSheet();
    $found = [];
    foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
        $cell = $sheet->getCell($coordinate);
        expect($cell->getDataType())->not->toBe(DataType::TYPE_FORMULA);
        if (in_array($cell->getValue(), [$snapshot['contact']['name'], '+SUM(1,2)', '=1+1', '90000000000000.01'], true)) {
            expect($cell->getDataType())->toBe(DataType::TYPE_STRING);
            $found[] = $cell->getValue();
        }
    }
    expect($found)->toContain($snapshot['contact']['name'], '+SUM(1,2)', '=1+1', '90000000000000.01');
});

it('downloads each original artifact with a safe filename and private response', function (string $format, string $mime): void {
    $statement = issueStatementDocument($this->contact, $this->actor);
    $response = $this->documents->download($statement, $format);
    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe($mime)
        ->and($response->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($response->getContent())->toBe($this->documents->bytes($statement, $format));
    $statement->number = 'ST/2026 "one"';
    expect($this->documents->filename($statement, $format))->toBe('statement-ST-2026--one-.'.$format);
})->with([['pdf', 'application/pdf'], ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']]);

it('refuses missing archives foreign tenant contexts and unsupported formats', function (): void {
    $statement = issueStatementDocument($this->contact, $this->actor);
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->documents->bytes($statement, 'pdf'))->toThrow(DomainException::class)
        ->and(fn () => $this->documents->metadata($statement))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $this->documents->bytes($statement, 'xlsx'))->toThrow(DomainException::class);
    $this->school->makeCurrent();
    expect(fn () => $this->documents->bytes($statement, 'csv'))->toThrow(DomainException::class, 'PDF or Excel');
    DB::table('pas_contact_statement_archives')->delete();
    expect(fn () => $this->documents->bytes($statement, 'pdf'))->toThrow(DomainException::class, 'cannot be reconstructed')
        ->and(fn () => $this->documents->metadata($statement))->toThrow(DomainException::class, 'cannot be reconstructed')
        ->and(fn () => $this->documents->captureIssued($statement->fresh()))->toThrow(DomainException::class, 'original creation transaction');
});

it('fails closed when either archived artifact is corrupt', function (string $format, string $corruption): void {
    $statement = issueStatementDocument($this->contact, $this->actor);
    DB::table('pas_contact_statement_archives')->update($corruption === 'hash'
        ? [$format.'_sha256' => str_repeat('0', 64)]
        : [$format.'_content' => 'not encrypted']);
    expect(fn () => $this->documents->bytes($statement, $format))->toThrow(DomainException::class, 'integrity check');
})->with([['pdf', 'hash'], ['xlsx', 'hash'], ['pdf', 'ciphertext'], ['xlsx', 'ciphertext']]);

it('rolls back statement creation when the second artifact fails', function (): void {
    Excel::shouldReceive('raw')->once()->andThrow(new RuntimeException('Excel generation failed'));
    expect(fn () => issueStatementDocument($this->contact, $this->actor))->toThrow(RuntimeException::class, 'Excel generation failed');
    expect(ContactStatement::query()->count())->toBe(0)->and(ContactStatementArchive::query()->count())->toBe(0);
});

it('rolls back the issued statement and its number when a document cannot be rendered', function (): void {
    $from = CarbonImmutable::parse('2026-11-01');
    $to = CarbonImmutable::parse('2026-11-30');
    $preview = app(ContactStatementService::class)->build($this->contact, 'customer', $from, $to);
    $settingsBefore = DB::table('pas_internal_number_series')->get()->toJson();
    $countersBefore = DB::table('pas_internal_number_counters')->get()->toJson();
    Excel::shouldReceive('raw')->once()->andThrow(new RuntimeException('Excel generation failed'));
    expect(fn () => app(SaveContactStatement::class)->execute($this->contact, 'customer', $from, $to, $this->actor->id, $preview['source_fingerprint'], (string) Str::uuid()))
        ->toThrow(RuntimeException::class, 'Excel generation failed');
    expect(ContactStatement::query()->count())->toBe(0)->and(ContactStatementArchive::query()->count())->toBe(0)
        ->and(DB::table('pas_internal_number_series')->get()->toJson())->toBe($settingsBefore)
        ->and(DB::table('pas_internal_number_counters')->get()->toJson())->toBe($countersBefore);
});

it('renders long activity without losing the final row in either format', function (): void {
    $snapshot = statementDocumentSnapshot($this->contact);
    $snapshot['activity'] = array_map(static fn (int $index): array => [
        'date' => '2026-11-01', 'type' => 'credit_allocation', 'reference' => 'REF-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
        'description' => 'A detailed allocation reference that wraps onto a second line without hiding its amount.',
        'increase_centavos' => 0, 'decrease_centavos' => 0, 'running_balance_centavos' => 100_050,
    ], range(1, 80));
    $statement = issueStatementDocument($this->contact, $this->actor, ['snapshot' => $snapshot]);
    $pdf = $this->documents->bytes($statement, 'pdf');
    $text = json_encode(readStatementWorkbook($this->documents->bytes($statement, 'xlsx'))->getActiveSheet()->toArray(), JSON_THROW_ON_ERROR);
    expect(preg_match_all('#/Type\s*/Page\b#', $pdf))->toBeGreaterThan(1)
        ->and($text)->toContain('REF-001', 'REF-080');
});
