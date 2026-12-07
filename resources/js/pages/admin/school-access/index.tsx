import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Loader2, ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update as updateSchoolAccess } from '@/routes/admin/school-access';

type AssignedRole = 'super-admin' | 'payroll-approver';

interface SchoolUser {
    id: number;
    name: string;
    email: string;
    roles: string[];
    school_admin: boolean;
    payroll_approver: boolean;
    eligible: boolean;
}

interface Props {
    school: { id: number; name: string };
    users: SchoolUser[];
    can: {
        assign_school_admins: boolean;
        assign_payroll_approvers: boolean;
    };
}

const ROLE_LABELS: Record<AssignedRole, string> = {
    'super-admin': 'school admin',
    'payroll-approver': 'payroll approver',
};

const PAGE_SIZE = 25;

export default function SchoolAccessIndex(props: Props) {
    return <SchoolAccessContent key={props.school.id} {...props} />;
}

function SchoolAccessContent({ school, users, can }: Props) {
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [pending, setPending] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const query = search.trim().toLowerCase();
    const filtered = users.filter((user) =>
        `${user.name} ${user.email}`.toLowerCase().includes(query),
    );
    const lastPage = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const currentPage = Math.min(page, lastPage);
    const pageUsers = filtered.slice(
        (currentPage - 1) * PAGE_SIZE,
        currentPage * PAGE_SIZE,
    );

    function changeRole(
        user: SchoolUser,
        role: AssignedRole,
        enabled: boolean,
    ) {
        if (pending !== null || (enabled && !user.eligible)) {
            return;
        }

        setError(null);
        setPending(`${user.id}-${role}`);
        router.patch(
            updateSchoolAccess({ user: user.id }).url,
            { school_id: school.id, role, enabled },
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        enabled
                            ? `${user.name} assigned as ${ROLE_LABELS[role]}.`
                            : `${ROLE_LABELS[role] === 'school admin' ? 'School admin' : 'Payroll approver'} access revoked for ${user.name}.`,
                    ),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            'Could not update access. Refresh and try again.',
                    ),
                onNetworkError: () => {
                    setError(
                        'Could not connect. Check your connection and try again.',
                    );

                    return false;
                },
                onHttpException: () => {
                    setError(
                        'Access could not be updated. Refresh to check your permissions and try again.',
                    );

                    return false;
                },
                onFinish: () => setPending(null),
            },
        );
    }

    function roleCell(
        user: SchoolUser,
        role: AssignedRole,
        assigned: boolean,
        editable: boolean,
    ) {
        const saving = pending === `${user.id}-${role}`;

        return (
            <div className="flex items-center gap-3">
                <Badge variant={assigned ? 'secondary' : 'outline'}>
                    {assigned ? 'Assigned' : 'Not assigned'}
                </Badge>
                {editable && (
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={
                            pending !== null || (!assigned && !user.eligible)
                        }
                        aria-label={`${assigned ? 'Revoke' : 'Assign'} ${ROLE_LABELS[role]} ${assigned ? 'from' : 'to'} ${user.name}`}
                        onClick={() => changeRole(user, role, !assigned)}
                    >
                        {saving && <Loader2 className="animate-spin" />}
                        {saving ? 'Saving…' : assigned ? 'Revoke' : 'Assign'}
                    </Button>
                )}
            </div>
        );
    }

    const columns: ColumnDef<SchoolUser>[] = [
        {
            accessorKey: 'name',
            header: 'School user',
            cell: ({ row }) => (
                <div className="flex flex-col gap-1">
                    <span className="font-medium">{row.original.name}</span>
                    <span className="text-xs text-muted-foreground">
                        {row.original.email}
                    </span>
                    {!row.original.eligible && (
                        <div className="flex flex-col items-start gap-1">
                            <Badge variant="outline">No longer eligible</Badge>
                            <span className="text-xs text-muted-foreground">
                                Existing access can be revoked. New assignments
                                require an eligible staff account.
                            </span>
                        </div>
                    )}
                </div>
            ),
        },
        {
            id: 'school_admin',
            header: 'School admin',
            cell: ({ row }) =>
                roleCell(
                    row.original,
                    'super-admin',
                    row.original.school_admin,
                    can.assign_school_admins,
                ),
        },
        {
            id: 'payroll_approver',
            header: 'Payroll approver',
            cell: ({ row }) =>
                roleCell(
                    row.original,
                    'payroll-approver',
                    row.original.payroll_approver,
                    can.assign_payroll_approvers,
                ),
        },
    ];

    return (
        <>
            <Head title="School access" />
            <PageContainer>
                <PageHeader
                    icon={ShieldCheck}
                    title="School access"
                    description={`Manage access for ${school.name}. Assignments apply to this school only.`}
                />

                {error && (
                    <Alert variant="destructive">
                        <AlertTitle>Access was not updated</AlertTitle>
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>{school.name}</CardTitle>
                        <CardDescription>
                            {can.assign_school_admins
                                ? 'Assign school admins and payroll approvers below.'
                                : 'Assign payroll approvers below. A platform admin manages school admin access.'}{' '}
                            Changes are saved immediately and remain in place
                            when users sign in again.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex min-w-0 flex-col gap-6">
                        <div className="grid gap-4 text-sm sm:grid-cols-2">
                            <div className="flex flex-col gap-1">
                                <p className="font-medium">School admin</p>
                                <p className="text-muted-foreground">
                                    Manages the school’s settings and approvers,
                                    and can approve, post and void payroll.
                                </p>
                            </div>
                            <div className="flex flex-col gap-1">
                                <p className="font-medium">Payroll approver</p>
                                <p className="text-muted-foreground">
                                    Adds access to review and approve payroll.
                                    Existing roles stay in place. Nobody can
                                    approve payroll they prepared or submitted.
                                </p>
                            </div>
                        </div>

                        {users.length > 0 && (
                            <div className="flex max-w-sm flex-col gap-2">
                                <Label htmlFor="school-user-search">
                                    Find a school user
                                </Label>
                                <Input
                                    id="school-user-search"
                                    type="search"
                                    placeholder="Search by name or email"
                                    value={search}
                                    onChange={(event) => {
                                        setSearch(event.target.value);
                                        setPage(1);
                                    }}
                                />
                            </div>
                        )}

                        <DataTable
                            columns={columns}
                            data={pageUsers}
                            rowKey={(user) => user.id}
                            paginator={{
                                data: pageUsers,
                                current_page: currentPage,
                                last_page: lastPage,
                                per_page: PAGE_SIZE,
                                total: filtered.length,
                                from:
                                    filtered.length > 0
                                        ? (currentPage - 1) * PAGE_SIZE + 1
                                        : null,
                                to:
                                    filtered.length > 0
                                        ? Math.min(
                                              currentPage * PAGE_SIZE,
                                              filtered.length,
                                          )
                                        : null,
                                links: [],
                            }}
                            onPageChange={setPage}
                            empty={{
                                icon: Users,
                                title: query
                                    ? 'No matching school users'
                                    : 'No school users yet',
                                description: query
                                    ? 'Try a different name or email.'
                                    : 'Ask a staff member to sign in to payroll for this school once. Their account will then appear here for assignment.',
                            }}
                        />
                        {users.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                Missing someone? They must sign in to payroll
                                for this school once before you can assign them.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </PageContainer>
        </>
    );
}

SchoolAccessIndex.layoutProps = {
    breadcrumbs: [{ title: 'School access', href: '/admin/school-access' }],
};
