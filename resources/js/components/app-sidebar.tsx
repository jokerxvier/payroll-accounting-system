import { Link, router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, RotateCcw } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavUser } from '@/components/nav-user';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useWorkspace } from '@/hooks/use-workspace';
import {
    getAdministrationNavigation,
    isWorkspaceLinkActive,
} from '@/lib/workspaces';
import type { WorkspaceId } from '@/lib/workspaces';
import { dashboard } from '@/routes';
import { switchMethod as adminSchoolsSwitch } from '@/routes/admin/schools';
import { clear as adminSchoolsSwitchClear } from '@/routes/admin/schools/switch';
import type { NavItem } from '@/types';
import type { CurrentTenant } from '@/types/global';

export function AppSidebar() {
    const { url, props } = usePage();
    const {
        auth,
        currentTenant,
        availableTenants,
        tenantOverrideActive,
        sidebarHiddenSections,
        workspacePermissions,
    } = props;
    const { workspace, currentWorkspace, navigation, selectWorkspace } =
        useWorkspace();
    const { isMobile, setOpenMobile } = useSidebar();
    const canSwitchTenant = availableTenants.length > 1;
    const purchaseInvoice =
        props.type === 'purchase' ||
        (typeof props.invoice === 'object' &&
            props.invoice !== null &&
            'type' in props.invoice &&
            props.invoice.type === 'purchase');
    const administrationItems = getAdministrationNavigation(
        auth.user.roles,
        sidebarHiddenSections,
        workspacePermissions,
    );

    const handleSwitchTo = (schoolId: number): void => {
        router.post(
            adminSchoolsSwitch({ school: schoolId }).url,
            {},
            { preserveScroll: false, preserveState: false },
        );
    };
    const handleClearOverride = (): void => {
        router.post(
            adminSchoolsSwitchClear().url,
            {},
            { preserveScroll: false, preserveState: false },
        );
    };
    const closeMobileSidebar = (): void => {
        if (isMobile) {
            setOpenMobile(false);
        }
    };

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={currentWorkspace?.href ?? dashboard()}
                                prefetch
                                onClick={closeMobileSidebar}
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {currentTenant ? (
                    canSwitchTenant ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                className="mx-2 mt-1 flex items-center justify-between gap-1.5 rounded-md border border-sidebar-border/60 bg-sidebar-accent/40 px-2 py-1 text-xs group-data-[collapsible=icon]:hidden hover:bg-sidebar-accent"
                                title={`Active tenant: ${currentTenant.name} (${currentTenant.slug}). Click to switch.`}
                            >
                                <span className="flex min-w-0 items-center gap-1.5">
                                    <TenantMark tenant={currentTenant} />
                                    <span className="truncate font-medium text-sidebar-foreground">
                                        {currentTenant.name}
                                    </span>
                                    {tenantOverrideActive ? (
                                        <span className="ml-1 rounded bg-amber-100 px-1 text-[9px] font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">
                                            PINNED
                                        </span>
                                    ) : null}
                                </span>
                                <ChevronsUpDown
                                    className="h-3 w-3 flex-shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-64">
                                <DropdownMenuLabel>
                                    Switch tenant
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                {availableTenants.map((tenant) => (
                                    <DropdownMenuItem
                                        key={tenant.id}
                                        onClick={() =>
                                            handleSwitchTo(tenant.id)
                                        }
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <span className="flex flex-col gap-0.5">
                                            <span className="text-sm font-medium">
                                                {tenant.name}
                                            </span>
                                            <span className="font-mono text-[10px] text-muted-foreground">
                                                {tenant.slug}
                                            </span>
                                        </span>
                                        {tenant.id === currentTenant.id ? (
                                            <Check
                                                className="h-4 w-4 text-primary"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                    </DropdownMenuItem>
                                ))}
                                {tenantOverrideActive ? (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            onClick={handleClearOverride}
                                            className="text-muted-foreground"
                                        >
                                            <RotateCcw
                                                className="mr-2 h-3 w-3"
                                                aria-hidden="true"
                                            />
                                            Clear override
                                        </DropdownMenuItem>
                                    </>
                                ) : null}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : (
                        <div
                            className="mx-2 mt-1 flex items-center gap-1.5 rounded-md border border-sidebar-border/60 bg-sidebar-accent/40 px-2 py-1 text-xs group-data-[collapsible=icon]:hidden"
                            title={`Active tenant: ${currentTenant.name} (${currentTenant.slug})`}
                        >
                            <TenantMark tenant={currentTenant} />
                            <span className="truncate font-medium text-sidebar-foreground">
                                {currentTenant.name}
                            </span>
                        </div>
                    )
                ) : null}
                {currentWorkspace && (
                    <SidebarMenu className="mt-2">
                        <SidebarMenuItem>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <SidebarMenuButton
                                        size="lg"
                                        aria-label={`Workspace: ${currentWorkspace.title}. Switch workspace`}
                                        tooltip={`Workspace: ${currentWorkspace.title}`}
                                        className="border border-sidebar-border bg-sidebar-accent/50 data-[state=open]:bg-sidebar-accent"
                                    >
                                        <currentWorkspace.icon
                                            className="size-4 text-primary"
                                            aria-hidden="true"
                                        />
                                        <span className="grid flex-1 gap-0.5 text-left group-data-[collapsible=icon]:hidden">
                                            <span className="text-[0.6875rem] leading-none text-muted-foreground">
                                                Workspace
                                            </span>
                                            <span className="text-sm font-semibold">
                                                {currentWorkspace.title}
                                            </span>
                                        </span>
                                        <ChevronsUpDown
                                            className="ml-auto size-4 group-data-[collapsible=icon]:hidden"
                                            aria-hidden="true"
                                        />
                                    </SidebarMenuButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="start"
                                    side={isMobile ? 'bottom' : 'right'}
                                    className="w-64"
                                >
                                    <DropdownMenuLabel>
                                        Switch workspace
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    {navigation.map((item) => (
                                        <DropdownMenuItem
                                            key={item.id}
                                            aria-label={
                                                item.id === workspace
                                                    ? `${item.title}, current workspace`
                                                    : item.title
                                            }
                                            aria-description={item.description}
                                            onSelect={() => {
                                                closeMobileSidebar();
                                                selectWorkspace(item.id);
                                            }}
                                            className="gap-3 py-2.5"
                                        >
                                            <item.icon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-medium">
                                                    {item.title}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {item.description}
                                                </span>
                                            </span>
                                            {item.id === workspace && (
                                                <Check
                                                    className="size-4 text-primary"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            {item.id === workspace && (
                                                <span className="sr-only">
                                                    Current workspace
                                                </span>
                                            )}
                                        </DropdownMenuItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarHeader>
            <SidebarContent>
                {currentWorkspace && (
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>
                            {currentWorkspace.title}
                        </SidebarGroupLabel>
                        <NavLinks
                            items={currentWorkspace.items}
                            url={url}
                            workspace={workspace}
                            purchaseInvoice={purchaseInvoice}
                            onNavigate={closeMobileSidebar}
                        />
                    </SidebarGroup>
                )}
            </SidebarContent>
            <SidebarFooter>
                <NavLinks
                    items={administrationItems}
                    url={url}
                    workspace={workspace}
                    purchaseInvoice={purchaseInvoice}
                    onNavigate={closeMobileSidebar}
                />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

function NavLinks({
    items,
    url,
    workspace,
    purchaseInvoice,
    onNavigate,
}: {
    items: NavItem[];
    url: string;
    workspace: WorkspaceId | null;
    purchaseInvoice: boolean;
    onNavigate: () => void;
}) {
    return (
        <SidebarMenu>
            {items.map((item) => {
                const active = isWorkspaceLinkActive(
                    item,
                    url,
                    workspace,
                    purchaseInvoice,
                );

                return (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton
                            asChild
                            isActive={active}
                            tooltip={item.title}
                        >
                            <Link
                                href={item.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                onClick={onNavigate}
                            >
                                {item.icon && <item.icon aria-hidden="true" />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                );
            })}
        </SidebarMenu>
    );
}

function TenantMark({ tenant }: { tenant: CurrentTenant }) {
    if (tenant.logo_url) {
        return (
            <img
                src={tenant.logo_url}
                alt=""
                className="h-3.5 w-3.5 flex-shrink-0 rounded-[2px] object-contain"
            />
        );
    }

    return (
        <Building2
            className="h-3 w-3 flex-shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
    );
}
