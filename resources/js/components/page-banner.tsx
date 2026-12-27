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
                'relative -mx-4 -mt-4 overflow-hidden border-b-4 border-soli-gold bg-soli-maroon px-4 py-6 text-soli-on-dark [--color-ring:var(--soli-on-dark)]',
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
                        <p className="text-xs font-semibold tracking-widest text-soli-silver uppercase">
                            {eyebrow}
                        </p>
                    )}
                    <h1 className="text-2xl font-semibold tracking-tight break-words">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-sm text-soli-on-dark/80">
                            {description}
                        </p>
                    )}
                </div>
                {children && (
                    <div className="flex flex-wrap items-center gap-2 [&_[data-variant=default]]:bg-soli-on-dark [&_[data-variant=default]]:text-soli-maroon [&_[data-variant=default]]:hover:bg-soli-on-dark/90 [&_[data-variant=outline]]:border-soli-on-dark [&_[data-variant=outline]]:bg-transparent [&_[data-variant=outline]]:text-soli-on-dark [&_[data-variant=outline]]:hover:bg-white/10">
                        {children}
                    </div>
                )}
            </div>
        </div>
    );
}

/** Badge look for use inside a PageBanner. */
export const bannerBadgeClass = 'border-white/30 bg-white/10 text-soli-on-dark';

/** Filled badge inside a PageBanner, for the state that matters (active, in use). */
export const bannerBadgeFilledClass =
    'border-transparent bg-soli-on-dark text-soli-maroon';
