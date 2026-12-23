import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Maroon title band at the top of a page, with optional actions on the right. Expects a p-4 parent; pass className to match other padding. */
export function PageBanner({
    title,
    eyebrow,
    description,
    className,
    children,
}: {
    title: ReactNode;
    eyebrow?: ReactNode;
    description?: ReactNode;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className={cn(
                'relative -mx-4 -mt-4 overflow-hidden border-b-4 border-soli-gold bg-soli-maroon px-4 py-6 text-soli-cream',
                className,
            )}
        >
            <div
                aria-hidden
                className="pointer-events-none absolute inset-y-0 right-0 w-1/3 bg-gradient-to-l from-soli-maroon-dark to-transparent"
            />
            <div className="relative flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0 space-y-1">
                    {eyebrow && (
                        <p className="text-xs font-semibold tracking-widest text-soli-gold uppercase">
                            {eyebrow}
                        </p>
                    )}
                    <h1 className="text-2xl font-semibold tracking-tight break-words">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-sm text-soli-cream/80">
                            {description}
                        </p>
                    )}
                </div>
                {children && (
                    <div className="flex flex-wrap items-center gap-2 [&_[data-variant=default]]:bg-soli-gold [&_[data-variant=default]]:text-soli-ink [&_[data-variant=default]]:hover:bg-soli-gold/90 [&_[data-variant=outline]]:border-white/30 [&_[data-variant=outline]]:bg-white/10 [&_[data-variant=outline]]:text-soli-cream [&_[data-variant=outline]]:hover:bg-white/20">
                        {children}
                    </div>
                )}
            </div>
        </div>
    );
}

/** Badge look for use inside a PageBanner. */
export const bannerBadgeClass = 'border-white/30 bg-white/10 text-soli-cream';
