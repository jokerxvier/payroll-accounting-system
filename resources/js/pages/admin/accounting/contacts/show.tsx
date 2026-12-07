import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    FileText,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    ContactActivityTable,
    contactActivityStatus,
} from '@/components/admin/contact-activity-table';
import { ContactBalanceCard } from '@/components/admin/contact-balance-summary';
import { ContactCashflow } from '@/components/admin/contact-cashflow';
import { ContactDocuments } from '@/components/admin/contact-documents';
import { ContactEditSheet } from '@/components/admin/contact-edit-sheet';
import { InvoiceEmailDialog } from '@/components/admin/invoice-email-dialog';
import type { InvoiceEmailTarget } from '@/components/admin/invoice-email-dialog';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTableFilters } from '@/hooks/use-table-filters';
import {
    index as contactsIndex,
    show as contactsShow,
} from '@/routes/admin/contacts';
import { create as createInvoice } from '@/routes/admin/invoices';
import { edit as organisationSettings } from '@/routes/admin/organisation';
import { create as createPayment } from '@/routes/admin/payments';
import { index as statementsIndex } from '@/routes/admin/reports/contact-statements';
import type {
    ContactActivityCategory,
    ContactActivityRow,
    ContactShowProps,
    ContactTab,
} from '@/types/contact';

const categories: { value: ContactActivityCategory; label: string }[] = [
    { value: 'invoices', label: 'Invoices' },
    { value: 'bills', label: 'Bills' },
    { value: 'payments', label: 'Payments' },
    { value: 'credits', label: 'Credit notes' },
];

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid min-w-0 gap-1 border-b py-3 last:border-0 sm:grid-cols-[9rem_1fr] sm:gap-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-sm break-words whitespace-pre-wrap">
                {children || '—'}
            </dd>
        </div>
    );
}

