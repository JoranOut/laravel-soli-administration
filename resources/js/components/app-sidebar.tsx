import { Link, usePage } from '@inertiajs/react';
import {
    Globe,
    Guitar,
    LayoutGrid,
    ListMusic,
    Mail,
    Music,
    Music2,
    Shield,
    ShoppingCart,
    User,
    UserRoundPlus,
    Users,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLogo from '@/components/app-logo';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usePermissions } from '@/hooks/use-permissions';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';
import type { RelatieType } from '@/types/admin';

let cachedRelatieTypes: Pick<RelatieType, 'id' | 'naam'>[] | null = null;

export function AppSidebar() {
    const { can, canAny } = usePermissions();
    const { t } = useTranslation();
    const [relatieTypes, setRelatieTypes] = useState(cachedRelatieTypes ?? []);
    const { relatie_ids } = usePage().props.auth;
    const hasRelatie = relatie_ids.length > 0;

    useEffect(() => {
        if (cachedRelatieTypes) return;
        fetch('/admin/relatie-types', {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : []))
            .then((data) => {
                cachedRelatieTypes = data;
                setRelatieTypes(data);
            });
    }, []);

    const mainNavItems: NavItem[] = [];

    if (can('dashboard.view')) {
        mainNavItems.push({
            title: t('Overview'),
            href: dashboard(),
            icon: LayoutGrid,
        });
    }

    if (hasRelatie) {
        mainNavItems.push({
            title: t('My data'),
            href: can('dashboard.view')
                ? dashboard.url({ query: { view: 'member' } })
                : dashboard(),
            icon: User,
        });
    }

    if (can('contact.view')) {
        mainNavItems.push({
            title: t('Contact'),
            href: '/contact',
            icon: Mail,
        });
    }

    const footerNavItems: NavItem[] = [
        {
            title: 'soli.nl',
            href: 'https://soli.nl',
            icon: Globe,
        },
        {
            title: t('My page'),
            href: 'https://soli.nl/mijn-pagina',
            icon: User,
        },
        {
            title: t('Shop'),
            href: 'https://winkel.soli.nl',
            icon: ShoppingCart,
        },
        {
            title: 'Muziektheek',
            href: 'https://muziek.soli.nl',
            icon: Music2,
        },
    ];

    const dataNavItems: NavItem[] = [];

    if (canAny(['relaties.view']) && can('dashboard.view')) {
        const typeChildren: NavItem[] = relatieTypes.map((type) => ({
            title: type.naam.charAt(0).toUpperCase() + type.naam.slice(1),
            href: `/admin/relaties?type=${type.naam}`,
        }));

        dataNavItems.push({
            title: t('Relations'),
            href: '/admin/relaties',
            icon: Users,
            children: typeChildren,
            allLabel: t('All relations'),
        });
    }

    if (can('ledenverloop.view')) {
        dataNavItems.push({
            title: t('Member changes'),
            href: '/admin/ledenverloop',
            icon: UserRoundPlus,
        });
    }

    if (canAny(['onderdelen.view'])) {
        dataNavItems.push({
            title: t('Sections'),
            href: '/admin/onderdelen',
            icon: Music,
        });
    }

    if (canAny(['instrumenten.view'])) {
        dataNavItems.push({
            title: t('Instruments'),
            href: '/admin/instrumenten',
            icon: Guitar,
        });
    }

    const adminNavItems: NavItem[] = [];

    if (canAny(['instrumentsoorten.view'])) {
        adminNavItems.push({
            title: t('Instrument types'),
            href: '/admin/instrumentsoorten',
            icon: ListMusic,
        });
    }

    if (can('beheer.manage')) {
        adminNavItems.push({
            title: t('Authentication'),
            href: '/admin/roles',
            icon: Shield,
            allLabel: t('Roles & permissions'),
            children: [
                { title: t('Users'), href: '/admin/users' },
                {
                    title: t('Relatie type roles'),
                    href: '/admin/relatie-type-rollen',
                },
                { title: t('Links'), href: '/admin/koppelingen' },
                { title: t('Activity log'), href: '/admin/activity-log' },
                { title: t('OAuth clients'), href: '/admin/oauth-clients' },
                {
                    title: t('Google Contacts'),
                    href: '/admin/google-contacts-sync',
                },
                { title: t('SAD Sync'), href: '/admin/sad-sync' },
                { title: t('Updates'), href: '/admin/updates' },
            ],
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" className="h-20" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {mainNavItems.length > 0 && (
                    <NavMain items={mainNavItems} label={t('Platform')} />
                )}
                {dataNavItems.length > 0 && (
                    <NavMain items={dataNavItems} label={t('Management')} />
                )}
                {adminNavItems.length > 0 && (
                    <NavMain items={adminNavItems} label={t('System')} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <LocaleSwitcher />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
