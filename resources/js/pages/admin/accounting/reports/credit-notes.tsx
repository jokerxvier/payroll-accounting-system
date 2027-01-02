import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { MinusCircle } from 'lucide-react';
import { ReportExportMenu } from '@/components/admin/report-export-menu';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate } from '@/lib/format-date';
import { show as creditNoteShow } from '@/routes/admin/credit-notes';
import { show as invoiceShow } from '@/routes/admin/invoices';
import { creditNotes as creditNoteReport } from '@/routes/admin/reports';
import { exportMethod as exportReport } from '@/routes/admin/reports/credit-notes';
import { show as workspaceHub } from '@/routes/admin/workspaces';
import type {
    CreditNoteReportFigures,
    CreditNoteReportFilters,
    CreditNoteReportProps,
    CreditNoteReportRow,
    CreditNoteStatus,
} from '@/types/credit-note';

const ALL = 'all';

const STATUS_LABELS: Record<CreditNoteStatus, string> = {
    approved: 'Issued',
    draft: 'Draft',
    voided: 'Voided',
};

const FIGURES: { key: keyof CreditNoteReportFigures; label: string }[] = [
    { key: 'net_centavos', label: 'Net' },
    { key: 'tax_centavos', label: 'Tax' },
    { key: 'total_centavos', label: 'Total' },
    { key: 'applied_centavos', label: 'Applied' },
    { key: 'unapplied_centavos', label: 'Unapplied' },
];

function StatusBadge({ status }: { status: CreditNoteStatus }) {
    return (
        <Badge variant={status === 'voided' ? 'destructive' : 'secondary'}>
            {STATUS_LABELS[status]}
        </Badge>
    );
}

