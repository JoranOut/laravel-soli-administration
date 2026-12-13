import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type RoleData = {
    id: number;
    name: string;
    permissions: string[];
};

export default function Roles({
    roles,
    permissions,
}: {
    roles: RoleData[];
    permissions: string[];
}) {
    const { t } = useTranslation();
    const [selectedRoleId, setSelectedRoleId] = useState(roles[0]?.id);
    const selectedRole =
        roles.find((role) => role.id === selectedRoleId) ?? roles[0];

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('Roles & permissions'),
            href: '/admin/roles',
        },
    ];

    const groupedPermissions = permissions.reduce<Record<string, string[]>>(
        (groups, permission) => {
            const [resource] = permission.split('.');
            if (!groups[resource]) {
                groups[resource] = [];
            }
            groups[resource].push(permission);
            return groups;
        },
        {},
    );

    function togglePermission(role: RoleData, permission: string) {
        const hasPermission = role.permissions.includes(permission);
        const updatedPermissions = hasPermission
            ? role.permissions.filter((p) => p !== permission)
            : [...role.permissions, permission];

        router.put(
            `/admin/roles/${role.id}`,
            { permissions: updatedPermissions },
            { preserveScroll: true },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Roles & permissions')} />

            <div className="@container space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={t('Permission matrix')}
                        description={t('Toggle permissions per role')}
                    />

                    <Button variant="outline" size="sm" asChild>
                        <Link href="/admin/relatie-type-rollen">
                            {t('Relatie type roles')}
                        </Link>
                    </Button>
                </div>

                {selectedRole && (
                    <div className="space-y-4 @2xl:hidden">
                        <Select
                            value={String(selectedRole.id)}
                            onValueChange={(value) =>
                                setSelectedRoleId(Number(value))
                            }
                        >
                            <SelectTrigger
                                aria-label={t('Role')}
                                className="h-11 w-full capitalize data-[size=default]:h-11"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((role) => (
                                    <SelectItem
                                        key={role.id}
                                        value={String(role.id)}
                                        className="min-h-11 capitalize"
                                    >
                                        {role.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {Object.entries(groupedPermissions).map(
                            ([resource, perms]) => (
                                <section key={resource}>
                                    <h3 className="pt-2 pb-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                        {resource}
                                    </h3>
                                    <ul className="divide-y border-y">
                                        {perms.map((permission) => (
                                            <li key={permission}>
                                                <label className="flex min-h-11 cursor-pointer items-center justify-between gap-4 py-2">
                                                    <span className="font-mono text-xs break-all">
                                                        {permission}
                                                    </span>
                                                    <Checkbox
                                                        className="size-5"
                                                        checked={selectedRole.permissions.includes(
                                                            permission,
                                                        )}
                                                        onCheckedChange={() =>
                                                            togglePermission(
                                                                selectedRole,
                                                                permission,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            ),
                        )}
                    </div>
                )}

                <div className="hidden overflow-x-auto @2xl:block">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="py-3 pr-4 text-left font-medium">
                                    {t('Permission')}
                                </th>
                                {roles.map((role) => (
                                    <th
                                        key={role.id}
                                        className="px-4 py-3 text-center font-medium capitalize"
                                    >
                                        {role.name}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(groupedPermissions).map(
                                ([resource, perms]) => (
                                    <>
                                        <tr key={`group-${resource}`}>
                                            <td
                                                colSpan={roles.length + 1}
                                                className="pt-4 pb-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                            >
                                                {resource}
                                            </td>
                                        </tr>
                                        {perms.map((permission) => (
                                            <tr
                                                key={permission}
                                                className="border-b"
                                            >
                                                <td className="py-2 pr-4 font-mono text-xs">
                                                    {permission}
                                                </td>
                                                {roles.map((role) => (
                                                    <td
                                                        key={`${role.id}-${permission}`}
                                                        className="px-4 py-2 text-center"
                                                    >
                                                        <Checkbox
                                                            checked={role.permissions.includes(
                                                                permission,
                                                            )}
                                                            onCheckedChange={() =>
                                                                togglePermission(
                                                                    role,
                                                                    permission,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </>
                                ),
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
