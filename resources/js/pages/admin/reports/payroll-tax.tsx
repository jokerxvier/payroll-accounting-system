import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Percent } from 'lucide-react';
import { ReportExportMenu } from '@/components/admin/report-export-menu';
import { TaxReportFilters } from '@/components/admin/tax-report-filters';
import { TaxReportSummary } from '@/components/admin/tax-report-summary';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { formatDate } from '@/lib/format-date';
import { employeeHistory, payrollTax } from '@/routes/admin/reports';
import { exportMethod as exportTax } from '@/routes/admin/reports/payroll-tax';
import { show as workspaceHub } from '@/routes/admin/workspaces';
import type { PayrollTaxReportProps, PayrollTaxRow } from '@/types/tax-report';

const money = (centavos: number) => (
    <Money amount={centavos / 100} signed className="text-inherit" />
);

const columns: ColumnDef<PayrollTaxRow>[] = [
    {
        accessorKey: 'full_name',
        header: 'Employee',
        cell: ({ row }) => (
            <div className="max-w-64 min-w-40 break-words whitespace-normal">
                <Link
                    href={employeeHistory({
                        query: { employee: row.original.lms_staff_id },
                    })}
                    className="font-medium underline underline-offset-4"
                >
                    {row.original.full_name}
                </Link>
                <p className="mt-1 text-xs text-muted-foreground">
                    {row.original.staff_no ??
                        `Staff #${row.original.lms_staff_id}`}
                </p>
            </div>
        ),
    },
    {
        id: 'payslips',
        header: 'Payslips',
        meta: { align: 'right' },
        cell: ({ row }) => row.original.period.payslip_count,
    },
    {
        id: 'taxable_pay',
        header: 'Taxable pay',
        meta: { align: 'right' },
        cell: ({ row }) => money(row.original.period.taxable_income_centavos),
    },
    {
        id: 'employee_tax',
        header: 'Employee tax',
        meta: { align: 'right' },
        cell: ({ row }) => money(row.original.period.employee_tax_centavos),
    },
    {
        id: 'school_tax',
        header: 'School-paid tax',
        meta: { align: 'right' },
        cell: ({ row }) => money(row.original.period.employer_tax_centavos),
    },
    {
        id: 'total_tax',
        header: 'Total tax',
        meta: { align: 'right' },
        cell: ({ row }) => money(row.original.period.total_tax_centavos),
    },
    {
        id: 'ytd_tax',
        header: 'YTD total tax',
        meta: { align: 'right' },
        cell: ({ row }) => money(row.original.ytd.total_tax_centavos),
    },
];

