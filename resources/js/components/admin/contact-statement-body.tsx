import type { ColumnDef } from '@tanstack/react-table';
import { ContactStatementBalances } from '@/components/admin/contact-statement-balances';
import { ContactStatementNotices } from '@/components/admin/contact-statement-notices';
import { Money } from '@/components/money';
import { RecordCurrency } from '@/components/record-currency';
import { Badge } from '@/components/ui/badge';
import { DataTable } from '@/components/ui/data-table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate } from '@/lib/format-date';
import type {
    ContactStatementActivity,
    ContactStatementAdvance,
    ContactStatementCredit,
    ContactStatementInvoice,
    ContactStatementPreview,
} from '@/types/contact-statement';

/** Report rows are a complete dated result, rather than a paginated register. */
function ReportTable<T>({
    rows,
    columns,
    empty,
}: {
    rows: T[];
    columns: ColumnDef<T, unknown>[];
    empty: string;
}) {
    return (
        <div className="max-w-full min-w-0 overflow-x-auto">
            <DataTable
                data={rows}
                columns={columns}
                paginator={{
                    data: rows,
                    current_page: 1,
                    last_page: 1,
                    per_page: Math.max(rows.length, 1),
                    total: rows.length,
                    from: rows.length ? 1 : null,
                    to: rows.length || null,
                    links: [],
                }}
                onPageChange={() => undefined}
                empty={{ title: empty }}
                density="compact"
            />
        </div>
    );
}

function moneyColumn<T>(key: keyof T & string, header: string): ColumnDef<T> {
    return {
        accessorKey: key,
        header,
        meta: { align: 'right' },
        cell: ({ row }) => (
            <Money
                amount={Number(row.original[key]) / 100}
                signed={Number(row.original[key]) < 0}
            />
        ),
    };
}

const activityColumns: ColumnDef<ContactStatementActivity>[] = [
    {
        accessorKey: 'date',
        header: 'Date',
        cell: ({ row }) => formatDate(row.original.date),
    },
    { accessorKey: 'reference', header: 'Reference' },
    { accessorKey: 'description', header: 'Activity' },
    moneyColumn('increase_centavos', 'Increase'),
    moneyColumn('decrease_centavos', 'Decrease'),
    moneyColumn('running_balance_centavos', 'Running net position'),
];

const invoiceColumns: ColumnDef<ContactStatementInvoice>[] = [
    {
        accessorKey: 'number',
        header: 'Document',
        cell: ({ row }) => (
            <div className="flex items-center gap-2">
                {row.original.number}
                {row.original.is_opening_item && (
                    <Badge variant="outline">Opening item</Badge>
                )}
            </div>
        ),
    },
    {
        accessorKey: 'issue_date',
        header: 'Issued',
        cell: ({ row }) => formatDate(row.original.issue_date),
    },
    {
        accessorKey: 'due_date',
        header: 'Due',
        cell: ({ row }) => formatDate(row.original.due_date) || '—',
    },
    moneyColumn('original_centavos', 'Original amount'),
    moneyColumn('paid_centavos', 'Cash paid'),
    moneyColumn('credited_centavos', 'Credit applied'),
    moneyColumn('due_centavos', 'Unpaid'),
];

const creditColumns: ColumnDef<ContactStatementCredit>[] = [
    { accessorKey: 'number', header: 'Credit note' },
    {
        accessorKey: 'issue_date',
        header: 'Issued',
        cell: ({ row }) => formatDate(row.original.issue_date),
    },
    moneyColumn('total_centavos', 'Total'),
    moneyColumn('applied_centavos', 'Applied'),
    moneyColumn('available_centavos', 'Unused credit'),
];

const advanceColumns: ColumnDef<ContactStatementAdvance>[] = [
    {
        accessorKey: 'reference',
        header: 'Payment reference',
        cell: ({ row }) =>
            row.original.reference || `PAY-${row.original.payment_id}`,
    },
    {
        accessorKey: 'payment_date',
        header: 'Date',
        cell: ({ row }) => formatDate(row.original.payment_date),
    },
    moneyColumn('amount_centavos', 'Unallocated advance'),
];

