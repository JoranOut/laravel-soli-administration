import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';

export type SortDirection = 'asc' | 'desc';

export type Column<T> = {
    key: string;
    label: string;
    sortable?: boolean;
    render?: (item: T) => ReactNode;
    // Opts the table into a card list on narrow containers; columns without it stay out of the card.
    card?: 'title' | 'detail';
};

type DataTableProps<T> = {
    columns: Column<T>[];
    data: T[];
    sortKey?: string;
    sortDirection?: string;
    onSort?: (key: string, direction?: SortDirection) => void;
    emptyMessage?: string;
};

export function DataTable<T extends { id: number }>({
    columns,
    data,
    sortKey,
    sortDirection,
    onSort,
    emptyMessage,
}: DataTableProps<T>) {
    const { t } = useTranslation();
    const resolvedEmptyMessage = emptyMessage ?? t('No results found.');

    const titleColumns = columns.filter((col) => col.card === 'title');
    const detailColumns = columns.filter((col) => col.card === 'detail');
    const hasCards = titleColumns.length + detailColumns.length > 0;
    const sortOptions = columns
        .filter((col) => col.sortable)
        .flatMap((col) =>
            (['asc', 'desc'] as const).map((direction) => ({
                value: `${col.key}:${direction}`,
                label:
                    direction === 'asc'
                        ? t(':field (ascending)', { field: col.label })
                        : t(':field (descending)', { field: col.label }),
            })),
        );
    const currentSort = sortOptions.find(
        (option) =>
            option.value ===
            `${sortKey}:${sortDirection === 'desc' ? 'desc' : 'asc'}`,
    );

    const handleSort = (key: string) => {
        if (onSort) {
            onSort(key);
        }
    };

    const getSortIcon = (key: string) => {
        if (sortKey !== key)
            return <ArrowUpDown className="ml-1 inline h-4 w-4" />;
        return sortDirection === 'asc' ? (
            <ArrowUp className="ml-1 inline h-4 w-4" />
        ) : (
            <ArrowDown className="ml-1 inline h-4 w-4" />
        );
    };

    const renderCell = (col: Column<T>, item: T) =>
        col.render
            ? col.render(item)
            : ((item as Record<string, unknown>)[col.key]?.toString() ?? '');

    const table = (
        <div
            className={
                hasCards
                    ? 'hidden overflow-x-auto rounded-md border @2xl:block'
                    : 'overflow-x-auto rounded-md border'
            }
        >
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b bg-muted/50">
                        {columns.map((col) => (
                            <th
                                key={col.key}
                                className="px-4 py-3 text-left font-medium"
                            >
                                {col.sortable ? (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="-ml-3 h-8"
                                        onClick={() => handleSort(col.key)}
                                    >
                                        {col.label}
                                        {getSortIcon(col.key)}
                                    </Button>
                                ) : (
                                    col.label
                                )}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {data.length === 0 ? (
                        <tr>
                            <td
                                colSpan={columns.length}
                                className="px-4 py-8 text-center text-muted-foreground"
                            >
                                {resolvedEmptyMessage}
                            </td>
                        </tr>
                    ) : (
                        data.map((item) => (
                            <tr
                                key={item.id}
                                className="border-b last:border-0 hover:bg-muted/50"
                            >
                                {columns.map((col) => (
                                    <td key={col.key} className="px-4 py-3">
                                        {renderCell(col, item)}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );

    if (!hasCards) {
        return table;
    }

    return (
        <div className="@container">
            <div className="space-y-3 @2xl:hidden">
                {onSort && sortOptions.length > 0 && (
                    <div className="flex items-center gap-2 text-sm">
                        <span className="shrink-0 text-muted-foreground">
                            {t('Sort by')}
                        </span>
                        <Select
                            value={currentSort?.value}
                            onValueChange={(value) => {
                                const [key, direction] = value.split(':');
                                onSort(key, direction as SortDirection);
                            }}
                        >
                            <SelectTrigger
                                className="min-w-0 flex-1"
                                aria-label={t('Sort by')}
                            >
                                <SelectValue placeholder={t('Sort by')}>
                                    {currentSort?.label}
                                </SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                {sortOptions.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

                {data.length === 0 ? (
                    <p className="rounded-md border px-4 py-8 text-center text-sm text-muted-foreground">
                        {resolvedEmptyMessage}
                    </p>
                ) : (
                    <ul data-slot="data-table-cards" className="space-y-2">
                        {data.map((item) => (
                            <li
                                key={item.id}
                                className="space-y-2 rounded-md border p-3 text-sm"
                            >
                                {titleColumns.map((col) => (
                                    <div
                                        key={col.key}
                                        className="text-base break-words"
                                    >
                                        {renderCell(col, item)}
                                    </div>
                                ))}
                                {detailColumns.length > 0 && (
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                                        {detailColumns.map((col) => (
                                            <div
                                                key={col.key}
                                                className="contents"
                                            >
                                                <dt className="text-muted-foreground">
                                                    {col.label}
                                                </dt>
                                                <dd className="min-w-0 break-words">
                                                    {renderCell(col, item)}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {table}
        </div>
    );
}
