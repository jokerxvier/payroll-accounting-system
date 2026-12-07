import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ComponentProps } from 'react';
import { beforeEach, expect, it, vi } from 'vitest';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import {
    readWorkspacePreference,
    writeWorkspacePreference,
} from '@/lib/workspaces';

const page = vi.hoisted(() => ({
    url: '/dashboard',
    props: {
        auth: { user: { id: 7, roles: [] as string[] } },
        currentTenant: {
            id: 10,
            name: 'Oak School',
            slug: 'oak',
            logo_url: null,
        },
        availableTenants: [
            { id: 10, name: 'Oak School', slug: 'oak' },
            { id: 20, name: 'Pine School', slug: 'pine' },
        ],
        tenantOverrideActive: false,
        sidebarHiddenSections: [] as string[],
        workspacePermissions: undefined as Record<string, boolean> | undefined,
        invoice: undefined as { type: string } | undefined,
    },
}));
const viewport = vi.hoisted(() => ({ mobile: false }));
const calls = vi.hoisted(() => ({ post: vi.fn(), visit: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        prefetch,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
        prefetch?: boolean;
    }) => {
        void prefetch;

        return (
            <a href={typeof href === 'string' ? href : href.url} {...props}>
                {children}
            </a>
        );
    },
    usePage: () => page,
    router: calls,
}));
vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => viewport.mobile }));
vi.mock('@/components/nav-user', () => ({
    NavUser: () => <button>Profile menu</button>,
}));

function sidebar(defaultOpen = true) {
    return (
        <TooltipProvider>
            <SidebarProvider defaultOpen={defaultOpen}>
                <SidebarTrigger />
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>
    );
}

beforeEach(() => {
    localStorage.clear();
    vi.clearAllMocks();
    page.url = '/dashboard';
    page.props.auth.user.id = 7;
    page.props.auth.user.roles = [];
    page.props.currentTenant.id = 10;
    page.props.sidebarHiddenSections = [];
    page.props.workspacePermissions = undefined;
    page.props.tenantOverrideActive = false;
    page.props.invoice = undefined;
    viewport.mobile = false;
});

it('shows payroll runs to an approver without maker, catalog or accounting links', () => {
    page.props.auth.user.roles = ['employee', 'payroll-approver'];
    render(sidebar());
    expect(screen.getByRole('link', { name: 'Payroll runs' })).toHaveAttribute(
        'href',
        '/admin/payroll-runs',
    );
    expect(screen.getByRole('link', { name: 'Overview' })).toHaveAttribute(
        'href',
        '/dashboard',
    );

    for (const name of [
        'Preview',
        'Reports',
        'Employees',
        'Pay periods',
        'Payroll settings',
        'Administration settings',
        'Invoices',
    ]) {
        expect(screen.queryByRole('link', { name })).not.toBeInTheDocument();
    }
});

it('uses six payroll links and keeps shared administration in the footer', () => {
    page.props.auth.user.roles = ['super-admin'];
    const { container } = render(sidebar());
    expect(
        container.querySelectorAll('[data-sidebar="content"] a'),
    ).toHaveLength(6);

    for (const name of [
        'Overview',
        'Employees',
        'Payroll runs',
        'Pay periods',
        'Reports',
        'Payroll settings',
    ]) {
        expect(screen.getByRole('link', { name })).toBeInTheDocument();
    }

    expect(
        screen.getByRole('link', { name: 'Administration settings' }),
    ).toHaveAttribute('href', '/admin/workspaces/administration/settings');
    expect(
        screen.getByRole('button', { name: 'Profile menu' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Invoices' }),
    ).not.toBeInTheDocument();
});

it('includes a direct recurring invoices link when an accounting route overrides the saved payroll workspace', () => {
    page.props.auth.user.roles = ['super-admin'];
    writeWorkspacePreference(7, 10, 'payroll');
    page.url = '/admin/reports/contact-statements?contact_id=10&type=supplier';
    const { container } = render(sidebar());
    expect(
        container.querySelectorAll('[data-sidebar="content"] a'),
    ).toHaveLength(9);
    expect(
        screen.getByRole('link', { name: 'Recurring invoices' }),
    ).toHaveAttribute('href', '/admin/recurring-invoices');
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Accounting. Switch workspace',
        }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Reports' })).toHaveAttribute(
        'aria-current',
        'page',
    );
    expect(screen.getByRole('link', { name: 'Overview' })).toHaveAttribute(
        'href',
        '/admin/reports/accounting-dashboard',
    );
    expect(
        screen.queryByRole('link', { name: 'Payroll runs' }),
    ).not.toBeInTheDocument();
    expect(readWorkspacePreference(7, 10)).toBe('accounting');
});

it('highlights only Recurring invoices when creating a schedule', () => {
    page.props.auth.user.roles = ['accountant'];
    page.url = '/admin/recurring-invoices/create';
    render(sidebar());
    expect(
        screen.getByRole('link', { name: 'Recurring invoices' }),
    ).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('link', { name: 'Invoices' })).not.toHaveAttribute(
        'aria-current',
        'page',
    );
});