export function ContactStatementBody({
    report,
    showIdentity = true,
    showNotices = true,
}: {
    report: ContactStatementPreview;
    showIdentity?: boolean;
    showNotices?: boolean;
}) {
    const customer = report.type === 'customer';

    return (
        <RecordCurrency
            currency={report.currency}
            display={report.currency_display}
        >
            <div className="flex min-w-0 flex-col gap-6">
                {showIdentity && (
                    <div>
                        <h2 className="font-serif text-2xl">
                            {report.contact.name}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {customer
                                ? 'Customer statement'
                                : 'Supplier statement'}{' '}
                            · {formatDate(report.period.from)} –{' '}
                            {formatDate(report.period.to)} · Amounts in{' '}
                            {report.currency}
                        </p>
                    </div>
                )}
                {showNotices && <ContactStatementNotices report={report} />}
                <ContactStatementBalances report={report} />
                <Tabs defaultValue="activity" className="min-w-0 gap-5">
                    <div className="max-w-full overflow-x-auto border-b pb-1 print:hidden">
                        <TabsList
                            variant="line"
                            aria-label="Statement sections"
                        >
                            <TabsTrigger value="activity">
                                Activity{' '}
                                <Badge variant="secondary">
                                    {report.activity.length}
                                </Badge>
                            </TabsTrigger>
                            <TabsTrigger value="invoices">
                                {customer
                                    ? 'Invoice balances'
                                    : 'Bill balances'}{' '}
                                <Badge variant="secondary">
                                    {report.invoices.length}
                                </Badge>
                            </TabsTrigger>
                            <TabsTrigger value="credits">
                                {customer ? 'Credits and advances' : 'Advances'}{' '}
                                <Badge variant="secondary">
                                    {report.credits.length +
                                        report.advances.length}
                                </Badge>
                            </TabsTrigger>
                        </TabsList>
                    </div>
                    <TabsContent
                        value="activity"
                        forceMount
                        className="flex min-w-0 flex-col gap-3 data-[state=inactive]:hidden print:block!"
                    >
                        <h3
                            id="statement-activity"
                            className="font-serif text-xl"
                        >
                            Activity in this period
                        </h3>
                        <ReportTable
                            rows={report.activity}
                            columns={activityColumns}
                            empty="No activity in this period"
                        />
                    </TabsContent>
                    <TabsContent
                        value="invoices"
                        forceMount
                        className="flex min-w-0 flex-col gap-3 data-[state=inactive]:hidden print:block!"
                    >
                        <h3
                            id="statement-invoices"
                            className="font-serif text-xl"
                        >
                            {customer ? 'Invoice balances' : 'Bill balances'} at{' '}
                            {formatDate(report.period.to)}
                        </h3>
                        <ReportTable
                            rows={report.invoices}
                            columns={
                                customer
                                    ? invoiceColumns
                                    : invoiceColumns.filter(
                                          (column) =>
                                              !('accessorKey' in column) ||
                                              column.accessorKey !==
                                                  'credited_centavos',
                                      )
                            }
                            empty={
                                customer
                                    ? 'No unpaid invoices'
                                    : 'No unpaid bills'
                            }
                        />
                    </TabsContent>
                    <TabsContent
                        value="credits"
                        forceMount
                        className="flex min-w-0 flex-col gap-6 data-[state=inactive]:hidden print:block!"
                    >
                        {customer && (
                            <section
                                className="flex min-w-0 flex-col gap-3"
                                aria-labelledby="statement-credits"
                            >
                                <h3
                                    id="statement-credits"
                                    className="font-serif text-xl"
                                >
                                    Customer credit balances at{' '}
                                    {formatDate(report.period.to)}
                                </h3>
                                <ReportTable
                                    rows={report.credits}
                                    columns={creditColumns}
                                    empty="No unused customer credits"
                                />
                            </section>
                        )}
                        <section
                            className="flex min-w-0 flex-col gap-3"
                            aria-labelledby="statement-advances"
                        >
                            <h3
                                id="statement-advances"
                                className="font-serif text-xl"
                            >
                                {customer ? 'Customer' : 'Supplier'} advances at{' '}
                                {formatDate(report.period.to)}
                            </h3>
                            <ReportTable
                                rows={report.advances}
                                columns={advanceColumns}
                                empty="No unallocated advances"
                            />
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </RecordCurrency>
    );
}
