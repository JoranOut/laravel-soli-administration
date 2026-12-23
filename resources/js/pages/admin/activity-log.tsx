import { Head } from '@inertiajs/react';
import { Pagination } from '@/components/admin/pagination';
import { PageBanner } from '@/components/page-banner';
import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedResponse } from '@/types/admin';

type ActivityEntry = {
    id: number;
    description: string;
    event: string | null;
    subject_type: string | null;
    causer: { name: string } | null;
    created_at: string;
    attribute_changes: {
        attributes?: Record<string, unknown>;
        old?: Record<string, unknown>;
    } | null;
    properties: Record<string, unknown> | null;
};

export default function ActivityLog({
    activities,
}: {
    activities: PaginatedResponse<ActivityEntry>;
}) {
    const { t } = useTranslation();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Activity log'), href: '/admin/activity-log' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Activity log')} />
            <div className="space-y-6 p-4">
                <PageBanner
                    eyebrow={t('System')}
                    title={t('Activity log')}
                    description={t(
                        'All changes are logged for audit purposes.',
                    )}
                />

                {activities.data.length > 0 ? (
                    <div className="space-y-3">
                        {activities.data.map((activity) => (
                            <Card key={activity.id}>
                                <CardContent className="flex items-center justify-between py-3">
                                    <div>
                                        <p className="text-sm font-medium">
                                            {activity.description}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {activity.causer?.name ??
                                                t('System')}{' '}
                                            &middot;{' '}
                                            {new Date(
                                                activity.created_at,
                                            ).toLocaleString()}
                                        </p>
                                    </div>
                                    {activity.event && (
                                        <span className="text-xs text-muted-foreground uppercase">
                                            {t(activity.event)}
                                        </span>
                                    )}
                                </CardContent>
                            </Card>
                        ))}

                        <Pagination pagination={activities} />
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('No activity recorded.')}
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
