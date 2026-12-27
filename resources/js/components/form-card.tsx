import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Cream card that holds a long form; its FormFieldset children are separated by sand rules. */
export function FormCard({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                '@container divide-y divide-soli-sand rounded-lg border border-soli-line bg-soli-cream',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function FormFieldset({
    legend,
    action,
    className,
    children,
}: {
    legend: ReactNode;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className={cn('min-w-0 p-4 @xl:p-6', className)}>
            <legend className="float-left mb-4 flex w-full flex-wrap items-center justify-between gap-2">
                <span className="text-xs font-semibold tracking-wider text-soli-maroon uppercase dark:text-soli-silver">
                    {legend}
                </span>
                {action}
            </legend>
            <div className="clear-left">{children}</div>
        </fieldset>
    );
}
