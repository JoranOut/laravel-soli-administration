import { ChevronsUpDown, Globe } from 'lucide-react';
import type { ComponentPropsWithoutRef } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useIsMobile } from '@/hooks/use-mobile';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

/** The external Soli sites, folded into one dropdown so they do not push the main menu into scrolling. */
export function NavFooter({
    items,
    label,
    className,
    ...props
}: ComponentPropsWithoutRef<typeof SidebarGroup> & {
    items: NavItem[];
    label: string;
}) {
    const { state } = useSidebar();
    const isMobile = useIsMobile();

    return (
        <SidebarGroup
            {...props}
            className={`group-data-[collapsible=icon]:p-0 ${className || ''}`}
        >
            <SidebarGroupContent>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <SidebarMenuButton
                                    tooltip={{ children: label }}
                                    className="text-neutral-600 hover:text-neutral-800 data-[state=open]:bg-sidebar-accent dark:text-neutral-300 dark:hover:text-neutral-100"
                                >
                                    <Globe />
                                    <span>{label}</span>
                                    <ChevronsUpDown className="ml-auto size-4" />
                                </SidebarMenuButton>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                className="min-w-48 rounded-lg"
                                align="end"
                                side={
                                    !isMobile && state === 'collapsed'
                                        ? 'right'
                                        : 'top'
                                }
                            >
                                {items.map((item) => (
                                    <DropdownMenuItem key={item.title} asChild>
                                        <a
                                            href={toUrl(item.href)}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            {item.icon && <item.icon />}
                                            {item.title}
                                        </a>
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroupContent>
        </SidebarGroup>
    );
}
