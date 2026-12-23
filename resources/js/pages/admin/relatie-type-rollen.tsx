import { Head, Link, router } from '@inertiajs/react';
import { PageBanner } from '@/components/page-banner';
import { Button } from '@/components/ui/button';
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

const NO_ROLE = 'none';

type RelatieTypeData = {
    id: number;
    naam: string;
    role_id: number | null;
};

type RoleData = {
    id: number;
    name: string;
};

export default function RelatieTypeRollen({
    relatieTypes,
    roles,
    neverManaged,
}: {
    relatieTypes: RelatieTypeData[];
    roles: RoleData[];
    neverManaged: string[];
}) {
    const { t } = useTranslation();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('Relatie type roles'),
            href: '/admin/relatie-type-rollen',
        },
    ];

    // One type per request, so editing this row cannot overwrite a row
    // somebody else changed while this page was open.
    function updateRole(type: RelatieTypeData, value: string) {
        router.put(
            `/admin/relatie-type-rollen/${type.id}`,
            { role_id: value === NO_ROLE ? null : Number(value) },
            { preserveScroll: true },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Relatie type roles')} />

            <div className="space-y-6 p-4">
                <PageBanner
                    eyebrow={t('Access')}
                    title={t('Derived roles')}
                    description={t(
                        'Map a relatie type to an internal role. Anyone holding that type actively gets the role automatically.',
                    )}
                >
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/admin/roles">
                            {t('Roles & permissions')}
                        </Link>
                    </Button>
                </PageBanner>

                <p className="text-xs text-muted-foreground">
                    {t(
                        'One role per relatie type. Several types may point to the same role.',
                    )}{' '}
                    {t('These roles stay manual and cannot be mapped:')}{' '}
                    <span className="font-mono">{neverManaged.join(', ')}</span>
                </p>

                <TableFrame>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Relatie type')}</TableHead>
                                <TableHead>{t('Role')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {relatieTypes.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={2}
                                        className="py-4 text-muted-foreground"
                                    >
                                        {t('No relatie types found.')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {relatieTypes.map((type) => (
                                <TableRow key={type.id}>
                                    <TableCell className="py-2">
                                        {type.naam}
                                    </TableCell>
                                    <TableCell className="py-2">
                                        <Select
                                            value={
                                                type.role_id === null
                                                    ? NO_ROLE
                                                    : String(type.role_id)
                                            }
                                            onValueChange={(value) =>
                                                updateRole(type, value)
                                            }
                                        >
                                            <SelectTrigger className="w-[240px]">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NO_ROLE}>
                                                    {t('No role')}
                                                </SelectItem>
                                                {roles.map((role) => (
                                                    <SelectItem
                                                        key={role.id}
                                                        value={String(role.id)}
                                                    >
                                                        {role.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TableFrame>
            </div>
        </AppLayout>
    );
}
