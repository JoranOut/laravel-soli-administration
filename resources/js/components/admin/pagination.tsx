import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { PaginatedResponse } from '@/types/admin';

type PaginationProps = {
    pagination: PaginatedResponse<unknown>;
};

function PageButton({
    url,
    active = false,
    children,
}: {
    url: string | null;
    active?: boolean;
    children: ReactNode;
}) {
    return (
        <Button
            variant={active ? 'default' : 'outline'}
            size="sm"
            disabled={!url}
            asChild={!!url}
        >
            {url ? (
                <Link
                    href={url}
                    preserveState
                    preserveScroll
                    aria-current={active ? 'page' : undefined}
                >
                    {children}
                </Link>
            ) : (
                <span>{children}</span>
            )}
        </Button>
    );
}

// Laravel's first and last links are previous/next with untranslated labels,
// so those are rendered here; the page numbers and "..." come from Laravel.
export function Pagination({ pagination }: PaginationProps) {
    const { t } = useTranslation();

    if (pagination.last_page <= 1) return null;

    const pages = pagination.links.slice(1, -1);
    const previousUrl = pagination.links[0]?.url ?? null;
    const nextUrl = pagination.links[pagination.links.length - 1]?.url ?? null;

    const previous = (
        <PageButton url={previousUrl}>
            <ChevronLeft />
            {t('Previous')}
        </PageButton>
    );
    const next = (
        <PageButton url={nextUrl}>
            {t('Next')}
            <ChevronRight />
        </PageButton>
    );

    return (
        <div className="@container pt-4">
            <div className="flex flex-col gap-2 @4xl:flex-row @4xl:items-center @4xl:justify-between">
                <p className="text-sm text-muted-foreground">
                    {t(':from–:to of :total results', {
                        from: pagination.from ?? 0,
                        to: pagination.to ?? 0,
                        total: pagination.total,
                    })}
                </p>
                <nav
                    aria-label={t('Pagination')}
                    className="flex items-center justify-between gap-2 @2xl:hidden"
                >
                    {previous}
                    <span className="text-sm text-muted-foreground">
                        {t('Page :current of :last', {
                            current: pagination.current_page,
                            last: pagination.last_page,
                        })}
                    </span>
                    {next}
                </nav>
                <nav
                    aria-label={t('Pagination')}
                    className="hidden flex-wrap gap-1 @2xl:flex"
                >
                    {previous}
                    {pages.map((link, i) => (
                        <PageButton key={i} url={link.url} active={link.active}>
                            {link.label}
                        </PageButton>
                    ))}
                    {next}
                </nav>
            </div>
        </div>
    );
}