export default function ContactShow({
    contact,
    currency,
    currency_display,
    filters,
    summary,
    cashflow,
    activity,
    documents,
    students,
    accounts,
    receivableAccountOptions,
    payableAccountOptions,
    back_url,
    branding,
    warnings,
    can,
}: ContactShowProps) {
    const [editing, setEditing] = useState(false);
    const [emailInvoice, setEmailInvoice] = useState<InvoiceEmailTarget | null>(
        null,
    );
    const {
        filters: current,
        apply,
        applyDebounced,
    } = useTableFilters(
        { ...filters, return_to: back_url, page: 1 },
        contactsShow(contact.id).url,
    );
    const customer = contact.is_customer || summary.customer.has_history;
    const supplier = contact.is_supplier || summary.supplier.has_history;
    const hasNewAction =
        can.create_invoice ||
        can.create_bill ||
        can.receive_payment ||
        can.make_payment;
    const statuses =
        current.category === 'payments'
            ? ['draft', 'posted', 'voided']
            : current.category === 'credits'
              ? ['draft', 'approved', 'voided']
              : [
                    'draft',
                    'approved',
                    'sent',
                    'partially_paid',
                    'paid',
                    'voided',
                ];
    const query = { contact_id: contact.id };

    function changeCategory(category: ContactActivityCategory) {
        apply({ category, status: '', email: 'all', page: 1 });
    }

    function showPending() {
        apply({
            tab: 'activity',
            category: 'invoices',
            status: '',
            search: '',
            email: 'pending',
            page: 1,
        });
    }

    function sendInvoice(row: ContactActivityRow) {
        setEmailInvoice({
            id: row.id,
            number: row.number,
            total_centavos: row.total_centavos,
            currency: row.currency,
            sent_at: row.sent_at,
            sent_to: row.sent_to,
            contact: { name: contact.name, email: contact.email },
        });
    }

    return (
        <RecordCurrency currency={currency} display={currency_display}>
            <Head title={contact.name} />
            <PageContainer>
                <PageHeader
                    className="[&_h1]:break-words [&_p]:break-words [&>div]:min-w-0 [&>div>div]:min-w-0"
                    title={contact.name}
                    description={contact.code}
                    backHref={back_url}
                    actions={
                        <>
                            {can.update && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil className="size-4" />
                                    Edit
                                </Button>
                            )}
                            {(can.customer_statement ||
                                can.supplier_statement) &&
                                (can.customer_statement &&
                                can.supplier_statement ? (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="outline">
                                                <FileText className="size-4" />
                                                View statement
                                                <ChevronDown className="size-4" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuGroup>
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            statementsIndex({
                                                                query: {
                                                                    ...query,
                                                                    type: 'customer',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Customer statement
                                                    </Link>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            statementsIndex({
                                                                query: {
                                                                    ...query,
                                                                    type: 'supplier',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Supplier statement
                                                    </Link>
                                                </DropdownMenuItem>
                                            </DropdownMenuGroup>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                ) : (
                                    <Button asChild variant="outline">
                                        <Link
                                            href={
                                                statementsIndex({
                                                    query: {
                                                        ...query,
                                                        type: can.customer_statement
                                                            ? 'customer'
                                                            : 'supplier',
                                                    },
                                                }).url
                                            }
                                        >
                                            <FileText className="size-4" />
                                            View statement
                                        </Link>
                                    </Button>
                                ))}
                            {hasNewAction && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button>
                                            <Plus className="size-4" />
                                            New
                                            <ChevronDown className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuGroup>
                                            {can.create_invoice && (
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            createInvoice({
                                                                query: {
                                                                    ...query,
                                                                    type: 'sales',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Sales invoice
                                                    </Link>
                                                </DropdownMenuItem>
                                            )}
                                            {can.create_bill && (
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            createInvoice({
                                                                query: {
                                                                    ...query,
                                                                    type: 'purchase',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Supplier bill
                                                    </Link>
                                                </DropdownMenuItem>
                                            )}
                                            {can.receive_payment && (
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            createPayment({
                                                                query: {
                                                                    ...query,
                                                                    type: 'receipt',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Receive payment
                                                    </Link>
                                                </DropdownMenuItem>
                                            )}
                                            {can.make_payment && (
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        href={
                                                            createPayment({
                                                                query: {
                                                                    ...query,
                                                                    type: 'disbursement',
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        Make payment
                                                    </Link>
                                                </DropdownMenuItem>
                                            )}
                                        </DropdownMenuGroup>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </>
                    }
                />
                <div className="flex min-w-0 items-start gap-4">
                    <div
                        aria-hidden="true"
                        className="flex size-11 shrink-0 items-center justify-center rounded-md bg-muted font-semibold"
                    >
                        {contact.name
                            .trim()
                            .split(/\s+/)
                            .slice(0, 2)
                            .map((part) => part[0])
                            .join('')}
                    </div>
                    <div className="flex min-w-0 flex-col gap-3">
                        <div className="flex flex-wrap gap-2">
                            {contact.is_customer && (
                                <Badge variant="outline">Customer</Badge>
                            )}
                            {contact.is_supplier && (
                                <Badge variant="outline">Supplier</Badge>
                            )}
                            <Badge variant="secondary">
                                {contact.is_active ? 'Active' : 'Inactive'}
                            </Badge>
                        </div>
                        <div className="flex min-w-0 flex-wrap gap-x-6 gap-y-2 text-sm text-muted-foreground">
                            {contact.email && (
                                <span className="flex min-w-0 items-center gap-2 break-all">
                                    <Mail className="size-4 shrink-0" />
                                    {contact.email}
                                </span>
                            )}
                            {contact.phone && (
                                <span className="flex items-center gap-2">
                                    <Phone className="size-4 shrink-0" />
                                    {contact.phone}
                                </span>
                            )}
                            {contact.address && (
                                <span className="flex min-w-0 items-start gap-2 break-words">
                                    <MapPin className="size-4 shrink-0" />
                                    {contact.address}
                                </span>
                            )}
                        </div>
                    </div>
                </div>
                {!contact.is_active && (
                    <Alert>
                        <AlertTitle>Inactive contact</AlertTitle>
                        <AlertDescription>
                            Existing transactions and documents remain
                            available. Reactivate this contact before creating
                            new transactions.
                        </AlertDescription>
                    </Alert>
                )}
                {branding.logo_missing && branding.can_manage && (
                    <Alert>
                        <AlertTitle>
                            School logo not set or unavailable
                        </AlertTitle>
                        <AlertDescription>
                            Add a logo in{' '}
                            <Link
                                className="font-medium text-primary underline"
                                href={organisationSettings().url}
                            >
                                Organization settings
                            </Link>{' '}
                            for newly issued documents. Saved copies keep their
                            original appearance.
                        </AlertDescription>
                    </Alert>
                )}
                {warnings.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>Some balances need review</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc pl-4">
                                {warnings.map((warning) => (
                                    <li key={warning}>{warning}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}
                <Tabs
                    value={filters.tab}
                    onValueChange={(tab) =>
                        apply({ tab: tab as ContactTab, page: 1 })
                    }
                    className="min-w-0 gap-6"
                >
                    <div className="max-w-full overflow-x-auto border-b pb-1">
                        <TabsList
                            variant="line"
                            aria-label="Contact information"
                        >
                            <TabsTrigger value="activity">Activity</TabsTrigger>
                            <TabsTrigger value="details">
                                Contact details
                            </TabsTrigger>
                            <TabsTrigger value="financial">
                                Financial details
                            </TabsTrigger>
                            <TabsTrigger value="documents">
                                Documents
                            </TabsTrigger>
                        </TabsList>
                    </div>
                    <TabsContent value="activity" className="min-w-0">
                        <div className="flex min-w-0 flex-col gap-6">
                            <div className="grid min-w-0 gap-5 lg:grid-cols-[17rem_minmax(0,1fr)]">
                                <div className="flex flex-col gap-4">
                                    <p className="text-xs text-muted-foreground">
                                        Current recorded balances · {currency}
                                    </p>
                                    {customer && (
                                        <ContactBalanceCard
                                            balance={summary.customer}
                                            side="customer"
                                        />
                                    )}
                                    {supplier && (
                                        <ContactBalanceCard
                                            balance={summary.supplier}
                                            side="supplier"
                                        />
                                    )}
                                </div>
                                <ContactCashflow
                                    months={cashflow}
                                    customer={customer}
                                    supplier={supplier}
                                />
                            </div>
                            <Card className="min-w-0">
                                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                                    <CardTitle>Transactions</CardTitle>
                                    {customer && (
                                        <Button
                                            variant={
                                                filters.email === 'pending'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                            size="sm"
                                            onClick={showPending}
                                        >
                                            <Mail className="size-4" />
                                            Invoices to email
                                            <Badge variant="secondary">
                                                {summary.pending_send_count}
                                            </Badge>
                                        </Button>
                                    )}
                                </CardHeader>
                                <CardContent className="flex min-w-0 flex-col gap-4">
                                    <div className="flex flex-wrap items-end gap-3">
                                        <div className="flex min-w-0 flex-1 basis-56 flex-col gap-2">
                                            <Label htmlFor="contact-activity-search">
                                                Search transactions
                                            </Label>
                                            <div className="relative">
                                                <Search
                                                    aria-hidden="true"
                                                    className="absolute top-3 left-3 size-4 text-muted-foreground"
                                                />
                                                <Input
                                                    id="contact-activity-search"
                                                    value={current.search}
                                                    onChange={(event) =>
                                                        applyDebounced({
                                                            search: event.target
                                                                .value,
                                                            page: 1,
                                                        })
                                                    }
                                                    placeholder="Document number or reference"
                                                    className="pl-9"
                                                />
                                            </div>
                                        </div>
                                        <div className="flex basis-40 flex-col gap-2">
                                            <Label htmlFor="contact-activity-category">
                                                Transaction type
                                            </Label>
                                            <Select
                                                value={current.category}
                                                onValueChange={(value) =>
                                                    changeCategory(
                                                        value as ContactActivityCategory,
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="contact-activity-category"
                                                    className="w-full"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectGroup>
                                                        {categories
                                                            .filter(
                                                                (category) =>
                                                                    category.value ===
                                                                        'payments' ||
                                                                    (category.value ===
                                                                    'bills'
                                                                        ? supplier
                                                                        : customer),
                                                            )
                                                            .map((category) => (
                                                                <SelectItem
                                                                    key={
                                                                        category.value
                                                                    }
                                                                    value={
                                                                        category.value
                                                                    }
                                                                >
                                                                    {
                                                                        category.label
                                                                    }
                                                                </SelectItem>
                                                            ))}
                                                    </SelectGroup>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="flex basis-40 flex-col gap-2">
                                            <Label htmlFor="contact-activity-status">
                                                Status
                                            </Label>
                                            <Select
                                                value={current.status || 'all'}
                                                onValueChange={(status) =>
                                                    apply({
                                                        status:
                                                            status === 'all'
                                                                ? ''
                                                                : status,
                                                        page: 1,
                                                    })
                                                }
                                            >
                                                <SelectTrigger
                                                    id="contact-activity-status"
                                                    className="w-full"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectGroup>
                                                        <SelectItem value="all">
                                                            All statuses
                                                        </SelectItem>
                                                        {statuses.map(
                                                            (status) => (
                                                                <SelectItem
                                                                    key={status}
                                                                    value={
                                                                        status
                                                                    }
                                                                >
                                                                    {contactActivityStatus(
                                                                        status,
                                                                    )}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectGroup>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        {(current.search ||
                                            current.status ||
                                            current.email === 'pending') && (
                                            <Button
                                                variant="ghost"
                                                onClick={() =>
                                                    apply({
                                                        search: '',
                                                        status: '',
                                                        email: 'all',
                                                        page: 1,
                                                    })
                                                }
                                            >
                                                Clear filters
                                            </Button>
                                        )}
                                    </div>
                                    {filters.email === 'pending' && (
                                        <p className="text-sm text-muted-foreground">
                                            Issued invoices without a recorded
                                            email request. Review each recipient
                                            before sending.
                                        </p>
                                    )}
                                    {activity ? (
                                        <ContactActivityTable
                                            activity={activity}
                                            category={filters.category}
                                            filters={filters}
                                            onSend={sendInvoice}
                                            contactEmail={contact.email}
                                            onPageChange={(page) =>
                                                router.get(
                                                    contactsShow(contact.id)
                                                        .url,
                                                    { ...current, page },
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                            onSortChange={(sort) =>
                                                apply({
                                                    sort:
                                                        (sort?.column as
                                                            | 'date'
                                                            | 'number'
                                                            | 'amount') ||
                                                        'date',
                                                    direction:
                                                        sort?.direction ??
                                                        'desc',
                                                    page: 1,
                                                })
                                            }
                                        />
                                    ) : (
                                        <Skeleton className="h-48 w-full" />
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </TabsContent>
                    <TabsContent value="details" className="min-w-0">
                        <div className="grid min-w-0 gap-6 lg:grid-cols-2">
                            <Card className="min-w-0">
                                <CardHeader>
                                    <CardTitle>Contact information</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <dl>
                                        <Detail label="Name">
                                            {contact.name}
                                        </Detail>
                                        <Detail label="Contact code">
                                            {contact.code}
                                        </Detail>
                                        <Detail label="Email">
                                            {contact.email}
                                        </Detail>
                                        <Detail label="Phone">
                                            {contact.phone}
                                        </Detail>
                                        <Detail label="Address">
                                            {contact.address}
                                        </Detail>
                                        <Detail label="Tax identifier">
                                            {contact.tin}
                                        </Detail>
                                        <Detail label="Notes">
                                            {contact.notes}
                                        </Detail>
                                    </dl>
                                </CardContent>
                            </Card>
                            <Card className="min-w-0">
                                <CardHeader>
                                    <CardTitle>Linked students</CardTitle>
                                    <p className="text-sm text-muted-foreground">
                                        Students this contact pays for.
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    {students.length ? (
                                        <ul className="divide-y">
                                            {students.map((student) => (
                                                <li
                                                    key={student.id}
                                                    className="flex flex-wrap items-center justify-between gap-3 py-3"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="font-medium break-words">
                                                            {
                                                                student.student_name
                                                            }
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {student.relationship ||
                                                                'Billing contact'}
                                                        </p>
                                                    </div>
                                                    {student.is_primary_payer && (
                                                        <Badge variant="outline">
                                                            Primary payer
                                                        </Badge>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No students are linked to this
                                            contact.
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </TabsContent>
                    <TabsContent value="financial" className="min-w-0">
                        <Card>
                            <CardHeader>
                                <CardTitle>Financial settings</CardTitle>
                                <p className="text-sm text-muted-foreground">
                                    Contact overrides take precedence over the
                                    organisation defaults.
                                </p>
                            </CardHeader>
                            <CardContent>
                                <dl>
                                    <Detail label="Currency">{currency}</Detail>
                                    <Detail label="Receivable account">
                                        {accounts.receivable
                                            ? `${accounts.receivable.code} · ${accounts.receivable.name}${contact.receivable_account_id ? ' (contact override)' : ' (organisation default)'}`
                                            : 'Not configured'}
                                    </Detail>
                                    <Detail label="Payable account">
                                        {accounts.payable
                                            ? `${accounts.payable.code} · ${accounts.payable.name}${contact.payable_account_id ? ' (contact override)' : ' (organisation default)'}`
                                            : 'Not configured'}
                                    </Detail>
                                </dl>
                                <div className="mt-5 flex flex-wrap gap-3">
                                    {can.customer_statement && (
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={
                                                    statementsIndex({
                                                        query: {
                                                            ...query,
                                                            type: 'customer',
                                                        },
                                                    }).url
                                                }
                                            >
                                                Customer statement
                                            </Link>
                                        </Button>
                                    )}
                                    {can.supplier_statement && (
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={
                                                    statementsIndex({
                                                        query: {
                                                            ...query,
                                                            type: 'supplier',
                                                        },
                                                    }).url
                                                }
                                            >
                                                Supplier statement
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                                {((summary.customer.has_history &&
                                    !contact.is_customer) ||
                                    (summary.supplier.has_history &&
                                        !contact.is_supplier)) && (
                                    <p className="mt-4 text-sm text-muted-foreground">
                                        Historical activity remains visible.
                                        Preparing a new statement requires the
                                        corresponding customer or supplier role.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </TabsContent>
                    <TabsContent value="documents" className="min-w-0">
                        <Card className="min-w-0">
                            <CardHeader>
                                <CardTitle>Saved documents</CardTitle>
                                <p className="text-sm text-muted-foreground">
                                    Original issued copies. New statements and
                                    payment acknowledgements are prepared from
                                    their own pages.
                                </p>
                            </CardHeader>
                            <CardContent className="min-w-0">
                                {documents ? (
                                    <ContactDocuments
                                        documents={documents}
                                        onPageChange={(page) =>
                                            router.get(
                                                contactsShow(contact.id).url,
                                                { ...current, page },
                                                {
                                                    preserveState: true,
                                                    preserveScroll: true,
                                                },
                                            )
                                        }
                                    />
                                ) : (
                                    <Skeleton className="h-48 w-full" />
                                )}
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>
            </PageContainer>
            <ContactEditSheet
                open={editing}
                onOpenChange={setEditing}
                contact={contact}
                receivableAccountOptions={receivableAccountOptions}
                payableAccountOptions={payableAccountOptions}
            />
            {emailInvoice && (
                <InvoiceEmailDialog
                    key={`${emailInvoice.id}:${emailInvoice.sent_at}`}
                    invoice={emailInvoice}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEmailInvoice(null);
                        }
                    }}
                />
            )}
        </RecordCurrency>
    );
}

ContactShow.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Contacts', href: contactsIndex().url },
        { title: 'Contact details', href: '#' },
    ],
};
