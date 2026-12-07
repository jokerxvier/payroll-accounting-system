import { Money } from '@/components/money';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { ContactBalanceSummary } from '@/types/contact';

export function ContactBalanceCard({
    balance,
    side,
}: {
    balance: ContactBalanceSummary;
    side: 'customer' | 'supplier';
}) {
    const customer = side === 'customer';

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle>{customer ? 'Owed to you' : 'You owe'}</CardTitle>
                <p className="text-xs text-muted-foreground">
                    {customer
                        ? 'Unpaid customer invoices'
                        : 'Unpaid supplier bills'}
                </p>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <div className="text-2xl font-semibold tabular-nums">
                    <Money amount={balance.outstanding_centavos / 100} />
                </div>
                <dl className="flex flex-col gap-3 border-t pt-4 text-sm">
                    <div className="flex flex-wrap justify-between gap-2">
                        <dt className="text-muted-foreground">Overdue</dt>
                        <dd>
                            <Money amount={balance.overdue_centavos / 100} />
                        </dd>
                    </div>
                    {customer && (
                        <div className="flex flex-wrap justify-between gap-2">
                            <dt className="text-muted-foreground">
                                Available credit
                            </dt>
                            <dd>
                                <Money
                                    amount={
                                        balance.available_credit_centavos / 100
                                    }
                                />
                            </dd>
                        </div>
                    )}
                    <div className="flex flex-wrap justify-between gap-2">
                        <dt className="text-muted-foreground">
                            {customer
                                ? 'Customer advances'
                                : 'Supplier advances'}
                        </dt>
                        <dd>
                            <Money amount={balance.advance_centavos / 100} />
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>
    );
}
