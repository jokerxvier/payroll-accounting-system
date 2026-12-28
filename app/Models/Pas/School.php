<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Services\CurrencyService;
use App\Services\OrganisationCurrency;
use App\Support\CurrencyFormatter;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\SchoolFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Models\Tenant;

/**
 * Tenant registry row — one per LMS deployment that this central payroll
 * instance serves. Extends Spatie's Tenant base so the package's tenant
 * resolution + queue + scheduler integration "just works" once Phase C
 * registers a TenantFinder and the SwitchLmsConnection task.
 *
 * Encryption: `lms_db_password` round-trips through Laravel's `encrypted`
 * cast so credentials are never readable in tinker / DB dumps. Tied to
 * APP_KEY — rotating APP_KEY without re-encrypting will brick stored
 * passwords. Standard Laravel encryption caveat.
 *
 * The `getDatabaseName()` override returns `lms_db_database` so Spatie's
 * default tenant tasks (we don't register them, but Phase C's custom
 * SwitchLmsConnection task reads via the same accessor) can resolve the
 * LMS DB name uniformly.
 *
 * Connection: lives on the default `mysql` connection (the central
 * payroll DB). The Spatie base class would otherwise route reads through
 * a "landlord" connection — we intentionally use the default by leaving
 * `landlord_database_connection_name` null in config/multitenancy.php.
 *
 * @property int $id
 * @property string $base_currency
 * @property string $currency_display
 * @property ?CarbonImmutable $currency_locked_at
 * @property string $name
 * @property string $slug
 * @property ?string $domain
 * @property string $lms_db_host
 * @property int $lms_db_port
 * @property string $lms_db_database
 * @property string $lms_db_username
 * @property string $lms_db_password
 * @property string $lms_db_charset
 * @property ?string $email
 * @property string $invoice_title
 * @property string $tax_id_label
 * @property ?string $logo_path
 * @property bool $is_active
 * @property ?CarbonImmutable $books_opened_on
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class School extends Tenant
{
    use Auditable;

    /** @use HasFactory<SchoolFactory> */
    use HasFactory;

    protected $table = 'pas_schools';

    protected $attributes = ['base_currency' => 'PHP', 'currency_display' => 'code', 'currency_locked_at' => null, 'invoice_title' => 'sales_invoice', 'tax_id_label' => 'TIN'];

    /** What a school may call the document it bills with. */
    public const INVOICE_TITLES = ['sales_invoice' => 'Sales invoice', 'tax_invoice' => 'Tax invoice'];

    /** @var list<string> TIN in the Philippines, TRN in the UAE. */
    public const TAX_ID_LABELS = ['TIN', 'TRN'];

    /** @var list<string> */
    protected $fillable = [
        'name',
        'base_currency',
        'currency_display',
        'registered_name',
        'tin',
        'invoice_title',
        'tax_id_label',
        'business_address',
        'email',
        'logo_path',
        'books_opened_on',
        'slug',
        'domain',
        'lms_db_host',
        'lms_db_port',
        'lms_db_database',
        'lms_db_username',
        'lms_db_password',
        'lms_db_charset',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'lms_db_password' => 'encrypted',
            'books_opened_on' => 'immutable_date',
            'currency_locked_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'lms_db_port' => 'integer',
        ];
    }

    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        CurrencyFormatter::assertSupported($this->base_currency);
        if (! in_array($this->currency_display, CurrencyFormatter::DISPLAYS, true)) {
            throw ValidationException::withMessages(['currency_display' => 'Choose a valid currency display.']);
        }
        if (! $this->exists) {
            return $this->getConnection()->transaction(function () use ($options): bool {
                if (($auditSchool = self::current()) instanceof self) {
                    OrganisationCurrency::lock($auditSchool->id);
                }
                app(CurrencyService::class)->assertEnabledForSelection($this->base_currency);

                return parent::save($options);
            });
        }
        if (! $this->isDirty('base_currency') && ! $this->isDirty('currency_locked_at')) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            if (($auditSchool = self::current()) instanceof self && $auditSchool->id !== $this->id) {
                OrganisationCurrency::lock($auditSchool->id);
            }
            $current = OrganisationCurrency::lock($this->id);
            if ($current->currency_locked_at !== null && $this->currency_locked_at === null) {
                $this->currency_locked_at = $current->currency_locked_at;
            }
            if ($current->base_currency !== $this->base_currency
                && ($current->currency_locked_at !== null || app(OrganisationCurrency::class)->hasMonetaryData($current))) {
                throw ValidationException::withMessages(['base_currency' => 'Currency is fixed once monetary data has been saved.']);
            }
            if ($current->base_currency !== $this->base_currency) {
                app(CurrencyService::class)->assertEnabledForSelection($this->base_currency);
            }

            return parent::save($options);
        });
    }

    /** @return Factory<self> */
    protected static function newFactory(): Factory
    {
        return SchoolFactory::new();
    }

    /**
     * Returns the LMS database name for this tenant. Phase C's
     * SwitchLmsConnection task reads this when rebinding the `lms`
     * connection for the resolved tenant.
     */
    public function getDatabaseName(): string
    {
        return (string) $this->lms_db_database;
    }

    /**
     * Keep the tenant's LMS database password out of the audit trail.
     *
     * The column is `encrypted` at rest, but an audit row is a second copy
     * of the credential in a table that auditors can export to CSV and PDF.
     * A tenant's database password has no business travelling with a change
     * log, so it is dropped from both the before and after snapshots — the
     * fact that it changed is still visible, because `updated_at` moves and
     * the surrounding columns are recorded.
     *
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return ['lms_db_password'];
    }
}
