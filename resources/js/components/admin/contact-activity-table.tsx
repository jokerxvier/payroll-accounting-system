import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Mail } from 'lucide-react';
import { Money } from '@/components/money';
import { RecordCurrency } from '@/components/record-currency';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { DataTableColumnHeader } from '@/components/ui/data-table-column-header';
import { formatDate } from '@/lib/format-date';
import type {
    ContactActivityCategory,
    ContactActivityRow,
    ContactOverviewFilters,
} from '@/types/contact';
import type { Paginator, SortState } from '@/types/pagination';

interface ContactActivityTableProps {
    activity: Paginator<ContactActivityRow>;
    category: ContactActivityCategory;
    filters: ContactOverviewFilters;
    onPageChange: (page: number) => void;
    onSortChange: (sort: SortState | null) => void;
    onSend: (row: ContactActivityRow) => void;
    contactEmail: string | null;
}

export function contactActivityStatus(status: string): string {
    return (
        (
            {
                draft: 'Draft',
                approved: 'Approved',
                sent: 'Issued',
                partially_paid: 'Partially paid',
                paid: 'Paid',
                posted: 'Posted',
                voided: 'Voided',
            } as Record<string, string>
        )[status] ?? status
    );
}

export function ContactActivityTable({
    activity,
    category,
    filters,
    onPageChange,
    onSortChange,
    onSend,
    contactEmail,
}: ContactActivityTableProps) {
    const invoices = category === 'invoices' || category === 'bills';
    const money = (
        key:
            | 'total_centavos'
            | 'paid_centavos'
            | 'credited_centavos'
            | 'due_centavos',
        header: string,
    ): ColumnDef<ContactActivityRow> => ({
        id: key === 'total_centavos' ? 'amount' : key,
        accessorKey: key,
        header:
            key === 'total_centavos'
                ? ({ column }) => (
                      <DataTableColumnHeader column={column} title={header} />
                  )
                : header,
        meta: { align: 'right' },
        cell: ({ row }) => (
            <RecordCurrency currency={row.original.currency}>
                <Money amount={row.original[key] / 100} />
            </RecordCurrency>
        ),
    });
    const columns: ColumnDef<ContactActivityRow>[] = [
        {
            accessorKey: 'number',
            header: ({ column }) => (
                <DataTableColumnHeader column={column} title="Reference" />
            ),
            cell: ({ row }) => (
                <div className="flex flex-col gap-1">
                    <Link
                        href={row.original.url}
                        className="font-medium text-primary hover:underline"
                    >
                        {row.original.number}
                    </Link>
                    {row.original.reference &&
                        row.original.reference !== row.original.number && (
                            <span className="max-w-56 truncate text-xs text-muted-foreground">
                                {row.original.reference}
                            </span>
                        )}
                </div>
            ),
        },
        {
            accessorKey: 'date',
            header: ({ column }) => (
                <DataTableColumnHeader
                    column={column}
                    title={
                        category === 'payments' ? 'Payment date' : 'Issue date'
                    }
                />
            ),
            cell: ({ row }) => formatDate(row.original.date),
        },
        ...(invoices
            ? [
                  {
                      accessorKey: 'due_date',
                      header: 'Due date',
                      cell: ({
                          row,
                      }: {
                          row: { original: ContactActivityRow };
                      }) => formatDate(row.original.due_date) || '—',
                  },
              ]
            : []),
        ...(category === 'payments'
            ? [
                  {
                      accessorKey: 'payment_type',
                      header: 'Direction',
                      cell: ({
                          row,
                      }: {
                          row: { original: ContactActivityRow };
                      }) =>
                          row.original.payment_type === 'receipt'
                              ? 'Received'
                              : 'Paid out',
                  },
              ]
            : []),
        money('total_centavos', 'Total'),
        ...(invoices ? [money('paid_centavos', 'Cash paid')] : []),
        ...(category === 'invoices'
            ? [money('credited_centavos', 'Credit applied')]
            : []),
        ...(category === 'credits'
            ? [money('credited_centavos', 'Applied')]
            : []),
        ...(invoices || category === 'credits'
            ? [
                  money(
                      'due_centavos',
                      category === 'credits' ? 'Available' : 'Due',
                  ),
              ]
            : []),
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => (
                <Badge
                    variant={
                        row.original.status === 'voided'
                            ? 'secondary'
                            : 'outline'
                    }
                >
                    {contactActivityStatus(row.original.status)}
                </Badge>
            ),
        },
        ...(category === 'invoices'
            ? [
                  {
                      id: 'email',
                      header: 'Email',
                      cell: ({
                          row,
                      }: {
                          row: { original: ContactActivityRow };
                      }) => {
                          const invoice = row.original;

                          return (
                              <div className="flex flex-col items-start gap-1">
                                  <span className="text-xs text-muted-foreground">
                                      {invoice.status === 'draft'
                                          ? 'Awaiting approval'
                                          : invoice.status === 'voided'
                                            ? 'Unavailable'
                                            : invoice.sent_at
                                              ? invoice.sent_to
                                                  ? 'Send requested'
                                                  : 'Historical send record'
                                              : contactEmail
                                                ? 'Pending send'
                                                : 'Email required'}
                                  </span>
                                  {invoice.sent_at && invoice.sent_to && (
                                      <div className="flex flex-col gap-1 text-xs text-muted-foreground">
                                          <span>
                                              {formatDate(invoice.sent_at)}
                                          </span>
                                          <span
                                              className="max-w-44 truncate"
                                              title={invoice.sent_to}
                                          >
                                              {invoice.sent_to}
                                          </span>
                                      </div>
                                  )}
                                  {invoice.can_send && (
                                      <Button
                                          variant="ghost"
                                          size="sm"
                                          onClick={() => onSend(invoice)}
                                          aria-label={`${invoice.sent_at ? 'Resend' : 'Send'} invoice ${invoice.number}`}
                                      >
                                          <Mail className="size-4" />
                                          {invoice.sent_at
                                              ? 'Resend'
                                              : 'Send invoice'}
                                      </Button>
                                  )}
                              </div>
                          );
                      },
                  },
              ]
            : []),
    ];

    return (
        <div className="max-w-full min-w-0 overflow-x-auto">
            <DataTable
                columns={columns}
                data={activity.data}
                paginator={activity}
                sort={{ column: filters.sort, direction: filters.direction }}
                onPageChange={onPageChange}
                onSortChange={onSortChange}
                empty={{
                    title:
                        filters.email === 'pending'
                            ? 'No invoices waiting to be emailed'
                            : 'No matching transactions',
                    description:
                        'Try another transaction type or clear the filters.',
                }}
                density="comfortable"
                rowKey={(row) => `${row.kind}-${row.id}`}
            />
        </div>
    );
}
