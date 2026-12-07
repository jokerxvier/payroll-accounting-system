import { render, screen } from '@testing-library/react';
import { StrictMode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { writeWorkspacePreference } from '@/lib/workspaces';
import WorkspaceEntry from '@/pages/workspaces/index';
import { dashboard } from '@/routes';
import { accountingDashboard } from '@/routes/admin/reports';

const { visit, page } = vi.hoisted(() => ({
    visit: vi.fn(),
    page: {
        props: {
            auth: { user: { id: 17, roles: ['payroll-officer'] } },
            currentTenant: { id: 3, name: 'Test School' },
            sidebarHiddenSections: [] as string[],
        },
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => page,
    router: { visit },
    Link: ({ href, children }: React.ComponentProps<'a'>) => (
        <a href={href}>{children}</a>
    ),
}));

beforeEach(() => {
    localStorage.clear();
    visit.mockClear();
    page.props.auth.user = { id: 17, roles: ['payroll-officer'] };
    page.props.currentTenant.id = 3;
    page.props.sidebarHiddenSections = [];
});

describe('workspace entry', () => {
    it('reopens the saved workspace only once in strict mode', () => {
        writeWorkspacePreference(17, 3, 'accounting');
        render(
            <StrictMode>
                <WorkspaceEntry />
            </StrictMode>,
        );

        expect(visit).toHaveBeenCalledExactlyOnceWith(
            accountingDashboard().url,
            { replace: true },
        );
        expect(screen.getByRole('link', { name: 'Continue' })).toHaveAttribute(
            'href',
            accountingDashboard().url,
        );
    });

    it('falls back when the saved workspace is no longer permitted', () => {
        writeWorkspacePreference(17, 3, 'accounting');
        page.props.auth.user.roles = ['hr'];
        render(<WorkspaceEntry />);

        expect(visit).toHaveBeenCalledWith(dashboard().url, { replace: true });
    });

    it('does not carry a workspace choice to another school or user', () => {
        writeWorkspacePreference(17, 4, 'accounting');
        writeWorkspacePreference(18, 3, 'accounting');
        render(<WorkspaceEntry />);

        expect(visit).toHaveBeenCalledWith(dashboard().url, { replace: true });
    });

    it('opens accounting for users with only accounting access', () => {
        page.props.auth.user.roles = ['accountant'];
        render(<WorkspaceEntry />);

        expect(visit).toHaveBeenCalledWith(accountingDashboard().url, {
            replace: true,
        });
    });

    it('keeps the ordinary employee dashboard available', () => {
        page.props.auth.user.roles = ['employee'];
        render(<WorkspaceEntry />);

        expect(visit).toHaveBeenCalledWith(dashboard().url, { replace: true });
    });

    it('ignores a saved workspace that has been hidden', () => {
        writeWorkspacePreference(17, 3, 'accounting');
        page.props.sidebarHiddenSections = ['accounting'];
        render(<WorkspaceEntry />);

        expect(visit).toHaveBeenCalledWith(dashboard().url, { replace: true });
    });
});
