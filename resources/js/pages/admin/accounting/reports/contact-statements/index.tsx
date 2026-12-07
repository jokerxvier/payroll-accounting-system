import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    endOfMonth,
    format,
    parseISO,
    startOfMonth,
    startOfYear,
    subMonths,
} from 'date-fns';
import { ArrowLeft, FileText, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { ContactStatementBody } from '@/components/admin/contact-statement-body';
import { ContactStatementNotices } from '@/components/admin/contact-statement-notices';
import { CounterpartyPicker } from '@/components/admin/counterparty-picker';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { createEmailIntentKey as createStatementKey } from '@/lib/email-intent';
import { formatDate } from '@/lib/format-date';
import {
    index as contactsIndex,
    show as contactShow,
} from '@/routes/admin/contacts';
import {
    download,
    index,
    show,
    store,
} from '@/routes/admin/reports/contact-statements';
import type {
    ContactStatementIndexProps,
    ContactStatementPreview,
    ContactStatementSummary,
    ContactStatementType,
} from '@/types/contact-statement';

function SaveStatement({
    preview,
    disabled,
}: {
    preview: ContactStatementPreview;
    disabled: boolean;
}) {
    const { errors: redirectedErrors } = usePage().props;
    const [creationKey] = useState(createStatementKey);
    const form = useForm({
        contact_id: preview.contact.id,
        type: preview.type,
        from: preview.period.from,
        to: preview.period.to,
        preview_fingerprint: preview.source_fingerprint,
        creation_key: creationKey,
    });
    // A failed save can return a refreshed preview and remount this form.
    // Shared errors survive that remount; form errors cover the current visit.
    const errors = { ...redirectedErrors, ...form.errors };

    return (
        <div className="flex min-w-0 flex-col gap-3">
            <Button
                disabled={disabled || form.processing}
                onClick={() => form.post(store().url, { preserveScroll: true })}
            >
                {form.processing ? 'Saving statement…' : 'Save statement'}
            </Button>
            {Object.keys(errors).length > 0 && (
                <Alert variant="destructive">
                    <AlertTitle>Statement was not saved</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {Object.entries(errors).map(([key, error]) => (
                                <li key={key}>{error}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}

const savedColumns: ColumnDef<ContactStatementSummary>[] = [
    {
        accessorKey: 'number',
        header: 'Reference',
        cell: ({ row }) => (
            <Link
                className="font-medium text-primary hover:underline"
                href={show(row.original.id).url}
            >
                {row.original.number}
            </Link>
        ),
    },
    { accessorKey: 'contact_name', header: 'Contact' },
    {
        accessorKey: 'type',
        header: 'Statement',
        cell: ({ row }) =>
            row.original.type === 'customer' ? 'Customer' : 'Supplier',
    },
    {
        id: 'period',
        header: 'Period',
        cell: ({ row }) =>
            `${formatDate(row.original.from)} – ${formatDate(row.original.to)}`,
    },
    {
        accessorKey: 'issued_at',
        header: 'Saved on',
        cell: ({ row }) => formatDate(row.original.issued_at),
    },
    {
        accessorKey: 'issued_by',
        header: 'Saved by',
        cell: ({ row }) => row.original.issued_by ?? '—',
    },
    {
        id: 'downloads',
        header: 'Downloads',
        cell: ({ row }) => (
            <div className="flex gap-3">
                <a
                    className="text-primary hover:underline"
                    href={
                        download({ statement: row.original.id, format: 'pdf' })
                            .url
                    }
                    aria-label={`Download ${row.original.number} PDF`}
                >
                    PDF
                </a>
                <a
                    className="text-primary hover:underline"
                    href={
                        download({ statement: row.original.id, format: 'xlsx' })
                            .url
                    }
                    aria-label={`Download ${row.original.number} Excel`}
                >
                    Excel
                </a>
            </div>
        ),
    },
];

export default function ContactStatementsIndex({
    filters,
    contactOptions,
    preview,
    saved_statements,
    can,
    today,
}: ContactStatementIndexProps) {
    const form = useForm({
        contact_id: filters.contact_id?.toString() ?? '',
        type: filters.type,
        from: filters.from,
        to: filters.to,
    });
    const contacts = contactOptions.filter((contact) =>
        form.data.type === 'customer'
            ? contact.is_customer
            : contact.is_supplier,
    );
    const appliedContact =
        preview?.contact ??
        contactOptions.find((contact) => contact.id === filters.contact_id);
    const side = filters.type === 'customer' ? 'Customer' : 'Supplier';
    const changed =
        form.data.contact_id !== (filters.contact_id?.toString() ?? '') ||
        form.data.type !== filters.type ||
        form.data.from !== filters.from ||
        form.data.to !== filters.to;
    const canPreview =
        form.data.contact_id !== '' &&
        form.data.from !== '' &&
        form.data.to !== '';
    const columns =
        filters.contact_id === null
            ? savedColumns
            : savedColumns.filter(
                  (column) =>
                      !('accessorKey' in column) ||
                      column.accessorKey !== 'contact_name',
              );

    function changeType(type: ContactStatementType) {
        form.setData('type', type);
        const selected = contactOptions.find(
            (contact) => contact.id.toString() === form.data.contact_id,
        );

        if (
            selected &&
            !(type === 'customer' ? selected.is_customer : selected.is_supplier)
        ) {
            form.setData('contact_id', '');
        }
    }

    function choosePeriod(period: 'month' | 'last-month' | 'year') {
        const current = today ? parseISO(today) : new Date();
        const previousMonth = subMonths(current, 1);
        const from =
            period === 'year'
                ? startOfYear(current)
                : startOfMonth(
                      period === 'last-month' ? previousMonth : current,
                  );
        const to =
            period === 'last-month' ? endOfMonth(previousMonth) : current;
        form.setData('from', format(from, 'yyyy-MM-dd'));
        form.setData('to', format(to, 'yyyy-MM-dd'));
    }

    return (
        <>
            <Head
                title={
                    appliedContact
                        ? `${side} statement — ${appliedContact.name}`
                        : 'Statements'
                }
            />
            <PageContainer>
                <PageHeader
                    className="min-w-0 [&_h1]:wrap-anywhere [&>div]:min-w-0 [&>div>div]:min-w-0"
                    title={appliedContact?.name ?? 'Statements'}
                    description={
                        appliedContact
                            ? `${side} statement · ${formatDate(filters.from)} – ${formatDate(filters.to)}${preview ? ` · Amounts in ${preview.currency}` : ''}`
                            : 'Review a customer or supplier account, then save a copy for PDF and Excel downloads.'
                    }
                    actions={
                        <Button asChild variant="outline">
                            <Link
                                href={
                                    appliedContact
                                        ? contactShow({
                                              contact: appliedContact.id,
                                          }).url
                                        : contactsIndex().url
                                }
                            >
                                <ArrowLeft className="mr-2 size-4" />
                                {appliedContact
                                    ? 'Back to contact'
                                    : 'Contacts'}
                            </Link>
                        </Button>
                    }
                />
                <Card className="min-w-0 print:hidden">
                    <CardContent>
                        <form
                            className="flex flex-col gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.get(index().url, {
                                    preserveState: 'errors',
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <div className="grid min-w-0 grid-cols-1 items-end gap-4 sm:grid-cols-2 xl:grid-cols-12">
                                <div className="flex min-w-0 flex-col gap-2 xl:col-span-2">
                                    <Label htmlFor="statement-type">
                                        Statement type
                                    </Label>
                                    <Select
                                        value={form.data.type}
                                        onValueChange={(value) =>
                                            changeType(
                                                value as ContactStatementType,
                                            )
                                        }
                                        disabled={form.processing}
                                    >
                                        <SelectTrigger
                                            id="statement-type"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                <SelectItem value="customer">
                                                    Customer
                                                </SelectItem>
                                                <SelectItem value="supplier">
                                                    Supplier
                                                </SelectItem>
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.type} />
                                </div>
                                <div className="flex min-w-0 flex-col gap-2 xl:col-span-4">
                                    <Label htmlFor="statement-contact">
                                        {form.data.type === 'customer'
                                            ? 'Customer'
                                            : 'Supplier'}
                                    </Label>
                                    <CounterpartyPicker
                                        id="statement-contact"
                                        noun={form.data.type}
                                        options={contacts}
                                        value={
                                            form.data.contact_id === ''
                                                ? null
                                                : Number(form.data.contact_id)
                                        }
                                        disabled={form.processing}
                                        onSelect={(value) =>
                                            form.setData(
                                                'contact_id',
                                                value.toString(),
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.contact_id}
                                    />
                                </div>
                                <div className="flex min-w-0 flex-col gap-2 xl:col-span-3">
                                    <Label htmlFor="statement-from">From</Label>
                                    <DatePicker
                                        id="statement-from"
                                        value={form.data.from}
                                        onChange={(value) =>
                                            form.setData('from', value)
                                        }
                                        disabled={form.processing}
                                        ariaInvalid={Boolean(form.errors.from)}
                                    />
                                    <InputError message={form.errors.from} />
                                </div>
                                <div className="flex min-w-0 flex-col gap-2 xl:col-span-3">
                                    <Label htmlFor="statement-to">
                                        Through
                                    </Label>
                                    <DatePicker
                                        id="statement-to"
                                        value={form.data.to}
                                        onChange={(value) =>
                                            form.setData('to', value)
                                        }
                                        disabled={form.processing}
                                        ariaInvalid={Boolean(form.errors.to)}
                                    />
                                    <InputError message={form.errors.to} />
                                </div>
                            </div>
                            <div className="flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                                <div
                                    className="flex flex-wrap items-center gap-1"
                                    aria-label="Date shortcuts"
                                >
                                    <span className="mr-2 text-xs text-muted-foreground">
                                        Quick dates
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={form.processing}
                                        onClick={() => choosePeriod('month')}
                                    >
                                        This month
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={form.processing}
                                        onClick={() =>
                                            choosePeriod('last-month')
                                        }
                                    >
                                        Last month
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={form.processing}
                                        onClick={() => choosePeriod('year')}
                                    >
                                        This year
                                    </Button>
                                </div>
                                <Button
                                    type="submit"
                                    variant={preview ? 'outline' : 'default'}
                                    disabled={!canPreview || form.processing}
                                >
                                    {preview && (
                                        <RefreshCw className="mr-2 size-4" />
                                    )}
                                    {form.processing
                                        ? 'Preparing preview…'
                                        : preview
                                          ? 'Update preview'
                                          : 'Preview statement'}
                                </Button>
                            </div>
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                Uses transaction dates. A refreshed preview
                                includes later-entered transactions; saved
                                copies stay unchanged.
                            </p>
                        </form>
                    </CardContent>
                </Card>
                {preview ? (
                    <section
                        className="flex min-w-0 flex-col gap-5"
                        aria-labelledby="statement-preview"
                    >
                        {changed && (
                            <Alert>
                                <AlertTitle>Filters have changed</AlertTitle>
                                <AlertDescription>
                                    Update the preview to use the selected
                                    contact and dates before saving.
                                </AlertDescription>
                            </Alert>
                        )}
                        <ContactStatementNotices report={preview} />
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div className="flex min-w-0 flex-col gap-2">
                                <div className="flex flex-wrap items-center gap-3">
                                    <h2
                                        id="statement-preview"
                                        className="font-serif text-xl"
                                    >
                                        Statement preview
                                    </h2>
                                    <Badge variant="outline">
                                        {preview.blocking_errors.length > 0
                                            ? 'Needs review'
                                            : 'Not saved'}
                                    </Badge>
                                </div>
                                <p className="max-w-prose text-sm text-muted-foreground">
                                    {can.save
                                        ? 'Save a fixed copy to download as PDF or Excel. Saving does not send an email or change the account.'
                                        : 'You can preview and download saved statements. An authorised accounting user can save a new copy.'}
                                </p>
                            </div>
                            {can.save && (
                                <SaveStatement
                                    key={`${preview.type}:${preview.contact.id}:${preview.period.from}:${preview.period.to}:${preview.source_fingerprint}`}
                                    preview={preview}
                                    disabled={
                                        changed ||
                                        form.processing ||
                                        preview.blocking_errors.length > 0
                                    }
                                />
                            )}
                        </div>
                        <ContactStatementBody
                            report={preview}
                            showIdentity={false}
                            showNotices={false}
                        />
                    </section>
                ) : (
                    <EmptyState
                        icon={FileText}
                        title="Choose an account to preview"
                        description="Select a customer or supplier and a date range. Their balances are always reported separately."
                    />
                )}
                <section
                    className="flex min-w-0 flex-col gap-4 border-t pt-6"
                    aria-labelledby="saved-statements"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-col gap-1">
                            <h2
                                id="saved-statements"
                                className="font-serif text-xl"
                            >
                                Saved statements
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Fixed copies with their original figures and
                                appearance.
                            </p>
                        </div>
                        <Badge variant="secondary">
                            {saved_statements.total}{' '}
                            {saved_statements.total === 1
                                ? 'saved copy'
                                : 'saved copies'}
                        </Badge>
                    </div>
                    <div className="max-w-full min-w-0 overflow-x-auto">
                        <DataTable
                            columns={columns}
                            data={saved_statements.data}
                            paginator={saved_statements}
                            onPageChange={(page) =>
                                router.get(
                                    index().url,
                                    { ...filters, page },
                                    { preserveScroll: true },
                                )
                            }
                            empty={{
                                icon: FileText,
                                title: 'No saved statements',
                                description:
                                    'Save a statement above to keep its PDF and Excel copies here.',
                            }}
                        />
                    </div>
                </section>
            </PageContainer>
        </>
    );
}

ContactStatementsIndex.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: contactsIndex().url },
        { title: 'Statements', href: index().url },
    ],
};
