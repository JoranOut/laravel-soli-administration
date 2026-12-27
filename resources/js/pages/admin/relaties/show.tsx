import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import { useState } from 'react';

import { TabNavigation } from '@/components/admin/tab-navigation';
import type { Tab } from '@/components/admin/tab-navigation';
import {
    PageBanner,
    bannerBadgeClass,
    bannerBadgeFilledClass,
} from '@/components/page-banner';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { usePermissions } from '@/hooks/use-permissions';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import RelatieAccountTab from '@/pages/admin/relaties/tabs/account-tab';
import RelatieContactTab from '@/pages/admin/relaties/tabs/contact-tab';
import RelatieInstrumentenTab from '@/pages/admin/relaties/tabs/instrumenten-tab';
import RelatieLidmaatschapTab from '@/pages/admin/relaties/tabs/lidmaatschap-tab';
import RelatieOpleidingTab from '@/pages/admin/relaties/tabs/opleiding-tab';
import RelatieOverviewTab from '@/pages/admin/relaties/tabs/overview-tab';
import RelatieTypesTab from '@/pages/admin/relaties/tabs/types-tab';
import type {
    InstrumentSoort,
    Onderdeel,
    Relatie,
    RelatieType,
} from '@/types/admin';
import type { User } from '@/types/auth';

type RelatieSummary = Pick<
    Relatie,
    'id' | 'voornaam' | 'tussenvoegsel' | 'achternaam' | 'relatie_nummer'
>;

type Props = {
    relatie: Relatie;
    relatieTypes?: RelatieType[];
    onderdelen?: Onderdeel[];
    instrumentSoorten?: InstrumentSoort[];
    users?: Pick<User, 'id' | 'name' | 'email'>[];
    userRelaties?: RelatieSummary[];
};

function formatName(r: RelatieSummary): string {
    return [r.voornaam, r.tussenvoegsel, r.achternaam]
        .filter(Boolean)
        .join(' ');
}

export default function RelatieShow({
    relatie,
    relatieTypes,
    onderdelen,
    instrumentSoorten,
    users,
    userRelaties,
}: Props) {
    const [activeTab, setActiveTab] = useState('overview');
    const { can } = usePermissions();
    const { t } = useTranslation();

    const showSwitcher = userRelaties && userRelaties.length > 1;

    const handleRelatieSwitched = (id: string) => {
        router.get('/dashboard', { relatie: id }, { preserveState: false });
    };

    const seesAllRelaties = can('relaties.view.all');

    const tabs: Tab[] = [
        { key: 'overview', label: t('Overview') },
        { key: 'types', label: t('Types') },
        ...(can('relaties.contact.view')
            ? [{ key: 'contact', label: t('Contact') }]
            : []),
        { key: 'lidmaatschap', label: t('Membership') },
        ...(seesAllRelaties
            ? [
                  { key: 'opleiding', label: t('Education') },
                  { key: 'instrumenten', label: t('Instruments') },
              ]
            : []),
        ...(can('users.edit') ? [{ key: 'account', label: t('Account') }] : []),
    ];

    return (
        <AppLayout
            breadcrumbs={[
                ...(seesAllRelaties
                    ? [{ title: t('Relations'), href: '/admin/relaties' }]
                    : []),
                {
                    title: relatie.volledige_naam,
                    href: `/admin/relaties/${relatie.id}`,
                },
            ]}
        >
            <Head title={relatie.volledige_naam} />
            <div className="space-y-6 p-4">
                <PageBanner
                    eyebrow={
                        seesAllRelaties ? (
                            <Link
                                href="/admin/relaties"
                                className="inline-flex items-center gap-1 hover:underline"
                            >
                                <ArrowLeft className="h-3.5 w-3.5" />
                                {t('Relations')}
                            </Link>
                        ) : (
                            t('My data')
                        )
                    }
                    title={relatie.volledige_naam}
                    description={`${t('Relation number')}: ${relatie.relatie_nummer}`}
                >
                    <Badge
                        variant="outline"
                        className={
                            relatie.actief
                                ? bannerBadgeFilledClass
                                : bannerBadgeClass
                        }
                    >
                        {relatie.actief ? t('Active') : t('Inactive')}
                    </Badge>
                </PageBanner>

                {showSwitcher && (
                    <Select
                        value={String(relatie.id)}
                        onValueChange={handleRelatieSwitched}
                    >
                        <SelectTrigger className="w-full sm:w-[260px]">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {userRelaties.map((r) => (
                                <SelectItem key={r.id} value={String(r.id)}>
                                    {formatName(r)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}

                <Alert>
                    <Info className="h-4 w-4" />
                    <AlertTitle>{t('Please note')}</AlertTitle>
                    <AlertDescription>
                        {t(
                            'All relation data is currently stored in a different system. This page only stores information needed for communication with other systems.',
                        )}
                    </AlertDescription>
                </Alert>

                <TabNavigation
                    tabs={tabs}
                    activeTab={activeTab}
                    onTabChange={setActiveTab}
                />

                <div className="pt-4">
                    {activeTab === 'overview' && (
                        <RelatieOverviewTab relatie={relatie} />
                    )}
                    {activeTab === 'types' && (
                        <RelatieTypesTab
                            relatie={relatie}
                            relatieTypes={relatieTypes ?? []}
                            onderdelen={onderdelen ?? []}
                        />
                    )}
                    {activeTab === 'contact' &&
                        can('relaties.contact.view') && (
                            <RelatieContactTab relatie={relatie} />
                        )}
                    {activeTab === 'lidmaatschap' && (
                        <RelatieLidmaatschapTab
                            relatie={relatie}
                            onderdelen={onderdelen ?? []}
                            instrumentSoorten={instrumentSoorten ?? []}
                        />
                    )}
                    {activeTab === 'opleiding' && (
                        <RelatieOpleidingTab relatie={relatie} />
                    )}
                    {activeTab === 'instrumenten' && (
                        <RelatieInstrumentenTab relatie={relatie} />
                    )}
                    {activeTab === 'account' && can('users.edit') && (
                        <RelatieAccountTab
                            relatie={relatie}
                            users={users ?? []}
                        />
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
