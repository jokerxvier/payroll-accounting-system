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
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { formatDate } from '@/lib/format-date';
import { show as journalEntry } from '@/routes/admin/journal-entries';
import { accountingTax } from '@/routes/admin/reports';
import { exportMethod as exportTax } from '@/routes/admin/reports/accounting-tax';
import { show as workspaceHub } from '@/routes/admin/workspaces';
import type {
    AccountingTaxReportProps,
    AccountingTaxRow,
} from '@/types/tax-report';

const SOURCE_LABELS: Record<AccountingTaxRow['source_type'], string> = {
    sales_invoice: 'Sales invoice',
    purchase_bill: 'Purchase bill',
    credit_note: 'Credit note',
    adjustment: 'Adjustment',
};

const columns: ColumnDef<AccountingTaxRow>[] = [
    {
        accessorKey: 'date',
        header: 'Posting date',
        cell: ({ row }) => (
            <span className="whitespace-nowrap">
                {formatDate(row.original.date)}
            </span>
        ),
    },
    {
        accessorKey: 'entry_number',
        header: 'Journal / reference',
        cell: ({ row }) => (
            <div className="max-w-64 min-w-40 space-y-1 break-words whitespace-normal">
                <Link
                    href={journalEntry(row.original.journal_entry_id)}
                    className="font-medium underline underline-offset-4"
                >
                    {row.original.entry_number}
                </Link>
                {row.original.reference && (
                    <p className="text-xs text-muted-foreground">
                        {row.original.reference}
                    </p>
                )}
                {row.original.description && (
                    <p className="text-xs text-muted-foreground">
                        {row.original.description}
                    </p>
                )}
            </div>
        ),
    },
    {
        accessorKey: 'source_type',
        header: 'Source',
        cell: ({ row }) => (
            <div className="space-y-1">
                <p>{SOURCE_LABELS[row.original.source_type]}</p>
                {row.original.is_reversal && (
                    <Badge variant="outline">Reversal</Badge>
                )}
            </div>
        ),
    },
    {
        accessorKey: 'account_code',
        header: 'Tax account',
        cell: ({ row }) => (
            <div className="max-w-56 min-w-36 break-words whitespace-normal">
                <p className="font-medium">{row.original.account_code}</p>
                <p className="text-xs text-muted-foreground">
                    {row.original.account_name}
                </p>
            </div>
        ),
    },
    {
        accessorKey: 'tax_type',
        header: 'Tax type',
        cell: ({ row }) =>
            row.original.tax_type === 'output' ? 'Output tax' : 'Input tax',
    },
    {
        accessorKey: 'tax_centavos',
        header: 'Tax movement',
        meta: { align: 'right' },
        cell: ({ row }) => (
            <Money
                amount={row.original.tax_centavos / 100}
                signed
                className="text-inherit"
            />
        ),
    },
];

export default function AccountingTaxReport({
    filters,
    report,
}: AccountingTaxReportProps) {
    const { totals, rows, ytd_totals: ytd } = report;
    const exportUrl = exportTax({
        query: { from: filters.from, to: filters.to },
    }).url;

    return (
        <RecordCurrency currency={report.currency}>
            <Head title="Accounting tax report" />
            <PageContainer>
                <PageHeader
                    eyebrow="ACCOUNTING REPORTS"
                    title="Accounting tax report"
                    description="Review recorded output and input tax from posted journal entries."
                    actions={
                        <ReportExportMenu
                            baseUrl={exportUrl}
                            formats={['xlsx', 'pdf']}
                        />
                    }
                />

                <TaxReportFilters
                    filters={filters}
                    href={accountingTax().url}
                />

                <section
                    aria-labelledby="selected-period-heading"
                    className="min-w-0 space-y-3"
                >
                    <h2 id="selected-period-heading" className="font-medium">
                        Selected period
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Posting dates: {formatDate(filters.from)} –{' '}
                        {formatDate(filters.to)} · Amounts in {report.currency}
                    </p>
                    <TaxReportSummary
                        items={[
                            {
                                label: 'Output tax',
                                amount: totals.output_tax_centavos,
                                description:
                                    'Recorded output tax, including credits and reversals.',
                            },
                            {
                                label: 'Input tax',
                                amount: totals.input_tax_centavos,
                                description:
                                    'Recorded input tax, including credits and reversals.',
                            },
                            {
                                label: 'Net tax movement',
                                amount: totals.net_tax_centavos,
                                description:
                                    'Output tax less input tax for this period.',
                            },
                        ]}
                    />
                </section>

                <section
                    aria-labelledby="year-to-date-heading"
                    className="min-w-0 space-y-3"
                >
                    <h2 id="year-to-date-heading" className="font-medium">
                        Year-to-date totals
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Posting dates: {formatDate(report.ytd_from)} –{' '}
                        {formatDate(report.ytd_to)} · {ytd.entry_count} tax
                        entries · Amounts in {report.currency}
                    </p>
                    <TaxReportSummary
                        items={[
                            {
                                label: 'YTD output tax',
                                amount: ytd.output_tax_centavos,
                                description:
                                    'Recorded output tax for the year to date.',
                            },
                            {
                                label: 'YTD input tax',
                                amount: ytd.input_tax_centavos,
                                description:
                                    'Recorded input tax for the year to date.',
                            },
                            {
                                label: 'YTD net tax movement',
                                amount: ytd.net_tax_centavos,
                                description:
                                    'Output tax less input tax for the year to date.',
                            },
                        ]}
                    />
                </section>

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Tax activity</CardTitle>
                        <p className="text-sm text-muted-foreground">
                            {totals.entry_count} tax entries across all pages.
                            Negative movements reduce the recorded tax.
                        </p>
                    </CardHeader>
                    <CardContent className="min-w-0">
                        <DataTable
                            columns={columns}
                            data={rows.data}
                            paginator={rows}
                            rowKey={(row) => row.id}
                            density="compact"
                            className="min-w-0"
                            onPageChange={(page) =>
                                router.get(
                                    accountingTax().url,
                                    { ...filters, page },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                            empty={{
                                icon: Percent,
                                title: 'No tax activity in this period',
                                description:
                                    'Choose another date range to review posted tax entries.',
                            }}
                        />
                    </CardContent>
                </Card>

                <div className="rounded-lg border bg-muted/30 p-4 text-sm text-muted-foreground">
                    <p className="mb-2 font-medium text-foreground">
                        About these figures
                    </p>
                    <ul className="list-disc space-y-1 pl-5">
                        {report.notes.map((note) => (
                            <li key={note}>{note}</li>
                        ))}
                    </ul>
                </div>
            </PageContainer>
        </RecordCurrency>
    );
}

AccountingTaxReport.layout = {
    breadcrumbs: [
        {
            title: 'Accounting reports',
            href: workspaceHub(['accounting', 'reports']).url,
        },
        { title: 'Accounting tax report', href: accountingTax().url },
    ],
};