const columns: ColumnDef<CreditNoteReportRow>[] = [
    {
        accessorKey: 'number',
        header: 'Credit note / date',
        cell: ({ row }) => (
            <div className="whitespace-nowrap">
                <Link
                    href={creditNoteShow(row.original.id)}
                    className="font-medium underline underline-offset-4"
                >
                    {row.original.number}
                </Link>
                <p className="text-xs text-muted-foreground">
                    {formatDate(row.original.issue_date)}
                </p>
            </div>
        ),
    },
    {
        accessorKey: 'customer',
        header: 'Customer / original invoice',
        cell: ({ row }) => (
            <div className="min-w-40 whitespace-normal">
                <p>{row.original.customer}</p>
                <Link
                    href={invoiceShow(row.original.invoice_id)}
                    className="text-xs text-muted-foreground underline underline-offset-4"
                >
                    {row.original.invoice_number ??
                        `Invoice #${row.original.invoice_id}`}
                </Link>
            </div>
        ),
    },
    {
        accessorKey: 'reason',
        header: 'Reason',
        cell: ({ row }) => (
            <p className="max-w-72 min-w-32 break-words whitespace-normal">
                {row.original.reason}
            </p>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    ...FIGURES.map(
        ({ key, label }): ColumnDef<CreditNoteReportRow> => ({
            accessorKey: key,
            header: label,
            meta: { align: 'right' },
            cell: ({ row }) => <Money amount={row.original[key] / 100} />,
        }),
    ),
];

/** The filters that are set, as a query string reads them. */
function toQuery(
    filters: CreditNoteReportFilters,
): Record<string, string | number> {
    return Object.fromEntries(
        Object.entries(filters).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== '',
        ),
    );
}

export default function CreditNoteReport({
    rows,
    totals,
    filters,
    currency,
    pdfRowLimit,
    customers,
}: CreditNoteReportProps) {
    const canExportPdf = rows.total <= pdfRowLimit;
    const filtered = Object.keys(toQuery(filters)).length > 0;

    const visit = (
        next: CreditNoteReportFilters,
        page?: number,
        replace = true,
    ): void => {
        router.get(
            creditNoteReport().url,
            { ...toQuery(next), ...(page ? { page } : {}) },
            { preserveScroll: true, preserveState: true, replace },
        );
    };

    return (
        <RecordCurrency currency={currency}>
            <Head title="Credit note report" />
            <PageContainer>
                <PageHeader
                    title="Credit note report"
                    description="Credits given to customers, how much has been applied and what is still unused."
                    actions={
                        // Built from the filters the server applied, so the
                        // file always matches the report on screen.
                        <ReportExportMenu
                            baseUrl={
                                exportReport({ query: toQuery(filters) }).url
                            }
                            disabled={rows.total === 0}
                            formats={canExportPdf ? undefined : ['xlsx', 'csv']}
                        />
                    }
                />

                <Card>
                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="w-44 space-y-1">
                            <Label htmlFor="from">Issued from</Label>
                            <DatePicker
                                id="from"
                                value={filters.from ?? ''}
                                onChange={(from) => visit({ ...filters, from })}
                            />
                        </div>
                        <div className="w-44 space-y-1">
                            <Label htmlFor="to">Issued to</Label>
                            <DatePicker
                                id="to"
                                value={filters.to ?? ''}
                                onChange={(to) => visit({ ...filters, to })}
                            />
                        </div>
                        <div className="w-60 space-y-1">
                            <Label htmlFor="customer">Customer</Label>
                            <Select
                                value={filters.contact_id?.toString() ?? ALL}
                                onValueChange={(value) =>
                                    visit({
                                        ...filters,
                                        contact_id:
                                            value === ALL
                                                ? null
                                                : Number(value),
                                    })
                                }
                            >
                                <SelectTrigger id="customer" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        All customers
                                    </SelectItem>
                                    {customers.map((customer) => (
                                        <SelectItem
                                            key={customer.id}
                                            value={customer.id.toString()}
                                        >
                                            {customer.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="w-40 space-y-1">
                            <Label htmlFor="status">Status</Label>
                            <Select
                                value={filters.status ?? ALL}
                                onValueChange={(value) =>
                                    visit({
                                        ...filters,
                                        status:
                                            value === ALL
                                                ? null
                                                : (value as CreditNoteStatus),
                                    })
                                }
                            >
                                <SelectTrigger id="status" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        All statuses
                                    </SelectItem>
                                    {Object.entries(STATUS_LABELS).map(
                                        ([value, label]) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {label}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        </div>
                        {filtered ? (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    visit({
                                        from: null,
                                        to: null,
                                        contact_id: null,
                                        status: null,
                                    })
                                }
                            >
                                Clear filters
                            </Button>
                        ) : null}
                    </CardContent>
                </Card>

                {canExportPdf ? null : (
                    <p className="text-xs text-muted-foreground">
                        PDF export holds up to {pdfRowLimit.toLocaleString()}{' '}
                        credit notes. Narrow the dates to use it.
                    </p>
                )}

                {totals.length > 0 ? (
                    <Card className="min-w-0">
                        <CardHeader>
                            <CardTitle>Totals by status</CardTitle>
                            <p className="text-sm text-muted-foreground">
                                All matching credit notes, in {currency}.
                                Applied and unapplied amounts are current, not
                                as of the end date.
                            </p>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <Table aria-label="Totals by status">
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Credit notes
                                        </TableHead>
                                        {FIGURES.map(({ key, label }) => (
                                            <TableHead
                                                key={key}
                                                className="text-right"
                                            >
                                                {label}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {totals.map((total) => (
                                        <TableRow key={total.status}>
                                            <TableCell>
                                                <StatusBadge
                                                    status={total.status}
                                                />
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {total.count}
                                            </TableCell>
                                            {FIGURES.map(({ key }) => (
                                                <TableCell
                                                    key={key}
                                                    className="text-right font-medium tabular-nums"
                                                >
                                                    <Money
                                                        amount={
                                                            total[key] / 100
                                                        }
                                                    />
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Credit notes</CardTitle>
                    </CardHeader>
                    <CardContent className="min-w-0">
                        <DataTable
                            columns={columns}
                            data={rows.data}
                            paginator={rows}
                            rowKey={(row) => row.id}
                            density="compact"
                            className="min-w-0"
                            onPageChange={(page) => visit(filters, page, false)}
                            empty={{
                                icon: MinusCircle,
                                title: filtered
                                    ? 'No credit notes match these filters'
                                    : 'No credit notes yet',
                                description: filtered
                                    ? 'Change or clear the filters to see more.'
                                    : 'To create one, open an issued sales invoice and select Add Credit Note.',
                            }}
                        />
                    </CardContent>
                </Card>
            </PageContainer>
        </RecordCurrency>
    );
}

CreditNoteReport.layout = {
    breadcrumbs: [
        {
            title: 'Accounting reports',
            href: workspaceHub(['accounting', 'reports']).url,
        },
        { title: 'Credit note report', href: creditNoteReport().url },
    ],
};
