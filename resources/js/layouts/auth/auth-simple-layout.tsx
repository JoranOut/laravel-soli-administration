import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import type { AuthLayoutProps } from '@/types';
import { home } from '@/routes';

export default function AuthSimpleLayout({
    children,
    title,
    description,
    illustration,
}: AuthLayoutProps) {
    return (
        <div className="relative isolate flex min-h-svh flex-col items-center justify-center gap-6 overflow-hidden bg-background p-6 md:p-10">
            {illustration && (
                // invert + hue-rotate turns the white background black in dark
                // mode while keeping the colours of the drawing itself.
                <img
                    src={illustration}
                    alt=""
                    aria-hidden="true"
                    draggable={false}
                    className="pointer-events-none absolute top-1/2 left-1/2 -z-10 h-[min(75svh,600px)] w-auto max-w-none -translate-x-1/2 -translate-y-1/2 [mask-image:radial-gradient(ellipse_at_center,black_60%,transparent_80%)] opacity-80 select-none dark:opacity-40 dark:hue-rotate-180 dark:invert"
                />
            )}
            <div
                className={cn(
                    'w-full max-w-sm',
                    illustration &&
                        'rounded-xl bg-background/85 p-6 shadow-lg ring-1 ring-border/60 backdrop-blur-sm md:p-8',
                )}
            >
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <div className="mb-1 flex h-24 w-24 items-center justify-center rounded-md">
                                <AppLogoIcon className="size-24" />
                            </div>
                            <span className="sr-only">{title}</span>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            {description && (
                                <p className="text-center text-sm text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
