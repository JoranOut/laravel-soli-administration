import { Head, Link } from '@inertiajs/react';
import {
    Music,
    Users,
    Wrench,
    Heart,
    AlertTriangle,
    Activity,
    CheckCircle2,
    XCircle,
    Loader2,
    Clock,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    XAxis,
    YAxis,
} from 'recharts';
import { PageBanner } from '@/components/page-banner';
import { Alert, AlertTitle, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
    ChartLegend,
    ChartLegendContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { useIsMobile } from '@/hooks/use-mobile';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type {
    BreadcrumbItem,
    DashboardStats,
    DashboardAlerts,
    OnderdeelHistoryEntry,
    ResidenceStats,
    InstrumentStat,
    AgeDistribution,
    JobStatus,
} from '@/types';

type Props = {
    stats: DashboardStats;
    alerts?: DashboardAlerts;
    job_statuses?: JobStatus[];
    onderdeel_history?: OnderdeelHistoryEntry[];
    onderdeel_names?: string[];
    residence_stats?: ResidenceStats;
    instrument_stats?: InstrumentStat[];
    age_distribution?: AgeDistribution;
};

const CHART_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];

function slugify(name: string): string {
    return name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)/g, '');
}

function formatRelativeTime(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffMin = Math.floor(diffMs / 60000);
    const diffHour = Math.floor(diffMs / 3600000);
    const diffDay = Math.floor(diffMs / 86400000);

    if (diffMin < 1) return 'just now';
    if (diffMin < 60) return `${diffMin}m ago`;
    if (diffHour < 24) return `${diffHour}h ago`;
    if (diffDay < 7) return `${diffDay}d ago`;
    return date.toLocaleDateString();
}

function JobStatusBadge({ status }: { status: JobStatus['status'] }) {
    switch (status) {
        case 'completed':
            return (
                <Badge className="border-green-200 bg-green-100 text-green-800 dark:border-green-800 dark:bg-green-900/30 dark:text-green-400">
                    <CheckCircle2 className="h-3 w-3" /> Completed
                </Badge>
            );
        case 'completed_with_errors':
            return (
                <Badge className="border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-400">
                    <AlertTriangle className="h-3 w-3" /> Completed with errors
                </Badge>
            );
        case 'running':
            return (
                <Badge className="border-blue-200 bg-blue-100 text-blue-800 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-400">
                    <Loader2 className="h-3 w-3 animate-spin" /> Running
                </Badge>
            );
        case 'failed':
            return (
                <Badge variant="destructive">
                    <XCircle className="h-3 w-3" /> Failed
                </Badge>
            );
        default:
            return (
                <Badge variant="outline">
                    <Clock className="h-3 w-3" /> Pending
                </Badge>
            );
    }
}

