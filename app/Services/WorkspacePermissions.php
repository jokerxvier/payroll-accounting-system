<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\Allowance;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Currency;
use App\Models\Pas\DeductionType;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\Invoice;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentGatewaySetting;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\RecurringInvoice;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Models\Pas\TaxRate;
use App\Models\User;
use App\Policies\Pas\SchoolRoleAssignmentPolicy;
use Illuminate\Contracts\Auth\Access\Gate;

final class WorkspacePermissions
{
    /** @var array<string, list<string>> */
    private const HUB_DESTINATIONS = [
        'payroll/reports' => ['payroll.payroll-summary', 'payroll.employee-history', 'payroll.tax-report'],
        'payroll/settings' => ['payroll.contribution-tables', 'payroll.deduction-types', 'payroll.allowances', 'administration.currencies'],
        'accounting/reports' => ['accounting.invoice-dashboard', 'accounting.credit-note-report', 'accounting.contact-statements', 'accounting.balance-sheet', 'accounting.income-statement', 'accounting.trial-balance', 'accounting.general-ledger', 'accounting.journal-report', 'accounting.tax-report'],
        'accounting/books' => ['accounting.chart-of-accounts', 'accounting.journal', 'accounting.opening-balances', 'accounting.opening-items'],
        'accounting/settings' => ['accounting.tax-rates', 'accounting.periods', 'accounting.document-numbering', 'accounting.payment-gateways', 'administration.currencies'],
        'administration/settings' => ['accounting.organisation', 'administration.school-access', 'administration.schools', 'administration.audit-log', 'administration.currencies'],
    ];

    public function __construct(
        private readonly Gate $gate,
        private readonly SchoolRoleAssignmentPolicy $schoolAccess,
    ) {}

    /** @return array<string, bool> */
    public function forUser(?User $user, ?School $school): array
    {
        if ($user === null || $school === null) {
            return [];
        }

        $gate = $this->gate->forUser($user);
        $ledger = $gate->allows('viewAny', JournalEntry::class);
        $invoices = $gate->allows('viewAny', Invoice::class);
        $opening = $gate->allows('postOpeningBalance', JournalEntry::class);
        $payrollReports = $user->hasAnyRole(['platform-admin', 'super-admin', 'payroll-officer', 'hr']);
        $organisation = $user->hasAnyRole(['platform-admin', 'super-admin']);

        return [
            'directory.employees' => $gate->allows('viewAny', EmployeeProfile::class),
            'payroll.preview' => $gate->allows('payroll.preview'),
            'payroll.runs' => $gate->allows('viewAny', PayrollRun::class),
            'payroll.pay-periods' => $gate->allows('viewAny', PayPeriod::class),
            'payroll.payroll-summary' => $payrollReports,
            'payroll.employee-history' => $payrollReports,
            'payroll.tax-report' => $payrollReports,
            'payroll.contribution-tables' => $gate->allows('viewAny', StatutoryContribution::class),
            'payroll.deduction-types' => $gate->allows('viewAny', DeductionType::class),
            'payroll.allowances' => $gate->allows('viewAny', Allowance::class),
            'accounting.invoices' => $invoices,
            'accounting.credit-notes' => $gate->allows('viewAny', CreditNote::class),
            'accounting.recurring-invoices' => $gate->allows('viewAny', RecurringInvoice::class),
            'accounting.bills' => $invoices,
            'accounting.payments' => $gate->allows('viewAny', Payment::class),
            'accounting.contacts' => $gate->allows('viewAny', Contact::class),
            'accounting.chart-of-accounts' => $gate->allows('viewAny', ChartOfAccount::class),
            'accounting.journal' => $ledger,
            'accounting.dashboard' => $ledger,
            'accounting.invoice-dashboard' => $invoices,
            'accounting.credit-note-report' => $gate->allows('viewAny', CreditNote::class),
            'accounting.contact-statements' => $gate->allows('viewAny', ContactStatement::class),
            'accounting.balance-sheet' => $ledger,
            'accounting.income-statement' => $ledger,
            'accounting.trial-balance' => $ledger,
            'accounting.general-ledger' => $ledger,
            'accounting.journal-report' => $ledger,
            'accounting.tax-report' => $ledger,
            'accounting.organisation' => $organisation,
            'accounting.document-numbering' => $organisation,
            'accounting.tax-rates' => $gate->allows('viewAny', TaxRate::class),
            'accounting.periods' => $gate->allows('viewAny', AccountingPeriod::class),
            'accounting.opening-balances' => $opening,
            'accounting.opening-items' => $opening,
            'accounting.payment-gateways' => $gate->allows('viewAny', PaymentGatewaySetting::class),
            'administration.audit-log' => $user->hasAnyRole(['platform-admin', 'super-admin', 'auditor']),
            'administration.schools' => $gate->allows('viewAny', School::class),
            'administration.currencies' => $gate->allows('viewAny', Currency::class),
            'administration.school-access' => $this->schoolAccess->viewAny($user, $school),
        ];
    }

    public function hasHub(string $workspace, string $section): bool
    {
        return array_key_exists($workspace.'/'.$section, self::HUB_DESTINATIONS);
    }

    /** @param array<string, bool> $permissions */
    public function allowsHub(array $permissions, string $workspace, string $section): bool
    {
        foreach (self::HUB_DESTINATIONS[$workspace.'/'.$section] ?? [] as $destination) {
            if ($permissions[$destination] ?? false) {
                return true;
            }
        }

        return false;
    }
}
