<?php

declare(strict_types=1);

namespace App\Providers;

use App\Repositories\Contracts\AccountingTaxReportRepositoryInterface;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\ContactOverviewRepositoryInterface;
use App\Repositories\Contracts\ContactStatementRepositoryInterface;
use App\Repositories\Contracts\CurrencyRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\PayPeriodRepositoryInterface;
use App\Repositories\Contracts\PayrollRunRepositoryInterface;
use App\Repositories\Contracts\PayrollTaxReportRepositoryInterface;
use App\Repositories\Contracts\SchoolAccessRepositoryInterface;
use App\Repositories\Eloquent\EloquentAccountingTaxReportRepository;
use App\Repositories\Eloquent\EloquentAuditLogRepository;
use App\Repositories\Eloquent\EloquentContactOverviewRepository;
use App\Repositories\Eloquent\EloquentContactStatementRepository;
use App\Repositories\Eloquent\EloquentCurrencyRepository;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use App\Repositories\Eloquent\EloquentPayPeriodRepository;
use App\Repositories\Eloquent\EloquentPayrollRunRepository;
use App\Repositories\Eloquent\EloquentPayrollTaxReportRepository;
use App\Repositories\Eloquent\EloquentSchoolAccessRepository;
use Illuminate\Support\ServiceProvider;

final class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Bind every repository contract to its Eloquent implementation here.
     */
    public function register(): void
    {
        $this->app->bind(PayrollTaxReportRepositoryInterface::class, EloquentPayrollTaxReportRepository::class);
        $this->app->bind(AccountingTaxReportRepositoryInterface::class, EloquentAccountingTaxReportRepository::class);
        $this->app->bind(CurrencyRepositoryInterface::class, EloquentCurrencyRepository::class);
        $this->app->bind(ContactOverviewRepositoryInterface::class, EloquentContactOverviewRepository::class);
        $this->app->bind(SchoolAccessRepositoryInterface::class, EloquentSchoolAccessRepository::class);
        $this->app->bind(ContactStatementRepositoryInterface::class, EloquentContactStatementRepository::class);
        $this->app->bind(
            EmployeeRepositoryInterface::class,
            EloquentEmployeeRepository::class,
        );

        $this->app->bind(
            PayrollRunRepositoryInterface::class,
            EloquentPayrollRunRepository::class,
        );

        $this->app->bind(
            PayPeriodRepositoryInterface::class,
            EloquentPayPeriodRepository::class,
        );

        $this->app->bind(
            AuditLogRepositoryInterface::class,
            EloquentAuditLogRepository::class,
        );
    }
}
