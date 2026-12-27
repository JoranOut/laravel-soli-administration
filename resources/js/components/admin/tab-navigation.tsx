import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export type Tab = {
    key: string;
    label: string;
};

type TabNavigationProps = {
    tabs: Tab[];
    activeTab: string;
    onTabChange: (key: string) => void;
};

/**
 * Tab row on wider screens; on phones a select, because a sideways-scrolling
 * row hides the tabs that do not fit.
 */
export function TabNavigation({
    tabs,
    activeTab,
    onTabChange,
}: TabNavigationProps) {
    const { t } = useTranslation();

    return (
        <>
            <Select value={activeTab} onValueChange={onTabChange}>
                <SelectTrigger
                    className="w-full sm:hidden"
                    aria-label={t('Choose a tab')}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {tabs.map((tab) => (
                        <SelectItem key={tab.key} value={tab.key}>
                            {tab.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <div className="hidden border-b border-soli-sand sm:block">
                <nav
                    className="-mb-px flex gap-2 overflow-x-auto"
                    aria-label="Tabs"
                >
                    {tabs.map((tab) => (
                        <Button
                            key={tab.key}
                            variant="ghost"
                            size="sm"
                            className={cn(
                                'rounded-none border-b-2 border-transparent',
                                activeTab === tab.key &&
                                    'border-soli-gold text-soli-maroon dark:text-soli-on-dark',
                            )}
                            onClick={() => onTabChange(tab.key)}
                        >
                            {tab.label}
                        </Button>
                    ))}
                </nav>
            </div>
        </>
    );
}
