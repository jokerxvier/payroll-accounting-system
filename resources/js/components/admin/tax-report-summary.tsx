import type { ReactNode } from 'react';
import { Money } from '@/components/money';
import { Card, CardContent } from '@/components/ui/card';

export function TaxReportSummary({
    items,
}: {
    items: { label: string; amount: number; description: ReactNode }[];
}) {
    return (
        <div className="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-3">
            {items.map((item) => (
                <Card key={item.label} className="min-w-0">
                    <CardContent className="space-y-2 pt-6">
                        <p className="text-sm font-medium text-muted-foreground">
                            {item.label}
                        </p>
                        <div className="overflow-x-auto text-2xl font-semibold">
                            <Money
                                amount={item.amount / 100}
                                signed
                                className="text-inherit"
                            />
                        </div>
                        <div className="text-xs leading-relaxed text-muted-foreground">
                            {item.description}
                        </div>
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}
