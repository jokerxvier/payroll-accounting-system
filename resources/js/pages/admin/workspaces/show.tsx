import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Search } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { getWorkspaceHub } from '@/lib/workspaces';
import type { HubSection, HubWorkspace, WorkspaceHub } from '@/lib/workspaces';

interface WorkspaceHubPageProps {
    workspace: HubWorkspace;
    section: HubSection;
}

function HubContents({ hub }: { hub: WorkspaceHub }) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('all');
    const searchInput = useRef<HTMLInputElement>(null);
    const id = useId();
    const terms = search
        .trim()
        .toLocaleLowerCase()
        .split(/\s+/)
        .filter(Boolean);
    const groups = hub.groups
        .filter((group) => category === 'all' || group.title === category)
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                const text =
                    `${group.title} ${item.title} ${item.description}`.toLocaleLowerCase();

                return terms.every((term) => text.includes(term));
            }),
        }))
        .filter((group) => group.items.length > 0);
    const resultCount = groups.reduce(
        (count, group) => count + group.items.length,
        0,
    );
    const filtered = search !== '' || category !== 'all';

    function resetFilters() {
        setSearch('');
        setCategory('all');
        searchInput.current?.focus();
    }

    return (
        <>
            <Head title={hub.title} />
            <PageHeader title={hub.title} description={hub.description} />
            {hub.groups.length > 0 ? (
                <>
                    <form
                        role="search"
                        aria-label={`Find ${hub.title.toLowerCase()}`}
                        className="flex flex-col gap-4 sm:flex-row sm:items-end"
                        onSubmit={(event) => event.preventDefault()}
                    >
                        <div className="flex min-w-0 flex-1 flex-col gap-2">
                            <Label htmlFor={`${id}-search`}>
                                Search {hub.section}
                            </Label>
                            <Input
                                ref={searchInput}
                                id={`${id}-search`}
                                type="search"
                                value={search}
                                placeholder="Search by name or description"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>
                        {hub.groups.length > 1 && (
                            <div className="flex min-w-0 flex-col gap-2 sm:w-56">
                                <Label htmlFor={`${id}-category`}>
                                    Category
                                </Label>
                                <Select
                                    value={category}
                                    onValueChange={setCategory}
                                >
                                    <SelectTrigger
                                        id={`${id}-category`}
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectGroup>
                                            <SelectItem value="all">
                                                All categories
                                            </SelectItem>
                                            {hub.groups.map((group) => (
                                                <SelectItem
                                                    key={group.title}
                                                    value={group.title}
                                                >
                                                    {group.title}
                                                </SelectItem>
                                            ))}
                                        </SelectGroup>
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {filtered && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={resetFilters}
                            >
                                Clear filters
                            </Button>
                        )}
                    </form>
                    <p
                        role="status"
                        aria-live="polite"
                        className="text-sm text-muted-foreground"
                    >
                        {resultCount}{' '}
                        {filtered
                            ? resultCount === 1
                                ? 'match'
                                : 'matches'
                            : resultCount === 1
                              ? 'option available'
                              : 'options available'}
                    </p>
                    {groups.length > 0 ? (
                        <div className="grid min-w-0 items-start gap-8 xl:grid-cols-2">
                            {groups.map((group, groupIndex) => (
                                <section
                                    key={group.title}
                                    aria-labelledby={`${id}-group-${groupIndex}`}
                                    className="flex min-w-0 flex-col gap-3"
                                >
                                    <h2
                                        id={`${id}-group-${groupIndex}`}
                                        className="text-lg font-semibold"
                                    >
                                        {group.title}
                                    </h2>
                                    <ul className="divide-y overflow-hidden rounded-lg border bg-card">
                                        {group.items.map((item, itemIndex) => {
                                            const Icon = item.icon;
                                            const itemId = `${id}-item-${groupIndex}-${itemIndex}`;

                                            return (
                                                <li key={item.title}>
                                                    <Link
                                                        href={item.href}
                                                        aria-labelledby={itemId}
                                                        aria-describedby={`${itemId}-description`}
                                                        className="flex min-w-0 items-start gap-3 p-4 hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset sm:p-5"
                                                    >
                                                        {Icon && (
                                                            <Icon
                                                                aria-hidden="true"
                                                                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                                            />
                                                        )}
                                                        <div className="flex min-w-0 flex-1 flex-col gap-1">
                                                            <span
                                                                id={itemId}
                                                                className="text-sm font-medium wrap-anywhere"
                                                            >
                                                                {item.title}
                                                            </span>
                                                            <p
                                                                id={`${itemId}-description`}
                                                                className="max-w-prose text-sm leading-relaxed wrap-anywhere text-muted-foreground"
                                                            >
                                                                {
                                                                    item.description
                                                                }
                                                            </p>
                                                        </div>
                                                        <ArrowRight
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                        />
                                                    </Link>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </section>
                            ))}
                        </div>
                    ) : (
                        <EmptyState
                            icon={Search}
                            title="No matches found"
                            description="Try another name or description, or reset the filters to see all available options."
                            action={
                                <Button
                                    variant="outline"
                                    onClick={resetFilters}
                                >
                                    Reset filters
                                </Button>
                            }
                        />
                    )}
                </>
            ) : (
                <EmptyState
                    title="No options available"
                    description="There are no links available here for your current access and organisation settings. Contact your administrator if you need access."
                />
            )}
        </>
    );
}

export default function WorkspaceHubPage({
    workspace,
    section,
}: WorkspaceHubPageProps) {
    const { auth, sidebarHiddenSections, workspacePermissions } =
        usePage().props;
    const hub = getWorkspaceHub(
        workspace,
        section,
        auth.user.roles,
        sidebarHiddenSections ?? [],
        workspacePermissions,
    );

    return (
        <PageContainer>
            {hub ? (
                <HubContents key={`${workspace}:${section}`} hub={hub} />
            ) : (
                <>
                    <Head title="Workspace unavailable" />
                    <PageHeader title="Workspace unavailable" />
                    <EmptyState
                        title="This page is unavailable"
                        description="Choose Reports, Settings, or Books from your workspace menu."
                    />
                </>
            )}
        </PageContainer>
    );
}

WorkspaceHubPage.layout = ({ workspace, section }: WorkspaceHubPageProps) => ({
    breadcrumbs: [
        {
            title:
                getWorkspaceHub(workspace, section, [])?.title ?? 'Workspace',
            href: '#',
        },
    ],
});
