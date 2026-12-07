import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useCurrency } from '@/contexts/currency-context';
import { cn } from '@/lib/utils';

interface PageHeaderProps {
    eyebrow?: string;
    title: string;
    description?: React.ReactNode;
    actions?: React.ReactNode;
    titleBadge?: React.ReactNode;
    actionsLayout?: 'inline' | 'below';
    /** When set, renders a "Back" button on the far left, before the title. */
    backHref?: string;
    /** Optional decorative icon shown in a soft accent circle beside the title. */
    icon?: LucideIcon;
    className?: string;
}

export function PageHeader({
    eyebrow,
    title,
    description,
    actions,
    titleBadge,
    actionsLayout = 'inline',
    backHref,
    icon: Icon,
    className,
}: PageHeaderProps) {
    const currency = useCurrency();
    const hasLeading = Boolean(backHref) || Boolean(Icon);

    return (
        <div
            className={cn(
                'flex flex-col gap-3 border-b pb-6',
                // Center the row only when a back button / icon is present;
                // otherwise keep the original title-baseline alignment.
                actionsLayout === 'inline' && 'sm:flex-row sm:justify-between',
                actionsLayout === 'inline' &&
                    (hasLeading ? 'sm:items-center' : 'sm:items-end'),
                actionsLayout === 'below' && 'gap-5',
                className,
            )}
        >
            <div
                className={cn(
                    'flex items-center gap-3 sm:gap-4',
                    actionsLayout === 'below' && 'min-w-0',
                )}
            >
                {backHref && (
                    <Button asChild variant="outline" size="sm">
                        <Link href={backHref}>
                            <ArrowLeft className="mr-1 h-4 w-4" />
                            Back
                        </Link>
                    </Button>
                )}
                {Icon && (
                    <span className="hidden h-11 w-11 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary sm:flex">
                        <Icon className="h-5 w-5" />
                    </span>
                )}
                <div
                    className={cn(
                        'space-y-1',
                        actionsLayout === 'below' && 'min-w-0 flex-1',
                    )}
                >
                    {eyebrow && (
                        <p className="font-mono text-xs tracking-widest text-muted-foreground uppercase">
                            {eyebrow}
                        </p>
                    )}
                    {titleBadge ? (
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <h1 className="font-serif text-2xl font-semibold tracking-tight">
                                {title}
                            </h1>
                            {titleBadge}
                        </div>
                    ) : (
                        <h1 className="font-serif text-2xl font-semibold tracking-tight">
                            {title}
                        </h1>
                    )}
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                    {currency.display === 'hidden' && (
                        <p className="text-xs text-muted-foreground">
                            Amounts in {currency.code}
                        </p>
                    )}
                </div>
            </div>
            {actions && (
                <div
                    className={cn(
                        'flex shrink-0 flex-wrap items-center gap-2',
                        actionsLayout === 'below' && 'w-full min-w-0',
                    )}
                >
                    {actions}
                </div>
            )}
        </div>
    );
}
