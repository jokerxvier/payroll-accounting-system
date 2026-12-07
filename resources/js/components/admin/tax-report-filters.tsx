import { useForm } from '@inertiajs/react';
import { ReportRangeFilter } from '@/components/admin/report-range-filter';
import InputError from '@/components/input-error';
import type { TaxReportFilters as Filters } from '@/types/tax-report';

export function TaxReportFilters({
    filters,
    href,
}: {
    filters: Filters;
    href: string;
}) {
    const form = useForm({
        from: filters.from,
        to: filters.to,
        ...(filters.per_page ? { per_page: filters.per_page } : {}),
    });

    return (
        <div className="no-print min-w-0 space-y-2">
            <ReportRangeFilter
                preset="custom"
                showPresets={false}
                from={form.data.from}
                to={form.data.to}
                processing={form.processing}
                onPreset={() => {}}
                onFrom={(from) => form.setData('from', from)}
                onTo={(to) => form.setData('to', to)}
                onApply={() =>
                    form.get(href, {
                        preserveScroll: true,
                        preserveState: true,
                    })
                }
            />
            <InputError message={form.errors.from} role="alert" />
            <InputError message={form.errors.to} role="alert" />
            <InputError message={form.errors.per_page} role="alert" />
        </div>
    );
}
