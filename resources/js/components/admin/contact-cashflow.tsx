import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, Tooltip, XAxis, YAxis } from 'recharts';
import { Money } from '@/components/money';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    CHART_COLORS,
    ChartContainer,
    ChartTooltip,
} from '@/components/ui/chart';
import { DataTable } from '@/components/ui/data-table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useMoneyFormatter } from '@/hooks/use-money-formatter';
import type { ContactCashflowMonth } from '@/types/contact';

interface ContactCashflowProps {
    months: ContactCashflowMonth[];
    customer: boolean;
    supplier: boolean;
}

export function ContactCashflow({
    months,
    customer,
    supplier,
}: ContactCashflowProps) {
    const [view, setView] = useState('graph');
    const { formatMoneyCompact } = useMoneyFormatter();
    const title =
        customer && supplier
            ? 'Receipts and payments'
            : supplier
              ? 'Supplier payments'
              : 'Customer receipts';
    const columns: ColumnDef<ContactCashflowMonth>[] = [
        { accessorKey: 'label', header: 'Month' },
        ...(customer
            ? [
                  {
                      accessorKey: 'receipts_centavos',
                      header: 'Customer receipts',
                      meta: { align: 'right' as const },
                      cell: ({
                          row,
                      }: {
                          row: { original: ContactCashflowMonth };
                      }) => (
                          <Money
                              amount={row.original.receipts_centavos / 100}
                          />
                      ),
                  },
              ]
            : []),
        ...(supplier
            ? [
                  {
                      accessorKey: 'payments_centavos',
                      header: 'Supplier payments',
                      meta: { align: 'right' as const },
                      cell: ({
                          row,
                      }: {
                          row: { original: ContactCashflowMonth };
                      }) => (
                          <Money
                              amount={row.original.payments_centavos / 100}
                          />
                      ),
                  },
              ]
            : []),
    ];

    return (
        <Card className="min-w-0">
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <CardTitle>{title}</CardTitle>
                    <p className="text-xs text-muted-foreground">
                        Last 12 months · current month through today
                    </p>
                </div>
                <ToggleGroup
                    type="single"
                    value={view}
                    onValueChange={(value) => value && setView(value)}
                    aria-label="Cash activity display"
                    variant="outline"
                    size="sm"
                >
                    <ToggleGroupItem value="graph">Graph</ToggleGroupItem>
                    <ToggleGroupItem value="table">Table</ToggleGroupItem>
                </ToggleGroup>
            </CardHeader>
            <CardContent className="min-w-0">
                {view === 'table' ? (
                    <div className="max-w-full overflow-x-auto">
                        <DataTable
                            columns={columns}
                            data={months}
                            paginator={{
                                data: months,
                                current_page: 1,
                                last_page: 1,
                                per_page: 12,
                                total: months.length,
                                from: months.length ? 1 : null,
                                to: months.length || null,
                                links: [],
                            }}
                            onPageChange={() => undefined}
                            empty={{ title: 'No payment activity' }}
                            density="compact"
                        />
                    </div>
                ) : (
                    <div
                        role="img"
                        aria-label={`${title} over the last twelve months. Choose Table for exact monthly amounts.`}
                    >
                        <ChartContainer height={240}>
                            <BarChart
                                data={months}
                                margin={{
                                    top: 8,
                                    right: 4,
                                    bottom: 0,
                                    left: 4,
                                }}
                            >
                                <CartesianGrid
                                    vertical={false}
                                    strokeDasharray="3 3"
                                />
                                <XAxis
                                    dataKey="label"
                                    tickFormatter={(value: string) =>
                                        value.slice(0, 3)
                                    }
                                    tickLine={false}
                                    axisLine={false}
                                    minTickGap={12}
                                />
                                <YAxis
                                    tickFormatter={(value: number) =>
                                        formatMoneyCompact(value / 100, {
                                            display: 'hidden',
                                        })
                                    }
                                    tickLine={false}
                                    axisLine={false}
                                    width={58}
                                />
                                <Tooltip
                                    content={({ active, label }) => {
                                        const month = months.find(
                                            (item) => item.label === label,
                                        );

                                        return active && month ? (
                                            <ChartTooltip
                                                title={month.label}
                                                rows={[
                                                    ...(customer
                                                        ? [
                                                              {
                                                                  label: 'Customer receipts',
                                                                  value: (
                                                                      <Money
                                                                          amount={
                                                                              month.receipts_centavos /
                                                                              100
                                                                          }
                                                                      />
                                                                  ),
                                                                  color: CHART_COLORS[0],
                                                              },
                                                          ]
                                                        : []),
                                                    ...(supplier
                                                        ? [
                                                              {
                                                                  label: 'Supplier payments',
                                                                  value: (
                                                                      <Money
                                                                          amount={
                                                                              month.payments_centavos /
                                                                              100
                                                                          }
                                                                      />
                                                                  ),
                                                                  color: CHART_COLORS[2],
                                                              },
                                                          ]
                                                        : []),
                                                ]}
                                            />
                                        ) : null;
                                    }}
                                />
                                {customer && (
                                    <Bar
                                        dataKey="receipts_centavos"
                                        name="Customer receipts"
                                        fill={CHART_COLORS[0]}
                                        radius={[3, 3, 0, 0]}
                                        maxBarSize={36}
                                    />
                                )}
                                {supplier && (
                                    <Bar
                                        dataKey="payments_centavos"
                                        name="Supplier payments"
                                        fill={CHART_COLORS[2]}
                                        radius={[3, 3, 0, 0]}
                                        maxBarSize={36}
                                    />
                                )}
                            </BarChart>
                        </ChartContainer>
                        {customer && supplier && (
                            <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-muted-foreground">
                                <span className="flex items-center gap-2">
                                    <span
                                        aria-hidden="true"
                                        className="size-2 rounded-sm bg-chart-1"
                                    />
                                    Customer receipts
                                </span>
                                <span className="flex items-center gap-2">
                                    <span
                                        aria-hidden="true"
                                        className="size-2 rounded-sm bg-chart-3"
                                    />
                                    Supplier payments
                                </span>
                            </div>
                        )}
                        <p className="mt-3 text-xs text-muted-foreground">
                            Posted payments only, including advances. Credits
                            are shown separately.
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