export default function PayrollTaxReport({
    filters,
    report,
    rows,
}: PayrollTaxReportProps) {
    const { totals, ytd_totals: ytd } = report;
    const exportUrl = exportTax({
        query: { from: filters.from, to: filters.to },
    }).url;
    const ytdRange = `${formatDate(report.ytd_from)} – ${formatDate(report.ytd_to)}`;

    return (
        <RecordCurrency currency={report.currency}>
            <Head title="Payroll tax report" />
            <PageContainer>
                <PageHeader
                    eyebrow="PAYROLL REPORTS"
                    title="Payroll tax report"
                    description="Review recorded taxable pay and tax from approved and posted payroll runs."
                    actions={
                        <ReportExportMenu
                            baseUrl={exportUrl}
                            formats={['xlsx', 'pdf']}
                        />
                    }
                />

                <TaxReportFilters filters={filters} href={payrollTax().url} />
                <p className="text-sm text-muted-foreground">
                    Payroll period end dates: {formatDate(filters.from)} –{' '}
                    {formatDate(filters.to)} · Amounts in {report.currency}
                </p>
                <TaxReportSummary
                    items={[
                        {
                            label: 'Recorded taxable pay',
                            amount: totals.taxable_income_centavos,
                            description: `${totals.payslip_count} payslips in the selected period.`,
                        },
                        {
                            label: 'Total recorded tax',
                            amount: totals.total_tax_centavos,
                            description:
                                'Employee tax withheld plus tax paid by the school.',
                        },
                        {
                            label: 'Year-to-date total tax',
                            amount: ytd.total_tax_centavos,
                            description: ytdRange,
                        },
                    ]}
                />

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Tax by employee</CardTitle>
                        <p className="text-sm text-muted-foreground">
                            {report.employee_count} employees with payroll in
                            the selected period or year to date. All columns
                            show the selected period except YTD total tax.
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Year to date: {ytdRange}. Employees with only
                            earlier payroll show zero for the selected period.
                        </p>
                    </CardHeader>
                    <CardContent className="min-w-0">
                        <DataTable
                            columns={columns}
                            data={rows.data}
                            paginator={rows}
                            rowKey={(row) => row.employee_profile_id}
                            density="compact"
                            className="min-w-0"
                            onPageChange={(page) =>
                                router.get(
                                    payrollTax().url,
                                    { ...filters, page },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                            empty={{
                                icon: Percent,
                                title: 'No recorded payroll tax figures',
                                description:
                                    'No approved or posted payroll falls in this period or its year-to-date range. Try another date range.',
                            }}
                        />
                    </CardContent>
                </Card>

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Totals across all pages</CardTitle>
                        <p className="text-sm text-muted-foreground">
                            Employee tax is withheld from pay. School-paid tax
                            is paid by the employer.
                        </p>
                    </CardHeader>
                    <CardContent className="grid min-w-0 grid-cols-1 gap-6 md:grid-cols-2">
                        <dl className="min-w-0 space-y-3">
                            <dt className="font-medium">Selected period</dt>
                            <Total
                                label="Gross pay"
                                amount={totals.gross_pay_centavos}
                            />
                            <Total
                                label="Taxable pay"
                                amount={totals.taxable_income_centavos}
                            />
                            <Total
                                label="Employee tax withheld"
                                amount={totals.employee_tax_centavos}
                            />
                            <Total
                                label="School-paid tax"
                                amount={totals.employer_tax_centavos}
                            />
                            <Total
                                label="Total tax"
                                amount={totals.total_tax_centavos}
                            />
                        </dl>
                        <dl className="min-w-0 space-y-3">
                            <dt className="font-medium">
                                Year to date · {ytd.payslip_count} payslips
                            </dt>
                            <Total
                                label="Gross pay"
                                amount={ytd.gross_pay_centavos}
                            />
                            <Total
                                label="Taxable pay"
                                amount={ytd.taxable_income_centavos}
                            />
                            <Total
                                label="Employee tax withheld"
                                amount={ytd.employee_tax_centavos}
                            />
                            <Total
                                label="School-paid tax"
                                amount={ytd.employer_tax_centavos}
                            />
                            <Total
                                label="Total tax"
                                amount={ytd.total_tax_centavos}
                            />
                        </dl>
                    </CardContent>
                </Card>

                <div className="rounded-lg border bg-muted/30 p-4 text-sm leading-relaxed text-muted-foreground">
                    Figures come from saved payroll calculations for approved
                    and posted runs, using each payroll period’s end date.
                    Draft, prepared and voided runs are excluded. Year-to-date
                    figures run from 1 January of the selected end date’s year
                    through that end date. This report does not recalculate tax
                    or apply country-specific filing rules.
                </div>
            </PageContainer>
        </RecordCurrency>
    );
}

function Total({ label, amount }: { label: string; amount: number }) {
    return (
        <div className="flex min-w-0 flex-wrap justify-between gap-x-4 gap-y-1 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{money(amount)}</dd>
        </div>
    );
}

PayrollTaxReport.layout = {
    breadcrumbs: [
        {
            title: 'Payroll reports',
            href: workspaceHub(['payroll', 'reports']).url,
        },
        { title: 'Payroll tax report', href: payrollTax().url },
    ],
};
