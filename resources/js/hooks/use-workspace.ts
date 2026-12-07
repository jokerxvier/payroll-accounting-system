import { router, usePage } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';
import { toUrl } from '@/lib/utils';
import {
    getWorkspaceNavigation,
    readWorkspacePreference,
    resolveWorkspace,
    subscribeWorkspacePreference,
    writeWorkspacePreference,
} from '@/lib/workspaces';
import type { WorkspaceId } from '@/lib/workspaces';

/** Route-aware selection that stays isolated when the user or school changes. */
export function useWorkspace() {
    const { url, props } = usePage();
    const userId = props.auth.user.id;
    const schoolId = props.currentTenant?.id ?? null;
    const navigation = getWorkspaceNavigation(
        props.auth.user.roles,
        props.sidebarHiddenSections,
        props.workspacePermissions,
    );
    const preferred = useSyncExternalStore(
        subscribeWorkspacePreference,
        () => readWorkspacePreference(userId, schoolId),
        () => null,
    );
    const workspace = resolveWorkspace(
        url,
        preferred,
        navigation.map((item) => item.id),
    );
    const currentWorkspace =
        navigation.find((item) => item.id === workspace) ?? null;

    useEffect(() => {
        if (workspace) {
            writeWorkspacePreference(userId, schoolId, workspace);
        }
    }, [userId, schoolId, workspace]);

    function selectWorkspace(id: WorkspaceId): void {
        const selected = navigation.find((item) => item.id === id);

        if (!selected) {
            return;
        }

        writeWorkspacePreference(userId, schoolId, id);
        router.visit(toUrl(selected.href));
    }

    return { workspace, currentWorkspace, navigation, selectWorkspace };
}
