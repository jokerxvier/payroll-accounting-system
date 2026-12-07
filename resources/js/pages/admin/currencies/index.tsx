import { Head, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Check, ChevronsUpDown, Coins, LockKeyhole, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { DataTable } from '@/components/ui/data-table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import {
    store as currenciesStore,
    update as currenciesUpdate,
} from '@/routes/admin/currencies';
import type {
    CurrenciesIndexProps,
    CurrencyDefinition,
    CurrencyRow,
} from '@/types/currency';

function AddCurrencyDialog({
    availableCurrencies,
    onClose,
}: {
    availableCurrencies: CurrencyDefinition[];
    onClose: () => void;
}) {
    const [pickerOpen, setPickerOpen] = useState(false);
    const form = useForm({ code: '', is_enabled: true });
    const selected = availableCurrencies.find(
        (currency) => currency.code === form.data.code,
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(currenciesStore().url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && !form.processing && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add currency</DialogTitle>
                    <DialogDescription>
                        Choose an approved currency with two decimal places. Its
                        code, name and symbol are filled in automatically.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-6">
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="currency-code">Currency</Label>
                        <Popover open={pickerOpen} onOpenChange={setPickerOpen}>
                            <PopoverTrigger asChild>
                                <Button
                                    id="currency-code"
                                    type="button"
                                    variant="outline"
                                    role="combobox"
                                    aria-expanded={pickerOpen}
                                    aria-invalid={Boolean(form.errors.code)}
                                    aria-describedby="currency-code-error"
                                    disabled={form.processing}
                                    className="w-full justify-between"
                                >
                                    <span className="truncate">
                                        {selected
                                            ? `${selected.code} — ${selected.name}`
                                            : 'Choose a currency'}
                                    </span>
                                    <ChevronsUpDown data-icon="inline-end" />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                align="start"
                                className="w-(--radix-popover-trigger-width) p-0"
                            >
                                <Command>
                                    <CommandInput
                                        aria-label="Search available currencies"
                                        placeholder="Search by code or name…"
                                    />
                                    <CommandList>
                                        <CommandEmpty>
                                            No matching currency.
                                        </CommandEmpty>
                                        <CommandGroup>
                                            {availableCurrencies.map(
                                                (currency) => (
                                                    <CommandItem
                                                        key={currency.code}
                                                        value={`${currency.code} ${currency.name}`}
                                                        onSelect={() => {
                                                            form.setData(
                                                                'code',
                                                                currency.code,
                                                            );
                                                            form.clearErrors(
                                                                'code',
                                                            );
                                                            setPickerOpen(
                                                                false,
                                                            );
                                                        }}
                                                    >
                                                        <Check
                                                            className={cn(
                                                                selected?.code ===
                                                                    currency.code
                                                                    ? 'opacity-100'
                                                                    : 'opacity-0',
                                                            )}
                                                        />
                                                        {currency.code} —{' '}
                                                        {currency.name}
                                                    </CommandItem>
                                                ),
                                            )}
                                        </CommandGroup>
                                    </CommandList>
                                </Command>
                            </PopoverContent>
                        </Popover>
                        <InputError
                            id="currency-code-error"
                            message={form.errors.code}
                        />
                        {selected && (
                            <p className="text-sm text-muted-foreground">
                                Symbol: {selected.symbol}. Precision: 2 decimal
                                places.
                            </p>
                        )}
                    </div>
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="currency-enabled">
                                Enable for new selections
                            </Label>
                            <p
                                id="currency-enabled-description"
                                className="text-sm text-muted-foreground"
                            >
                                Schools can choose this currency before their
                                currency is locked.
                            </p>
                            <InputError message={form.errors.is_enabled} />
                        </div>
                        <Switch
                            id="currency-enabled"
                            aria-describedby="currency-enabled-description"
                            checked={form.data.is_enabled}
                            onCheckedChange={(value) =>
                                form.setData('is_enabled', value)
                            }
                            disabled={form.processing}
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={!selected || form.processing}
                        >
                            {form.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            Add currency
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function CurrenciesIndex({
    currencies,
    availableCurrencies,
    can,
}: CurrenciesIndexProps) {
    const [adding, setAdding] = useState(false);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [pendingId, setPendingId] = useState<number | null>(null);
    const enabledCount = currencies.filter(
        (currency) => currency.is_enabled,
    ).length;
    const terms = search.trim().toLocaleLowerCase();
    const filtered = currencies.filter((currency) =>
        `${currency.code} ${currency.name}`.toLocaleLowerCase().includes(terms),
    );
    const perPage = 15;
    const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
    const currentPage = Math.min(page, lastPage);
    const pageRows = filtered.slice(
        (currentPage - 1) * perPage,
        currentPage * perPage,
    );

    function toggleCurrency(currency: CurrencyRow) {
        setPendingId(currency.id);
        router.patch(
            currenciesUpdate(currency.id).url,
            {
                is_enabled: !currency.is_enabled,
            },
            {
                preserveScroll: true,
                onError: (errors) =>
                    toast.error(
                        errors.is_enabled ??
                            'Could not update this currency. Please try again.',
                    ),
                onFinish: () => setPendingId(null),
            },
        );
    }

    const columns: ColumnDef<CurrencyRow, unknown>[] = [
        {
            accessorKey: 'code',
            header: 'Code',
            cell: ({ row }) => (
                <span className="font-medium">{row.original.code}</span>
            ),
        },
        { accessorKey: 'name', header: 'Currency' },
        { accessorKey: 'symbol', header: 'Symbol' },
        {
            accessorKey: 'decimal_places',
            header: 'Precision',
            cell: () => '2 decimal places',
        },
        {
            accessorKey: 'schools_count',
            header: 'Schools using',
            meta: { align: 'right' },
        },
        {
            accessorKey: 'is_enabled',
            header: 'Status',
            cell: ({ row }) => (
                <Badge
                    variant={row.original.is_enabled ? 'default' : 'secondary'}
                >
                    {row.original.is_enabled ? 'Enabled' : 'Disabled'}
                </Badge>
            ),
        },
        ...(can.update
            ? [
                  {
                      id: 'actions',
                      header: 'Availability',
                      meta: { align: 'right' as const },
                      cell: ({ row }: { row: { original: CurrencyRow } }) => (
                          <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              disabled={pendingId !== null}
                              aria-label={`${row.original.is_enabled ? 'Disable' : 'Enable'} ${row.original.code}`}
                              onClick={() => toggleCurrency(row.original)}
                              className="min-w-24"
                          >
                              {pendingId === row.original.id && (
                                  <Spinner data-icon="inline-start" />
                              )}
                              {row.original.is_enabled ? 'Disable' : 'Enable'}
                          </Button>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="Currencies" />
            <PageContainer>
                <PageHeader
                    title="Currencies"
                    description="Manage the currencies available to schools across Payroll and Accounting."
                    actions={
                        can.create ? (
                            <Button
                                onClick={() => setAdding(true)}
                                disabled={availableCurrencies.length === 0}
                            >
                                <Plus data-icon="inline-start" />
                                Add currency
                            </Button>
                        ) : undefined
                    }
                />
                <Alert>
                    <LockKeyhole />
                    <AlertTitle>
                        Existing school currencies stay protected
                    </AlertTitle>
                    <AlertDescription>
                        Disabling a currency removes it from new selections.
                        Schools already using it continue unchanged, including
                        their PDFs and Excel exports. A school’s currency still
                        locks once financial records exist; adding a currency
                        does not convert amounts.
                    </AlertDescription>
                </Alert>
                <Card>
                    <CardHeader>
                        <CardTitle>Configured currencies</CardTitle>
                        <CardDescription>
                            {enabledCount} enabled · {currencies.length} total.
                            All support two decimal places; whole amounts
                            display without .00 where applicable.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DataTable
                            columns={columns}
                            data={pageRows}
                            rowKey={(currency) => currency.id}
                            paginator={{
                                current_page: currentPage,
                                last_page: lastPage,
                                per_page: perPage,
                                total: filtered.length,
                                from: filtered.length
                                    ? (currentPage - 1) * perPage + 1
                                    : null,
                                to: filtered.length
                                    ? Math.min(
                                          currentPage * perPage,
                                          filtered.length,
                                      )
                                    : null,
                                data: pageRows,
                                links: [],
                            }}
                            onPageChange={setPage}
                            toolbar={
                                <div className="flex max-w-sm flex-col gap-2">
                                    <Label htmlFor="currency-search">
                                        Search currencies
                                    </Label>
                                    <Input
                                        id="currency-search"
                                        type="search"
                                        placeholder="Search by code or name"
                                        value={search}
                                        onChange={(event) => {
                                            setSearch(event.target.value);
                                            setPage(1);
                                        }}
                                    />
                                </div>
                            }
                            empty={{
                                icon: Coins,
                                title: search
                                    ? 'No matching currencies'
                                    : 'No currencies configured',
                                description: search
                                    ? 'Try another currency code or name.'
                                    : 'Add a currency to make it available to schools.',
                            }}
                        />
                    </CardContent>
                </Card>
            </PageContainer>
            {adding && (
                <AddCurrencyDialog
                    availableCurrencies={availableCurrencies}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}
