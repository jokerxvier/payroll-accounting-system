import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import SchoolAccessIndex from '@/pages/admin/school-access';

const { patch, success } = vi.hoisted(() => ({
    patch: vi.fn(),
    success: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { patch },
}));
vi.mock('sonner', () => ({ toast: { success } }));

const school = { id: 3, name: 'Demo School' };
const schoolUser = {
    id: 45,
    name: 'Jane Doe',
    email: 'jane@example.test',
    roles: ['employee'],
    school_admin: false,
    payroll_approver: false,
    eligible: true,
};
const can = {
    assign_school_admins: true,
    assign_payroll_approvers: true,
};

beforeEach(() => vi.clearAllMocks());

it('lets platform admins assign a school admin in the displayed school', () => {
    render(
        <SchoolAccessIndex school={school} users={[schoolUser]} can={can} />,
    );
    expect(
        screen.getByText(/Manage access for Demo School/),
    ).toBeInTheDocument();
    fireEvent.click(
        screen.getByRole('button', { name: 'Assign school admin to Jane Doe' }),
    );
    expect(patch).toHaveBeenCalledWith(
        '/admin/school-access/45',
        { school_id: 3, role: 'super-admin', enabled: true },
        expect.objectContaining({ preserveScroll: true }),
    );
    expect(
        screen.getByRole('button', { name: 'Assign school admin to Jane Doe' }),
    ).toBeDisabled();
    expect(
        screen.getByRole('button', {
            name: 'Assign payroll approver to Jane Doe',
        }),
    ).toBeDisabled();
    expect(success).not.toHaveBeenCalled();
    act(() => {
        patch.mock.calls[0][2].onSuccess();
        patch.mock.calls[0][2].onFinish();
    });
    expect(success).toHaveBeenCalledWith('Jane Doe assigned as school admin.');
});

it('lets school admins assign approvers without offering admin assignment', () => {
    render(
        <SchoolAccessIndex
            school={school}
            users={[schoolUser]}
            can={{ ...can, assign_school_admins: false }}
        />,
    );
    expect(
        screen.queryByRole('button', { name: /school admin/ }),
    ).not.toBeInTheDocument();
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Assign payroll approver to Jane Doe',
        }),
    );
    expect(patch).toHaveBeenCalledWith(
        '/admin/school-access/45',
        { school_id: 3, role: 'payroll-approver', enabled: true },
        expect.anything(),
    );
});

it('revokes an existing role and leaves the displayed assignment unchanged after failure', () => {
    render(
        <SchoolAccessIndex
            school={school}
            users={[{ ...schoolUser, payroll_approver: true }]}
            can={can}
        />,
    );
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Revoke payroll approver from Jane Doe',
        }),
    );
    expect(patch).toHaveBeenCalledWith(
        '/admin/school-access/45',
        { school_id: 3, role: 'payroll-approver', enabled: false },
        expect.anything(),
    );
    act(() => {
        patch.mock.calls[0][2].onError({
            school_id: 'The active school changed. Reload before continuing.',
        });
        patch.mock.calls[0][2].onFinish();
    });
    expect(screen.getByRole('alert')).toHaveTextContent(
        'The active school changed. Reload before continuing.',
    );
    expect(
        screen.getByRole('button', {
            name: 'Revoke payroll approver from Jane Doe',
        }),
    ).toBeEnabled();
    expect(success).not.toHaveBeenCalled();
});

it('searches known school users and explains first sign-in when the list is empty', () => {
    const { rerender } = render(
        <SchoolAccessIndex school={school} users={[schoolUser]} can={can} />,
    );
    fireEvent.change(screen.getByLabelText('Find a school user'), {
        target: { value: 'unmatched' },
    });
    expect(screen.getByText('No matching school users')).toBeInTheDocument();
    expect(screen.queryByText('Jane Doe')).not.toBeInTheDocument();
    rerender(
        <SchoolAccessIndex
            school={{ id: 4, name: 'Another School' }}
            users={[]}
            can={can}
        />,
    );
    expect(screen.getByText('No school users yet')).toBeInTheDocument();
    expect(
        screen.getByText(/Ask a staff member to sign in to payroll/),
    ).toBeInTheDocument();
});

it('allows revocation but blocks new assignments for an ineligible school user', () => {
    render(
        <SchoolAccessIndex
            school={school}
            users={[{ ...schoolUser, eligible: false, school_admin: true }]}
            can={can}
        />,
    );
    expect(screen.getByText('No longer eligible')).toBeInTheDocument();
    expect(
        screen.getByRole('button', {
            name: 'Assign payroll approver to Jane Doe',
        }),
    ).toBeDisabled();
    const revoke = screen.getByRole('button', {
        name: 'Revoke school admin from Jane Doe',
    });
    expect(revoke).toBeEnabled();
    fireEvent.click(revoke);
    expect(patch).toHaveBeenCalledWith(
        '/admin/school-access/45',
        { school_id: 3, role: 'super-admin', enabled: false },
        expect.anything(),
    );
});

it('uses the new school context after switching schools', () => {
    const { rerender } = render(
        <SchoolAccessIndex school={school} users={[schoolUser]} can={can} />,
    );
    rerender(
        <SchoolAccessIndex
            school={{ id: 4, name: 'Another School' }}
            users={[{ ...schoolUser, id: 52 }]}
            can={can}
        />,
    );
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Assign payroll approver to Jane Doe',
        }),
    );
    expect(patch).toHaveBeenCalledWith(
        '/admin/school-access/52',
        { school_id: 4, role: 'payroll-approver', enabled: true },
        expect.anything(),
    );
});
