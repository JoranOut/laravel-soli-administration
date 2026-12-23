import * as React from 'react';

import { cn } from '@/lib/utils';

/** Soli-styled table parts. Table has no scroll container of its own: wrap it in TableFrame or an overflow-x-auto element. */
function TableFrame({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="table-frame"
            className={cn(
                'overflow-x-auto rounded-md border border-soli-line bg-background',
                className,
            )}
            {...props}
        />
    );
}

function Table({ className, ...props }: React.ComponentProps<'table'>) {
    return (
        <table
            data-slot="table"
            className={cn('w-full text-sm', className)}
            {...props}
        />
    );
}

function TableHeader({
    className,
    ...props
}: React.ComponentProps<'thead'>) {
    return (
        <thead
            data-slot="table-header"
            className={cn(
                'bg-soli-paper [&_tr]:border-b [&_tr]:border-soli-sand [&_tr]:hover:bg-transparent',
                className,
            )}
            {...props}
        />
    );
}

function TableBody({ className, ...props }: React.ComponentProps<'tbody'>) {
    return (
        <tbody
            data-slot="table-body"
            className={cn(
                '[&_tr]:border-soli-line [&_tr:last-child]:border-0 [&>tr:nth-child(even)]:bg-soli-cream/60',
                className,
            )}
            {...props}
        />
    );
}

function TableRow({ className, ...props }: React.ComponentProps<'tr'>) {
    return (
        <tr
            data-slot="table-row"
            className={cn(
                'border-b transition-colors hover:bg-soli-sand/40',
                className,
            )}
            {...props}
        />
    );
}

function TableHead({ className, ...props }: React.ComponentProps<'th'>) {
    return (
        <th
            data-slot="table-head"
            className={cn(
                'px-4 py-3 text-left align-middle font-medium whitespace-nowrap',
                className,
            )}
            {...props}
        />
    );
}

function TableCell({ className, ...props }: React.ComponentProps<'td'>) {
    return (
        <td
            data-slot="table-cell"
            className={cn('px-4 py-3 align-middle', className)}
            {...props}
        />
    );
}

export {
    Table,
    TableBody,
    TableCell,
    TableFrame,
    TableHead,
    TableHeader,
    TableRow,
};
