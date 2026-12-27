import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { PageBanner } from '@/components/page-banner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableFrame,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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
                <PageBanner
                    eyebrow={t('Access')}
                    title={t('Permission matrix')}
                    description={t('Toggle permissions per role')}
                >
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/admin/relatie-type-rollen">
                            {t('Relatie type roles')}
                        </Link>
                    </Button>
                </PageBanner>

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
                                    <h3 className="pt-2 pb-1 text-xs font-semibold tracking-wider text-soli-maroon uppercase dark:text-soli-silver">
                                        {resource}
                                    </h3>
                                    <ul className="divide-y divide-soli-line border-y border-soli-sand">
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

                <TableFrame className="hidden @2xl:block">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Permission')}</TableHead>
                                {roles.map((role) => (
                                    <TableHead
                                        key={role.id}
                                        className="text-center capitalize"
                                    >
                                        {role.name}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {Object.entries(groupedPermissions).map(
                                ([resource, perms]) => (
                                    <>
                                        <TableRow
                                            key={`group-${resource}`}
                                            className="border-soli-sand bg-soli-paper! hover:bg-soli-paper"
                                        >
                                            <TableCell
                                                colSpan={roles.length + 1}
                                                className="pt-4 pb-1 text-xs font-semibold tracking-wider text-soli-maroon uppercase dark:text-soli-silver"
                                            >
                                                {resource}
                                            </TableCell>
                                        </TableRow>
                                        {perms.map((permission) => (
                                            <TableRow key={permission}>
                                                <TableCell className="py-2 font-mono text-xs">
                                                    {permission}
                                                </TableCell>
                                                {roles.map((role) => (
                                                    <TableCell
                                                        key={`${role.id}-${permission}`}
                                                        className="py-2 text-center"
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
                                                    </TableCell>
                                                ))}
                                            </TableRow>
                                        ))}
                                    </>
                                ),
                            )}
                        </TableBody>
                    </Table>
                </TableFrame>
            </div>
        </AppLayout>
    );
}
