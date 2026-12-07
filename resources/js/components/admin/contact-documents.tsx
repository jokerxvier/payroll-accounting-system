import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { FileText } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { DataTable } from '@/components/ui/data-table';
import { formatDate } from '@/lib/format-date';
import type { ContactDocumentRow } from '@/types/contact';
import type { Paginator } from '@/types/pagination';

const documentLabels: Record<ContactDocumentRow['kind'], string> = {
    invoice: 'Sales invoice',
    bill: 'Supplier bill',
    credit_note: 'Credit note',
    payment_ack: 'Payment acknowledgement',
    statement: 'Statement',
};

const columns: ColumnDef<ContactDocumentRow>[] = [
    {
        accessorKey: 'number',
        header: 'Reference',
        cell: ({ row }) => (
            <Link
                href={row.original.url}
                className="font-medium text-primary hover:underline"
            >
                {row.original.number}
            </Link>
        ),
    },
    {
        accessorKey: 'kind',
        header: 'Document',
        cell: ({ row }) => documentLabels[row.original.kind],
    },
    {
        accessorKey: 'date',
        header: 'Date',
        cell: ({ row }) => formatDate(row.original.date),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge variant="outline">
                {row.original.status === 'voided' ? 'Voided' : 'Saved'}
            </Badge>
        ),
    },
    {
        id: 'downloads',
        header: 'Download',
        cell: ({ row }) => (
            <div className="flex gap-4">
                {row.original.pdf_url && (
                    <a
                        href={row.original.pdf_url}
                        className="text-primary hover:underline"
                        aria-label={`Download ${row.original.number} PDF`}
                    >
                        PDF
                    </a>
                )}
                {row.original.xlsx_url && (
                    <a
                        href={row.original.xlsx_url}
                        className="text-primary hover:underline"
                        aria-label={`Download ${row.original.number} Excel`}
                    >
                        Excel
                    </a>
                )}
            </div>
        ),
    },
];

export function ContactDocuments({
    documents,
    onPageChange,
}: {
    documents: Paginator<ContactDocumentRow>;
    onPageChange: (page: number) => void;
}) {
    return (
        <div className="max-w-full min-w-0 overflow-x-auto">
            <DataTable
                columns={columns}
                data={documents.data}
                paginator={documents}
                onPageChange={onPageChange}
                rowKey={(row) => row.id}
                empty={{
                    icon: FileText,
                    title: 'No saved documents yet',
                    description:
                        'Issued PDFs and saved statements will appear here. Open a transaction to prepare its document.',
                }}
            />
        </div>
    );
}
