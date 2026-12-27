import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    CircleArrowUp,
    Contact,
    Globe,
    Guitar,
    History,
    KeyRound,
    LayoutGrid,
    Link2,
    ListMusic,
    Mail,
    Music,
    Music2,
    ShieldCheck,
    ShoppingCart,
    Tags,
    User,
    UserCog,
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

type UpdateStatus = {
    available: boolean;
    latest: string | null;
    updating: boolean;
};

let cachedRelatieTypes: Pick<RelatieType, 'id' | 'naam'>[] | null = null;
let cachedUpdateStatus: UpdateStatus | null = null;

export function AppSidebar() {
    const { can, canAny } = usePermissions();
    const { t } = useTranslation();
    const [relatieTypes, setRelatieTypes] = useState(cachedRelatieTypes ?? []);
    const { relatie_ids } = usePage().props.auth;
    const hasRelatie = relatie_ids.length > 0;
    const canManage = can('beheer.manage');
    const [updateStatus, setUpdateStatus] = useState(cachedUpdateStatus);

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

    useEffect(() => {
        if (!canManage || cachedUpdateStatus) return;
        fetch('/admin/updates/status', {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data: UpdateStatus | null) => {
                if (!data) return;
                cachedUpdateStatus = data;
                setUpdateStatus(data);
            })
            .catch(() => {});
    }, [canManage]);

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
            title: 'Muzitheek',
            href: 'https://muzitheek.soli.nl',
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

    if (canAny(['instrumentsoorten.view'])) {
        dataNavItems.push({
            title: t('Instrument types'),
            href: '/admin/instrumentsoorten',
            icon: ListMusic,
        });
    }

    const accessNavItems: NavItem[] = canManage
        ? [
              { title: t('Users'), href: '/admin/users', icon: UserCog },
              {
                  title: t('Roles & permissions'),
                  href: '/admin/roles',
                  icon: ShieldCheck,
              },
              {
                  title: t('Relatie type roles'),
                  href: '/admin/relatie-type-rollen',
                  icon: Tags,
              },
              {
                  title: t('Account links'),
                  href: '/admin/koppelingen',
                  icon: Link2,
              },
          ]
        : [];

    const integrationNavItems: NavItem[] = canManage
        ? [
              {
                  title: t('OAuth clients'),
                  href: '/admin/oauth-clients',
                  icon: KeyRound,
              },
              {
                  title: t('Google Contacts'),
                  href: '/admin/google-contacts-sync',
                  icon: Contact,
              },
              {
                  title: t('SAD Sync'),
                  href: '/admin/sad-sync',
                  icon: ArrowLeftRight,
              },
          ]
        : [];

    const updateLabel = updateStatus?.updating
        ? t('Updating')
        : t('Update available') +
          (updateStatus?.latest ? ` · ${updateStatus.latest}` : '');

    const systemNavItems: NavItem[] = canManage
        ? [
              {
                  title: t('Activity log'),
                  href: '/admin/activity-log',
                  icon: History,
              },
              {
                  title: t('Updates'),
                  href: '/admin/updates',
                  icon: CircleArrowUp,
                  badge: updateStatus?.updating
                      ? t('Updating')
                      : updateStatus?.available
                        ? (updateStatus.latest ?? undefined)
                        : undefined,
              },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="group-data-[collapsible=icon]:pb-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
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
                {accessNavItems.length > 0 && (
                    <NavMain items={accessNavItems} label={t('Access')} />
                )}
                {integrationNavItems.length > 0 && (
                    <NavMain
                        items={integrationNavItems}
                        label={t('Integrations')}
                    />
                )}
                {systemNavItems.length > 0 && (
                    <NavMain items={systemNavItems} label={t('System')} />
                )}
            </SidebarContent>

            <SidebarFooter>
                {(updateStatus?.available || updateStatus?.updating) && (
                    <SidebarMenu className="px-2">
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip={{ children: updateLabel }}
                                className="bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground active:bg-primary/90 active:text-primary-foreground"
                            >
                                <Link href="/admin/updates" prefetch>
                                    <CircleArrowUp />
                                    <span>{updateLabel}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                <NavFooter
                    items={footerNavItems}
                    label={t('Soli sites')}
                    className="mt-auto"
                />
                <LocaleSwitcher />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
