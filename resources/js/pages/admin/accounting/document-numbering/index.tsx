import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { index, update } from '@/routes/admin/document-numbering';
import type {
    DocumentNumberingProps,
    DocumentNumberSeries,
} from '@/types/document-numbering';

function SeriesForm({ series }: { series: DocumentNumberSeries }) {
    const form = useForm({
        type: series.type,
        prefix: series.prefix,
        padding: series.padding,
        reset_annually: series.reset_annually,
        next_number: series.next_number,
        year: series.year,
    });
    const preview = `${form.data.prefix}${form.data.reset_annually ? `-${series.year}` : ''}-${String(form.data.next_number).padStart(Math.min(12, Math.max(1, form.data.padding)), '0')}`;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.patch(update().url, { preserveScroll: true });
    };
    const errors = Object.values(form.errors).join(' ');

    return (
        <Card>
            <CardHeader>
                <CardTitle>{series.label}</CardTitle>
                <CardDescription>
                    Next reference example:{' '}
                    <span className="font-mono">{preview}</span>
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor={`${series.type}-prefix`}>
                                Prefix
                            </Label>
                            <Input
                                id={`${series.type}-prefix`}
                                value={form.data.prefix}
                                onChange={(event) =>
                                    form.setData('prefix', event.target.value)
                                }
                                required
                                maxLength={20}
                                aria-invalid={!!form.errors.prefix}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`${series.type}-padding`}>
                                Number width
                            </Label>
                            <Input
                                id={`${series.type}-padding`}
                                type="number"
                                min={1}
                                max={12}
                                value={form.data.padding}
                                onChange={(event) =>
                                    form.setData(
                                        'padding',
                                        Number(event.target.value),
                                    )
                                }
                                required
                                aria-invalid={!!form.errors.padding}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`${series.type}-next`}>
                                Next number
                            </Label>
                            <Input
                                id={`${series.type}-next`}
                                type="number"
                                min={1}
                                step={1}
                                value={form.data.next_number}
                                onChange={(event) =>
                                    form.setData(
                                        'next_number',
                                        Number(event.target.value),
                                    )
                                }
                                required
                                aria-invalid={!!form.errors.next_number}
                            />
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Switch
                            id={`${series.type}-annual`}
                            checked={form.data.reset_annually}
                            onCheckedChange={(value) =>
                                form.setData('reset_annually', value)
                            }
                        />
                        <Label htmlFor={`${series.type}-annual`}>
                            Include issue year and restart numbering annually
                        </Label>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {form.data.reset_annually
                            ? `The next number applies to documents issued in ${series.year}. Prefix, width and annual-reset settings apply to future documents in this series.`
                            : 'One continuous sequence is used across all issue years.'}{' '}
                        Existing and imported references are checked before a
                        number is assigned.
                    </p>
                    {errors && (
                        <Alert>
                            <AlertDescription>{errors}</AlertDescription>
                        </Alert>
                    )}
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Saving…'
                                : `Save ${series.label.toLowerCase()}`}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

export default function DocumentNumberingIndex({
    series,
    year,
}: DocumentNumberingProps) {
    const [selectedYear, setSelectedYear] = useState(String(year));

    return (
        <>
            <Head title="Document numbering" />
            <PageContainer>
                <PageHeader
                    title="Document numbering"
                    description="Internal references for this organisation’s new documents. Existing invoice, bill, credit-note, acknowledgement and statement numbers never change."
                />
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(index().url, { year: selectedYear });
                    }}
                    className="flex items-end gap-3"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="numbering-year">Issue year</Label>
                        <Input
                            id="numbering-year"
                            type="number"
                            min={2000}
                            max={2199}
                            value={selectedYear}
                            onChange={(event) =>
                                setSelectedYear(event.target.value)
                            }
                            required
                        />
                    </div>
                    <Button type="submit" variant="outline">
                        View year
                    </Button>
                </form>
                {series.map((item) => (
                    <SeriesForm
                        key={`${item.type}:${item.year}:${item.prefix}:${item.next_number}:${item.padding}:${item.reset_annually}`}
                        series={item}
                    />
                ))}
            </PageContainer>
        </>
    );
}

DocumentNumberingIndex.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Document numbering', href: '/admin/document-numbering' },
    ],
};
