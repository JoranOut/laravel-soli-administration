import { Head, router, usePage, usePoll } from '@inertiajs/react';
import {
    CircleCheck,
    CircleDashed,
    CircleX,
    ExternalLink,
    RefreshCw,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { PageBanner } from '@/components/page-banner';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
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
import type { Translate } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type {
    AppUpdate,
    AppUpdateStatus,
    AppUpdateStep,
    ReleaseInfo,
} from '@/types/admin';

type Props = {
    current: ReleaseInfo | null;
    latest: ReleaseInfo | null;
    updateAvailable: boolean;
    channel: string;
    latestError: string | null;
    cannotUpdateReason: string | null;
    phpVersion: string;
    update: AppUpdate | null;
    history: Pick<
        AppUpdate,
        | 'id'
        | 'status'
        | 'from_release'
        | 'to_release'
        | 'started_at'
        | 'finished_at'
        | 'error_message'
    >[];
};

const STEP_LABELS: Record<string, string> = {
    preflight: 'Preflight checks',
    download: 'Download release',
    verify: 'Verify checksum',
    extract: 'Unpack',
    php: 'Check PHP version',
    backup: 'Database backup',
    migrate: 'Run migrations',
    cache: 'Warm caches',
    activate: 'Switch to new release',
    health: 'Health check',
    cleanup: 'Clean up',
};

function isActive(status: AppUpdateStatus) {
    return status === 'pending' || status === 'running';
}

function StatusBadge({ status }: { status: AppUpdateStatus }) {
    const { t } = useTranslation();
    const classes: Record<AppUpdateStatus, string> = {
        pending: 'bg-muted text-muted-foreground',
        running:
            'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
        completed:
            'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
        rolled_back:
            'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
        failed: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
    };
    const labels: Record<AppUpdateStatus, string> = {
        pending: 'Waiting to start',
        running: 'Updating',
        completed: 'Completed',
        rolled_back: 'Rolled back',
        failed: 'Failed',
    };

    return (
        <span
            className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${classes[status]}`}
        >
            {t(labels[status])}
        </span>
    );
}

function seconds(from: string | null, to: string | null): number | null {
    if (!from) return null;
    const end = to ? new Date(to).getTime() : Date.now();
    return Math.max(0, Math.round((end - new Date(from).getTime()) / 1000));
}

function StepRow({ step, t }: { step: AppUpdateStep; t: Translate }) {
    const duration = seconds(step.started_at, step.finished_at);
    const icon = {
        pending: <CircleDashed className="size-4 text-muted-foreground" />,
        running: <Spinner className="size-4 text-yellow-600" />,
        completed: <CircleCheck className="size-4 text-green-600" />,
        failed: <CircleX className="size-4 text-red-600" />,
    }[step.status];

    return (
        <li className="flex items-center gap-3 py-1.5">
            {icon}
            <span
                className={
                    step.status === 'pending'
                        ? 'text-muted-foreground'
                        : step.status === 'failed'
                          ? 'font-medium text-red-600 dark:text-red-400'
                          : ''
                }
            >
                {t(STEP_LABELS[step.key] ?? step.key)}
            </span>
            {duration !== null && (
                <span className="ml-auto text-xs text-muted-foreground tabular-nums">
                    {t(':seconds seconds', { seconds: duration })}
                </span>
            )}
        </li>
    );
}

function ReleaseLabel({
    release,
    t,
}: {
    release: ReleaseInfo | null;
    t: Translate;
}) {
    if (!release) {
        return (
            <span className="text-muted-foreground">
                {t('Development build')}
            </span>
        );
    }
    return (
        <span>
            <span className="font-mono font-medium">{release.tag}</span>
            {release.published_at && (
                <span className="text-muted-foreground">
                    {' · '}
                    {new Date(release.published_at).toLocaleString()}
                </span>
            )}
            {release.commit && /^[0-9a-f]{7,}$/.test(release.commit) && (
                <span className="font-mono text-muted-foreground">
                    {' · '}
                    {release.commit.slice(0, 7)}
                </span>
            )}
        </span>
    );
}

function UpdateProgress({ update, t }: { update: AppUpdate; t: Translate }) {
    const logRef = useRef<HTMLPreElement>(null);

    useEffect(() => {
        logRef.current?.scrollTo({ top: logRef.current.scrollHeight });
    }, [update.log]);

    const waitedSeconds = seconds(update.created_at, null) ?? 0;

    return (
        <div className="space-y-4 rounded-xl border p-4">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="font-medium">
                    {update.from_release ?? t('Development build')} →{' '}
                    <span className="font-mono">{update.to_release}</span>
                </h2>
                <StatusBadge status={update.status} />
                {update.requester && (
                    <span className="text-xs text-muted-foreground">
                        {t('started by :name', { name: update.requester.name })}
                    </span>
                )}
            </div>

            {update.status === 'pending' && (
                <p className="text-sm text-muted-foreground">
                    {waitedSeconds < 75
                        ? t(
                              'Waiting for the server to start the update. This can take up to a minute.',
                          )
                        : t(
                              'The update has not started after :seconds seconds. Check that the scheduler cron job runs.',
                              { seconds: waitedSeconds },
                          )}
                </p>
            )}

            {update.status === 'completed' && (
                <Alert>
                    <CircleCheck className="size-4 text-green-600" />
                    <AlertTitle>
                        {t(':release is live.', { release: update.to_release })}
                    </AlertTitle>
                    <AlertDescription>
                        <Button
                            variant="link"
                            className="h-auto p-0"
                            onClick={() => window.location.reload()}
                        >
                            {t('Reload the page to use the new version')}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {(update.status === 'failed' ||
                update.status === 'rolled_back') && (
                <Alert variant="destructive">
                    <CircleX className="size-4" />
                    <AlertTitle>
                        {update.status === 'rolled_back'
                            ? t(
                                  'The update failed; the previous release is live again.',
                              )
                            : t('The update failed.')}
                    </AlertTitle>
                    {update.error_message && (
                        <AlertDescription>
                            {update.error_message}
                        </AlertDescription>
                    )}
                </Alert>
            )}

            <ol className="text-sm">
                {update.steps.map((step) => (
                    <StepRow key={step.key} step={step} t={t} />
                ))}
            </ol>

            {update.log && (
                <pre
                    ref={logRef}
                    className="max-h-80 overflow-auto rounded-md bg-muted p-3 text-xs whitespace-pre-wrap text-muted-foreground"
                >
                    {update.log}
                </pre>
            )}
        </div>
    );
}

export default function Updates({
    current,
    latest,
    updateAvailable,
    channel,
    latestError,
    cannotUpdateReason,
    update,
    history,
}: Props) {
    const { t } = useTranslation();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [processing, setProcessing] = useState(false);
    const active = update !== null && isActive(update.status);

    const { start, stop } = usePoll(
        2000,
        { only: ['update', 'current', 'history'] },
        { autoStart: false },
    );
    useEffect(() => {
        if (active) start();
        else stop();
    }, [active, start, stop]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Updates'), href: '/admin/updates' },
    ];

    const upToDate = !!latest && !updateAvailable;

    function handleUpdate() {
        setProcessing(true);
        router.post(
            '/admin/updates',
            {},
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Updates')} />
            <div className="space-y-6 p-4">
                <PageBanner
                    eyebrow={t('System')}
                    title={t('Updates')}
                    description={t(
                        'Install a new release of this application.',
                    )}
                />

                <div className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-xl border p-4 text-sm">
                    <span className="text-muted-foreground">
                        {t('Installed')}
                    </span>
                    <ReleaseLabel release={current} t={t} />
                    <span className="text-muted-foreground">
                        {t('Channel')}
                    </span>
                    <span>
                        {channel === 'nightly'
                            ? t('Nightly: a build after every merge')
                            : t('Stable: versioned releases')}
                    </span>
                    <span className="text-muted-foreground">{t('Latest')}</span>
                    <span className="flex flex-wrap items-center gap-2">
                        {latestError ? (
                            <span className="text-red-600 dark:text-red-400">
                                {latestError}
                            </span>
                        ) : latest ? (
                            <ReleaseLabel release={latest} t={t} />
                        ) : (
                            <span className="text-muted-foreground">
                                {t('No releases published yet.')}
                            </span>
                        )}
                        {upToDate && latest?.tag !== current?.tag && (
                            <span className="text-xs text-muted-foreground">
                                {t('Not newer than the installed release.')}
                            </span>
                        )}
                        {latest?.url && (
                            <a
                                href={latest.url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 text-xs underline"
                            >
                                {t('Release notes')}
                                <ExternalLink className="size-3" />
                            </a>
                        )}
                    </span>
                </div>

                {cannotUpdateReason && (
                    <Alert>
                        <AlertTitle>
                            {t('This installation cannot update itself.')}
                        </AlertTitle>
                        <AlertDescription>
                            {cannotUpdateReason}
                        </AlertDescription>
                    </Alert>
                )}

                {errors.update && (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.update}</AlertDescription>
                    </Alert>
                )}

                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        onClick={handleUpdate}
                        disabled={
                            processing ||
                            active ||
                            upToDate ||
                            !latest ||
                            !!cannotUpdateReason
                        }
                    >
                        {active || processing ? (
                            <Spinner className="size-4" />
                        ) : null}
                        {active
                            ? t('Updating...')
                            : latest && !upToDate
                              ? t('Update to :release', { release: latest.tag })
                              : t('Up to date')}
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => router.reload({ data: { refresh: 1 } })}
                    >
                        <RefreshCw className="size-4" />
                        {t('Check again')}
                    </Button>
                </div>

                {update && <UpdateProgress update={update} t={t} />}

                {history.length > 0 && (
                    <TableFrame>
                        <Table>
                            <TableHeader>
                                <TableRow className="text-left text-xs text-muted-foreground">
                                    <TableHead>{t('Date')}</TableHead>
                                    <TableHead>{t('Release')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead>{t('Error')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {history.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="py-2 whitespace-nowrap">
                                            {row.started_at
                                                ? new Date(
                                                      row.started_at,
                                                  ).toLocaleString()
                                                : '—'}
                                        </TableCell>
                                        <TableCell className="py-2 font-mono whitespace-nowrap">
                                            {row.from_release ?? '—'} →{' '}
                                            {row.to_release}
                                        </TableCell>
                                        <TableCell className="py-2">
                                            <StatusBadge status={row.status} />
                                        </TableCell>
                                        <TableCell className="py-2 text-xs text-muted-foreground">
                                            {row.error_message ?? ''}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TableFrame>
                )}
            </div>
        </AppLayout>
    );
}
