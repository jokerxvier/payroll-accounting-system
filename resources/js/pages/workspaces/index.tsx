import { Head, Link, router, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    getWorkspaceNavigation,
    readWorkspacePreference,
} from '@/lib/workspaces';
import { dashboard } from '@/routes';

export default function WorkspaceEntry() {
    const { auth, currentTenant, sidebarHiddenSections, workspacePermissions } =
        usePage().props;
    const available = getWorkspaceNavigation(
        auth.user?.roles ?? [],
        sidebarHiddenSections ?? [],
        workspacePermissions,
    );
    const preferred = readWorkspacePreference(
        auth.user.id,
        currentTenant?.id ?? null,
    );
    const selected =
        available.find((workspace) => workspace.id === preferred) ??
        available[0];
    const destination = selected?.href ?? dashboard();
    const href =
        typeof destination === 'string' ? destination : destination.url;
    const opened = useRef(false);

    useEffect(() => {
        if (!opened.current) {
            opened.current = true;
            router.visit(href, { replace: true });
        }
    }, [href]);

    return (
        <>
            <Head title="Opening workspace" />
            <main className="flex min-h-svh items-center justify-center bg-background p-6">
                <div className="flex max-w-md flex-col items-center gap-4 text-center">
                    <Loader2
                        className="size-6 animate-spin text-muted-foreground"
                        aria-hidden="true"
                    />
                    <h1 className="font-serif text-2xl" role="status">
                        Opening {selected?.title ?? 'your dashboard'}…
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {currentTenant?.name}
                    </p>
                    <Button asChild variant="outline">
                        <Link href={href}>Continue</Link>
                    </Button>
                </div>
            </main>
        </>
    );
}
