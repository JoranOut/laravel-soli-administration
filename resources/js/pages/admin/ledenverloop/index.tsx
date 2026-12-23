import { Head, router } from '@inertiajs/react';
import { DataTable } from '@/components/admin/data-table';
import type { Column } from '@/components/admin/data-table';
import { Pagination } from '@/components/admin/pagination';
import { RelatieLink } from '@/components/admin/relatie-link';
import { PageBanner } from '@/components/page-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { PaginatedResponse } from '@/types/admin';

type LedenverloopRelatie = {
    id: number;
    volledige_naam: string;
    onderdelen: Array<{ id: number; naam: string }>;
    lid_datum: string;
    reden_vertrek?: string | null;
};

type Props = {
    joined: PaginatedResponse<LedenverloopRelatie>;
    left: PaginatedResponse<LedenverloopRelatie>;
    tab: string;
};

export default function LedenverloopIndex({ joined, left, tab }: Props) {
    const { t } = useTranslation();

    const handleTabChange = (newTab: string) => {
        router.get(
            '/admin/ledenverloop',
            { tab: newTab },
            { preserveState: true, preserveScroll: true },
        );
    };

    const isJoined = tab === 'joined';
    const data = isJoined ? joined : left;

    const columns: Column<LedenverloopRelatie>[] = [
        {
            key: 'achternaam',
            label: t('Name'),
            render: (relatie) => (
                <RelatieLink relatieId={relatie.id} className="font-medium">
                    {relatie.volledige_naam}
                </RelatieLink>
            ),
        },
        {
            key: 'onderdelen',
            label: t('Sections'),
            render: (relatie) => (
                <div className="flex flex-wrap gap-1">
                    {relatie.onderdelen.map((onderdeel) => (
                        <Badge
                            key={onderdeel.id}
                            variant="outline"
                            className="border-soli-line font-normal text-muted-foreground"
                        >
                            {onderdeel.naam}
                        </Badge>
                    ))}
                </div>
            ),
        },
        {
            key: 'lid_datum',
            label: t('Date'),
        },
        ...(!isJoined
            ? [
                  {
                      key: 'reden_vertrek',
                      label: t('Reason for departure'),
                      render: (relatie: LedenverloopRelatie) =>
                          relatie.reden_vertrek ? (
                              <span className="text-sm">
                                  {relatie.reden_vertrek}
                              </span>
                          ) : (
                              <span className="text-sm text-muted-foreground">
                                  -
                              </span>
                          ),
                  } satisfies Column<LedenverloopRelatie>,
              ]
            : []),
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Member changes'), href: '/admin/ledenverloop' },
            ]}
        >
            <Head title={t('Member changes')} />
            <div className="space-y-4 p-4">
                <PageBanner
                    eyebrow={t('Management')}
                    title={t('Member changes')}
                />

                <div className="flex gap-2">
                    <Button
                        variant={isJoined ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => handleTabChange('joined')}
                    >
                        {t('Joined')} ({joined.total})
                    </Button>
                    <Button
                        variant={!isJoined ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => handleTabChange('left')}
                    >
                        {t('Left')} ({left.total})
                    </Button>
                </div>

                <DataTable
                    columns={columns}
                    data={data.data}
                    emptyMessage={
                        isJoined
                            ? t('No members joined.')
                            : t('No members left.')
                    }
                />

                <Pagination pagination={data} />
            </div>
        </AppLayout>
    );
}