export default function Dashboard({
    stats,
    alerts,
    job_statuses,
    onderdeel_history,
    onderdeel_names,
    residence_stats,
    instrument_stats,
    age_distribution,
}: Props) {
    const { t } = useTranslation();
    const isMobile = useIsMobile();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('Dashboard'),
            href: dashboard(),
        },
    ];

    const statCards = [
        {
            title: t('Active members'),
            value: stats.actieve_leden,
            icon: Users,
            description: t('Current active members'),
            extra: (
                <p className="mt-1 text-xs text-muted-foreground">
                    <span className="text-green-600 dark:text-green-400">
                        +{stats.leden_joined_12m}
                    </span>
                    {' / '}
                    <span className="text-red-600 dark:text-red-400">
                        -{stats.leden_left_12m}
                    </span>
                    {' ' + t('last 12 months')}
                </p>
            ),
        },
        {
            title: t('Donors'),
            value: stats.donateurs,
            icon: Heart,
            description: t('Active donors'),
        },
        {
            title: t('Instruments in use'),
            value: stats.instrumenten_in_gebruik,
            icon: Music,
            description: t('Loaned instruments'),
        },
        {
            title: t('In repair'),
            value: stats.openstaande_reparaties,
            icon: Wrench,
            description: t('Instruments in repair'),
        },
    ];

    const [showAllYears, setShowAllYears] = useState(false);
    const [showAllPlaces, setShowAllPlaces] = useState(false);
    const [activeKey, setActiveKey] = useState<string | null>(null);

    const { chartConfig, chartData, chartKeys } = useMemo(() => {
        if (!onderdeel_names?.length || !onderdeel_history?.length) {
            return {
                chartConfig: {} as ChartConfig,
                chartData: [] as OnderdeelHistoryEntry[],
                chartKeys: [] as string[],
            };
        }

        const nameToSlug = new Map(
            onderdeel_names.map((name) => [name, slugify(name)]),
        );

        // Filter to last 5 years unless showing all
        let filteredHistory = onderdeel_history;
        if (!showAllYears) {
            const fiveYearsAgo = new Date();
            fiveYearsAgo.setFullYear(fiveYearsAgo.getFullYear() - 5);
            const cutoff = `${fiveYearsAgo.getFullYear()}-${String(fiveYearsAgo.getMonth() + 1).padStart(2, '0')}`;
            filteredHistory = onderdeel_history.filter(
                (entry) => entry.month >= cutoff,
            );
        }

        const data = filteredHistory.map((entry) => {
            const row: OnderdeelHistoryEntry = { month: entry.month };
            for (const name of onderdeel_names) {
                row[nameToSlug.get(name)!] = entry[name];
            }
            return row;
        });

        // Only include onderdelen that have at least one non-zero value in the visible data
        const visibleSlugs = onderdeel_names
            .map((name) => nameToSlug.get(name)!)
            .filter((slug) => data.some((row) => (row[slug] as number) > 0));

        const config = onderdeel_names.reduce<ChartConfig>(
            (acc, name, index) => {
                const slug = nameToSlug.get(name)!;
                if (visibleSlugs.includes(slug)) {
                    acc[slug] = {
                        label: name,
                        color: CHART_COLORS[index % CHART_COLORS.length],
                    };
                }
                return acc;
            },
            {},
        );

        return {
            chartConfig: config,
            chartData: data,
            chartKeys: visibleSlugs,
        };
    }, [onderdeel_names, onderdeel_history, showAllYears]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Dashboard')} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <PageBanner
                    eyebrow={t('Platform')}
                    title={t('Dashboard')}
                    description={t('Overview of Muziekvereniging Soli')}
                    className="-mb-2"
                />

                {alerts &&
                    (alerts.unlinked_users > 0 ||
                        alerts.unlinked_relaties > 0) && (
                        <Alert className="border-amber-500/50 bg-amber-50 text-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
                            <AlertTriangle className="h-4 w-4" />
                            <AlertTitle>
                                {t('Linking issues detected')}
                            </AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc pl-4">
                                    {alerts.unlinked_users > 0 && (
                                        <li>
                                            {t(
                                                ':count users without a linked relation',
                                            ).replace(
                                                ':count',
                                                String(alerts.unlinked_users),
                                            )}
                                        </li>
                                    )}
                                    {alerts.unlinked_relaties > 0 && (
                                        <li>
                                            {t(
                                                ':count active relations without a linked user',
                                            ).replace(
                                                ':count',
                                                String(
                                                    alerts.unlinked_relaties,
                                                ),
                                            )}
                                        </li>
                                    )}
                                </ul>
                                <Link
                                    href="/admin/koppelingen"
                                    className="mt-2 inline-block font-medium underline underline-offset-4"
                                >
                                    {t('Fix linking issues')}
                                </Link>
                            </AlertDescription>
                        </Alert>
                    )}

                {job_statuses && job_statuses.length > 0 && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm font-medium">
                                <Activity className="h-4 w-4" />
                                {t('Background Jobs')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {job_statuses.map((job) => (
                                    <div
                                        key={job.id}
                                        className="flex items-center justify-between gap-4"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="truncate text-sm font-medium">
                                                {job.display_name}
                                            </span>
                                            <JobStatusBadge
                                                status={job.status}
                                            />
                                        </div>
                                        <div className="flex shrink-0 items-center gap-3">
                                            {job.metadata && (
                                                <span className="hidden text-xs text-muted-foreground sm:inline">
                                                    {Object.entries(
                                                        job.metadata,
                                                    )
                                                        .map(
                                                            ([k, v]) =>
                                                                `${v} ${k}`,
                                                        )
                                                        .join(', ')}
                                                </span>
                                            )}
                                            {job.last_run_at && (
                                                <span className="text-xs text-muted-foreground">
                                                    {formatRelativeTime(
                                                        job.last_run_at,
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                ))}
                                {job_statuses.some(
                                    (j) =>
                                        (j.status === 'failed' ||
                                            j.status ===
                                                'completed_with_errors') &&
                                        j.last_error,
                                ) && (
                                    <div className="mt-2 space-y-1">
                                        {job_statuses
                                            .filter(
                                                (j) =>
                                                    (j.status === 'failed' ||
                                                        j.status ===
                                                            'completed_with_errors') &&
                                                    j.last_error,
                                            )
                                            .map((job) => (
                                                <p
                                                    key={job.id}
                                                    className="truncate text-xs text-red-600 dark:text-red-400"
                                                    title={job.last_error!}
                                                >
                                                    {job.display_name}:{' '}
                                                    {job.last_error}
                                                </p>
                                            ))}
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {statCards.map((stat) => (
                        <Card key={stat.title}>
                            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle className="text-sm font-medium">
                                    {stat.title}
                                </CardTitle>
                                <stat.icon className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-bold">
                                    {stat.value}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {stat.description}
                                </p>
                                {'extra' in stat && stat.extra}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {chartData.length > 0 && chartKeys.length > 0 && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle>
                                {t('Sections membership over time')}
                            </CardTitle>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setShowAllYears(!showAllYears)}
                            >
                                {showAllYears
                                    ? t('Last 5 years')
                                    : t('All years')}
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <ChartContainer
                                config={chartConfig}
                                className="aspect-auto h-[350px] w-full"
                            >
                                <LineChart
                                    data={chartData}
                                    margin={{
                                        top: 5,
                                        right: 10,
                                        left: 10,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid vertical={false} />
                                    <XAxis
                                        dataKey="month"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                        tickFormatter={(value: string) => {
                                            const [year, month] =
                                                value.split('-');
                                            return month === '01' ? year : '';
                                        }}
                                    />
                                    <YAxis
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                        allowDecimals={false}
                                        scale="sqrt"
                                        domain={[0, 'auto']}
                                    />
                                    <ChartTooltip
                                        wrapperStyle={{ zIndex: 10 }}
                                        content={<ChartTooltipContent />}
                                        labelFormatter={(label) => {
                                            const str = String(label);
                                            const [year, month] =
                                                str.split('-');
                                            const date = new Date(
                                                Number(year),
                                                Number(month) - 1,
                                            );
                                            return date.toLocaleDateString(
                                                undefined,
                                                {
                                                    year: 'numeric',
                                                    month: 'long',
                                                },
                                            );
                                        }}
                                    />
                                    <ChartLegend
                                        content={
                                            <ChartLegendContent
                                                className="max-h-20 flex-wrap justify-start gap-x-3 gap-y-1 overflow-y-auto sm:max-h-none sm:justify-center sm:gap-4 sm:overflow-visible"
                                                activeKey={activeKey}
                                                onToggle={(key) =>
                                                    setActiveKey((prev) =>
                                                        prev === key
                                                            ? null
                                                            : key,
                                                    )
                                                }
                                            />
                                        }
                                    />
                                    {chartKeys.map((key) => (
                                        <Line
                                            key={key}
                                            type="monotone"
                                            dataKey={key}
                                            stroke={`var(--color-${key})`}
                                            strokeWidth={2}
                                            strokeOpacity={
                                                activeKey == null ||
                                                activeKey === key
                                                    ? 1
                                                    : 0.05
                                            }
                                            dot={false}
                                        />
                                    ))}
                                </LineChart>
                            </ChartContainer>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    {residence_stats && residence_stats.top.length > 0 && (
                        <Card>
                            <CardHeader>
                                <div className="flex flex-row items-center justify-between">
                                    <CardTitle>
                                        {t('Place of residence')}
                                    </CardTitle>
                                    {residence_stats.all.length >
                                        residence_stats.top.length && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setShowAllPlaces(!showAllPlaces)
                                            }
                                        >
                                            {showAllPlaces
                                                ? t('Top 5')
                                                : t('All :count places', {
                                                      count: String(
                                                          residence_stats.all
                                                              .length,
                                                      ),
                                                  })}
                                        </Button>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    <span className="text-green-600 dark:text-green-400">
                                        {residence_stats.inside_velsen}
                                    </span>
                                    {' ' + t('inside Velsen') + ' / '}
                                    <span className="text-amber-600 dark:text-amber-400">
                                        {residence_stats.outside_velsen}
                                    </span>
                                    {' ' + t('outside Velsen')}
                                </p>
                            </CardHeader>
                            <CardContent>
                                <ChartContainer
                                    config={{
                                        count: {
                                            label: t('Members'),
                                            color: 'var(--chart-1)',
                                        },
                                    }}
                                    className="aspect-auto w-full"
                                    style={{
                                        height: `${Math.max(
                                            200,
                                            (showAllPlaces
                                                ? residence_stats.all.length
                                                : residence_stats.top.length) *
                                                36,
                                        )}px`,
                                    }}
                                >
                                    <BarChart
                                        data={
                                            showAllPlaces
                                                ? residence_stats.all
                                                : residence_stats.top
                                        }
                                        layout="vertical"
                                        margin={{
                                            top: 0,
                                            right: 10,
                                            left: 0,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid horizontal={false} />
                                        <YAxis
                                            dataKey="plaats"
                                            type="category"
                                            tickLine={false}
                                            axisLine={false}
                                            tickMargin={8}
                                            width={120}
                                        />
                                        <XAxis
                                            type="number"
                                            tickLine={false}
                                            axisLine={false}
                                            allowDecimals={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <Bar
                                            dataKey="count"
                                            fill="var(--chart-1)"
                                            radius={[0, 4, 4, 0]}
                                        />
                                    </BarChart>
                                </ChartContainer>
                            </CardContent>
                        </Card>
                    )}

                    {age_distribution &&
                        age_distribution.brackets.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('Age distribution')}
                                    </CardTitle>
                                    {age_distribution.average_age !== null && (
                                        <p className="text-sm text-muted-foreground">
                                            {t('Average age')}:{' '}
                                            <span className="font-medium">
                                                {age_distribution.average_age}
                                            </span>
                                        </p>
                                    )}
                                </CardHeader>
                                <CardContent>
                                    <ChartContainer
                                        config={{
                                            count: {
                                                label: t('Members'),
                                                color: 'var(--chart-2)',
                                            },
                                        }}
                                        className="aspect-auto h-[200px] w-full"
                                    >
                                        <BarChart
                                            data={age_distribution.brackets}
                                            margin={{
                                                top: 0,
                                                right: 10,
                                                left: 0,
                                                bottom: 0,
                                            }}
                                        >
                                            <CartesianGrid vertical={false} />
                                            <XAxis
                                                dataKey="bracket"
                                                tickLine={false}
                                                axisLine={false}
                                                tickMargin={8}
                                            />
                                            <YAxis
                                                tickLine={false}
                                                axisLine={false}
                                                allowDecimals={false}
                                            />
                                            <ChartTooltip
                                                content={
                                                    <ChartTooltipContent />
                                                }
                                            />
                                            <Bar
                                                dataKey="count"
                                                fill="var(--chart-2)"
                                                radius={[4, 4, 0, 0]}
                                            />
                                        </BarChart>
                                    </ChartContainer>
                                </CardContent>
                            </Card>
                        )}
                </div>

                {instrument_stats && instrument_stats.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Instruments played')}</CardTitle>
                            <p className="text-sm text-muted-foreground">
                                {t('Instrument types played by active members')}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <ChartContainer
                                config={{
                                    total: {
                                        label: t('Total'),
                                        color: 'var(--chart-3)',
                                    },
                                    over_60: {
                                        label: '60+',
                                        color: 'var(--chart-4)',
                                    },
                                }}
                                className="aspect-auto w-full"
                                style={{
                                    height: isMobile
                                        ? `${instrument_stats.length * 28 + 60}px`
                                        : '300px',
                                }}
                            >
                                {isMobile ? (
                                    <BarChart
                                        data={instrument_stats}
                                        layout="vertical"
                                        barGap={-14}
                                        margin={{
                                            top: 0,
                                            right: 10,
                                            left: 0,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid horizontal={false} />
                                        <YAxis
                                            dataKey="naam"
                                            type="category"
                                            tickLine={false}
                                            axisLine={false}
                                            tickMargin={8}
                                            interval={0}
                                            width={110}
                                        />
                                        <XAxis
                                            type="number"
                                            tickLine={false}
                                            axisLine={false}
                                            allowDecimals={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <ChartLegend
                                            content={<ChartLegendContent />}
                                        />
                                        <Bar
                                            dataKey="total"
                                            fill="var(--chart-3)"
                                            radius={[0, 4, 4, 0]}
                                            barSize={14}
                                        />
                                        <Bar
                                            dataKey="over_60"
                                            fill="var(--chart-4)"
                                            radius={[0, 4, 4, 0]}
                                            barSize={14}
                                        />
                                    </BarChart>
                                ) : (
                                    <BarChart
                                        data={instrument_stats}
                                        barCategoryGap="20%"
                                        barGap={-30}
                                        margin={{
                                            top: 0,
                                            right: 10,
                                            left: 0,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid vertical={false} />
                                        <XAxis
                                            dataKey="naam"
                                            tickLine={false}
                                            axisLine={false}
                                            tickMargin={8}
                                            interval={0}
                                            angle={-45}
                                            textAnchor="end"
                                            height={80}
                                        />
                                        <YAxis
                                            tickLine={false}
                                            axisLine={false}
                                            allowDecimals={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <ChartLegend
                                            content={<ChartLegendContent />}
                                        />
                                        <Bar
                                            dataKey="total"
                                            fill="var(--chart-3)"
                                            radius={[4, 4, 0, 0]}
                                            barSize={30}
                                        />
                                        <Bar
                                            dataKey="over_60"
                                            fill="var(--chart-4)"
                                            radius={[4, 4, 0, 0]}
                                            barSize={30}
                                        />
                                    </BarChart>
                                )}
                            </ChartContainer>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
