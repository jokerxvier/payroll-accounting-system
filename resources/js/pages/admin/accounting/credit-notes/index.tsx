import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { InvoiceSectionNav } from '@/components/admin/invoice-section-nav';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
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
import { index, show } from '@/routes/admin/credit-notes';
import { index as invoicesIndex } from '@/routes/admin/invoices';
import type { CreditNoteIndexProps } from '@/types/credit-note';

export default function CreditNotesIndex({
    credit_notes,
    filters,
    can,
}: CreditNoteIndexProps) {
    const form = useForm({
        search: filters.search ?? '',
        status: filters.status ?? '',
    });
    const search = (event: FormEvent) => {
        event.preventDefault();
        form.get(index().url, { preserveState: true });
    };

    return (
        <>
            <Head title="Credit notes" />
            <PageContainer>
                <PageHeader
                    title="Credit notes"
                    description="Customer credits and their use against invoices. Cash payments remain separate."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={invoicesIndex().url}>
                                    Choose an invoice
                                </Link>
                            </Button>
                        )
                    }
                />
                <InvoiceSectionNav active="credit-notes" />
                <form
                    onSubmit={search}
                    className="flex flex-wrap items-end gap-3"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="credit-search">Search</Label>
                        <Input
                            id="credit-search"
                            value={form.data.search}
                            onChange={(event) =>
                                form.setData('search', event.target.value)
                            }
                            placeholder="Reference or customer"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="credit-status">Status</Label>
                        <Select
                            value={form.data.status || 'all'}
                            onValueChange={(value) =>
                                form.setData(
                                    'status',
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger id="credit-status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="all">
                                        All statuses
                                    </SelectItem>
                                    <SelectItem value="draft">Draft</SelectItem>
                                    <SelectItem value="approved">
                                        Issued
                                    </SelectItem>
                                    <SelectItem value="voided">
                                        Voided
                                    </SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        Search
                    </Button>
                </form>
                <Card>
                    <CardContent className="pt-6">
                        {credit_notes.data.length === 0 ? (
                            <p className="py-6 text-sm text-muted-foreground">
                                No credit notes match.
                                {can.create &&
                                    ' To create one, open an issued sales invoice and select Add Credit Note.'}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Credit note</TableHead>
                                            <TableHead>
                                                Customer / original invoice
                                            </TableHead>
                                            <TableHead>Issue date</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead className="text-right">
                                                Credit
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Available
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {credit_notes.data.map((credit) => (
                                            <TableRow key={credit.id}>
                                                <TableCell>
                                                    <Link
                                                        href={
                                                            show(credit.id).url
                                                        }
                                                        className="font-medium underline underline-offset-4"
                                                    >
                                                        {credit.number ??
                                                            `Draft #${credit.id}`}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    <p>{credit.contact_name}</p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {credit.source_invoice
                                                            .number ??
                                                            `Invoice #${credit.source_invoice.id}`}
                                                    </p>
                                                </TableCell>
                                                <TableCell>
                                                    {credit.issue_date}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            credit.status ===
                                                            'voided'
                                                                ? 'destructive'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {credit.status ===
                                                        'approved'
                                                            ? 'Issued'
                                                            : credit.status ===
                                                                'voided'
                                                              ? 'Voided'
                                                              : 'Draft'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Money
                                                        amount={
                                                            credit.total_centavos /
                                                            100
                                                        }
                                                        currency={
                                                            credit.currency
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {credit.status ===
                                                    'approved' ? (
                                                        <Money
                                                            amount={
                                                                credit.available_centavos /
                                                                100
                                                            }
                                                            currency={
                                                                credit.currency
                                                            }
                                                        />
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
                {credit_notes.last_page > 1 && (
                    <div className="flex items-center justify-between">
                        <Button
                            variant="outline"
                            disabled={credit_notes.current_page === 1}
                            onClick={() =>
                                router.get(
                                    index().url,
                                    {
                                        ...form.data,
                                        page: credit_notes.current_page - 1,
                                    },
                                    { preserveState: true },
                                )
                            }
                        >
                            Previous
                        </Button>
                        <p className="text-sm">
                            Page {credit_notes.current_page} of{' '}
                            {credit_notes.last_page}
                        </p>
                        <Button
                            variant="outline"
                            disabled={
                                credit_notes.current_page ===
                                credit_notes.last_page
                            }
                            onClick={() =>
                                router.get(
                                    index().url,
                                    {
                                        ...form.data,
                                        page: credit_notes.current_page + 1,
                                    },
                                    { preserveState: true },
                                )
                            }
                        >
                            Next
                        </Button>
                    </div>
                )}
            </PageContainer>
        </>
    );
}

CreditNotesIndex.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Credit notes', href: '/admin/credit-notes' },
    ],
};
