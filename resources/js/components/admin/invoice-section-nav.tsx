import { Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { getInvoiceNavigation } from '@/lib/workspaces';

export function InvoiceSectionNav({
    active,
}: {
    active: 'invoices' | 'recurring-invoices' | 'credit-notes';
}) {
    const { auth, sidebarHiddenSections, workspacePermissions } =
        usePage().props;
    const links = getInvoiceNavigation(
        auth.user?.roles ?? [],
        sidebarHiddenSections ?? [],
        workspacePermissions,
    );

    if (links.length === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Invoice sections"
            className="flex max-w-full gap-2 overflow-x-auto pb-1"
        >
            {links.map((item) => {
                const selected = item.hideKey === `accounting.${active}`;

                return (
                    <Button
                        key={item.title}
                        asChild
                        variant={selected ? 'secondary' : 'ghost'}
                        size="sm"
                    >
                        <Link
                            href={item.href}
                            aria-current={selected ? 'page' : undefined}
                        >
                            {item.title}
                        </Link>
                    </Button>
                );
            })}
        </nav>
    );
}