it('retains the workspace on shared administration and personal settings pages', () => {
    page.props.auth.user.roles = ['super-admin'];
    writeWorkspacePreference(7, 10, 'accounting');
    page.url = '/admin/organization';
    const { rerender } = render(sidebar());
    expect(
        screen.getByRole('link', { name: 'Administration settings' }),
    ).toHaveAttribute('aria-current', 'page');
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Accounting. Switch workspace',
        }),
    ).toBeInTheDocument();
    page.url = '/settings/profile';
    rerender(sidebar());
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Accounting. Switch workspace',
        }),
    ).toBeInTheDocument();
});

it('switches with the keyboard in the collapsed sidebar and persists the selection', async () => {
    page.props.auth.user.roles = ['super-admin'];
    render(sidebar(false));
    const trigger = screen.getByRole('button', {
        name: 'Workspace: Payroll. Switch workspace',
    });
    act(() => trigger.focus());
    fireEvent.keyDown(trigger, { key: 'Enter' });
    const accounting = await screen.findByRole('menuitem', {
        name: 'Accounting',
    });
    fireEvent.keyDown(accounting, { key: 'Enter' });
    await waitFor(() =>
        expect(calls.visit).toHaveBeenCalledWith(
            '/admin/reports/accounting-dashboard',
        ),
    );
    expect(readWorkspacePreference(7, 10)).toBe('accounting');
});

it('retains the school switcher and current school context', async () => {
    page.props.auth.user.roles = ['super-admin'];
    render(sidebar());
    const trigger = screen.getByRole('button', { name: 'Oak School' });
    fireEvent.keyDown(trigger, { key: 'Enter' });
    fireEvent.click(
        await screen.findByRole('menuitem', { name: /Pine School/ }),
    );
    expect(calls.post).toHaveBeenCalledWith(
        '/admin/schools/switch/20',
        {},
        { preserveScroll: false, preserveState: false },
    );
});

it('keeps preferences separate when changing schools or users on shared pages', () => {
    page.props.auth.user.roles = ['super-admin'];
    page.url = '/settings/profile';
    writeWorkspacePreference(7, 10, 'accounting');
    writeWorkspacePreference(7, 20, 'payroll');
    const { rerender } = render(sidebar());
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Accounting. Switch workspace',
        }),
    ).toBeInTheDocument();
    page.props.currentTenant.id = 20;
    rerender(sidebar());
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Payroll. Switch workspace',
        }),
    ).toBeInTheDocument();
    page.props.currentTenant.id = 10;
    page.props.auth.user.id = 8;
    rerender(sidebar());
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Payroll. Switch workspace',
        }),
    ).toBeInTheDocument();
    expect(readWorkspacePreference(7, 10)).toBe('accounting');
});

it('honours server permissions even if the role name is platform-admin', () => {
    page.props.auth.user.roles = ['platform-admin'];
    page.props.workspacePermissions = {
        'accounting.dashboard': true,
        'accounting.invoices': true,
    };
    page.url = '/admin/invoices';
    render(sidebar());
    expect(screen.getByRole('link', { name: 'Invoices' })).toBeInTheDocument();

    for (const name of [
        'Payroll runs',
        'Books',
        'Reports',
        'Accounting settings',
        'Administration settings',
    ]) {
        expect(screen.queryByRole('link', { name })).not.toBeInTheDocument();
    }
});

it('falls back safely when the remembered workspace becomes hidden', () => {
    page.props.auth.user.roles = ['super-admin'];
    page.props.sidebarHiddenSections = ['accounting'];
    page.url = '/settings/profile';
    writeWorkspacePreference(7, 10, 'accounting');
    render(sidebar());
    expect(
        screen.getByRole('button', {
            name: 'Workspace: Payroll. Switch workspace',
        }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Invoices' }),
    ).not.toBeInTheDocument();
});

it('does not invent a workspace when all modules are hidden', () => {
    page.props.auth.user.roles = ['employee'];
    page.props.sidebarHiddenSections = ['payroll', 'accounting'];
    render(sidebar());
    expect(
        screen.queryByRole('button', { name: /Switch workspace/ }),
    ).not.toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Overview' }),
    ).not.toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Profile menu' }),
    ).toBeInTheDocument();
});

it('marks Bills active on a purchase detail page without a type query', () => {
    page.props.auth.user.roles = ['accountant'];
    page.props.invoice = { type: 'purchase' };
    page.url = '/admin/invoices/19';
    render(sidebar());
    expect(screen.getByRole('link', { name: 'Bills' })).toHaveAttribute(
        'aria-current',
        'page',
    );
    expect(screen.getByRole('link', { name: 'Invoices' })).not.toHaveAttribute(
        'aria-current',
    );
});

it('keeps the switcher usable in the mobile drawer and closes the drawer after switching', async () => {
    viewport.mobile = true;
    page.props.auth.user.roles = ['super-admin'];
    render(sidebar());
    fireEvent.click(screen.getByRole('button', { name: 'Toggle sidebar' }));
    const trigger = await screen.findByRole('button', {
        name: 'Workspace: Payroll. Switch workspace',
    });
    fireEvent.keyDown(trigger, { key: 'Enter' });
    fireEvent.click(
        await screen.findByRole('menuitem', { name: 'Accounting' }),
    );
    expect(calls.visit).toHaveBeenCalledWith(
        '/admin/reports/accounting-dashboard',
    );
    await waitFor(() =>
        expect(
            screen.queryByRole('button', {
                name: 'Workspace: Payroll. Switch workspace',
            }),
        ).not.toBeInTheDocument(),
    );
});
