import { Money } from '@/components/money';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { formatDate } from '@/lib/format-date';
import type { ContactStatementPreview } from '@/types/contact-statement';

export function ContactStatementBalances({
    report,
}: {
    report: ContactStatementPreview;
}) {
    const customer = report.type === 'customer';
    const rows = [
        ...(customer
            ? [
                  {
                      label: 'Unused customer credit',
                      opening: report.opening.unapplied_credit_centavos,
                      closing: report.closing.unapplied_credit_centavos,
                  },
              ]
            : []),
        {
            label: customer ? 'Customer advances' : 'Supplier advances',
            opening: report.opening.advance_centavos,
            closing: report.closing.advance_centavos,
        },
        {
            label: 'Net position',
            opening: report.opening.net_centavos,
            closing: report.closing.net_centavos,
        },
    ];

    return (
        <Card className="min-w-0">
            <CardContent className="grid min-w-0 gap-6 lg:grid-cols-2">
                <div className="flex min-w-0 flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-sm font-medium">
                            {customer ? 'Unpaid invoices' : 'Unpaid bills'} at{' '}
                            {formatDate(report.period.to)}
                        </h2>
                        {report.blocking_errors.length > 0 && (
                            <Badge variant="destructive">
                                Incomplete preview
                            </Badge>
                        )}
                    </div>
                    <p className="max-w-full overflow-x-auto font-serif text-2xl font-semibold tabular-nums sm:text-3xl">
                        <Money amount={report.closing.unpaid_centavos / 100} />
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {customer
                            ? 'Owed by this customer'
                            : 'Owed to this supplier'}{' '}
                        before unused {customer ? 'credits and ' : ''}advances.
                    </p>
                    <dl className="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1 border-t pt-3 text-sm">
                        <dt className="text-muted-foreground">
                            Opening unpaid {customer ? 'invoices' : 'bills'}
                        </dt>
                        <dd className="max-w-full overflow-x-auto">
                            <Money
                                amount={report.opening.unpaid_centavos / 100}
                            />
                        </dd>
                    </dl>
                </div>
                <div className="@container flex min-w-0 flex-col gap-3 border-t pt-4 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6">
                    <div
                        className="hidden grid-cols-3 gap-2 text-xs text-muted-foreground @md:grid"
                        aria-hidden="true"
                    >
                        <span>Balance breakdown</span>
                        <span className="text-right">Opening</span>
                        <span className="text-right">Closing</span>
                    </div>
                    <dl className="flex flex-col gap-3 text-sm">
                        {rows.map((row) => (
                            <div
                                key={row.label}
                                className="grid min-w-0 grid-cols-1 gap-2 @md:grid-cols-3 @md:items-baseline"
                            >
                                <dt>
                                    {row.label}
                                    {row.label === 'Net position' && (
                                        <span className="block text-xs text-muted-foreground">
                                            Informational
                                        </span>
                                    )}
                                </dt>
                                <dd className="flex min-w-0 items-baseline justify-between gap-3 @md:block @md:text-right">
                                    <span className="text-xs text-muted-foreground @md:sr-only">
                                        Opening
                                    </span>
                                    <span className="block min-w-0 overflow-x-auto">
                                        <Money
                                            amount={row.opening / 100}
                                            signed={row.opening < 0}
                                        />
                                    </span>
                                </dd>
                                <dd className="flex min-w-0 items-baseline justify-between gap-3 @md:block @md:text-right">
                                    <span className="text-xs text-muted-foreground @md:sr-only">
                                        Closing
                                    </span>
                                    <span className="block min-w-0 overflow-x-auto">
                                        <Money
                                            amount={row.closing / 100}
                                            signed={row.closing < 0}
                                        />
                                    </span>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="border-t pt-3 text-xs leading-relaxed text-muted-foreground">
                        Net position is unpaid{' '}
                        {customer
                            ? 'invoices less unused credits and customer advances'
                            : 'bills less supplier advances'}
                        . This does not apply payments or credits. Customer and
                        supplier balances remain separate.
                    </p>
                </div>
            </CardContent>
        </Card>
    );
}
