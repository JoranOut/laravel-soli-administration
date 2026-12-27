import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Mail,
    Pencil,
    ShieldCheck,
    Trash,
    Users,
} from 'lucide-react';
import { useState } from 'react';

import { AccentSection } from '@/components/accent-section';
import { CopyEmailsDialog } from '@/components/admin/copy-emails-dialog';
import { RelatieLink } from '@/components/admin/relatie-link';
import InputError from '@/components/input-error';
import {
    PageBanner,
    bannerBadgeClass,
    bannerBadgeFilledClass,
} from '@/components/page-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ONDERDEEL_TYPES } from '@/constants/onderdeel';
import { usePermissions } from '@/hooks/use-permissions';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { Onderdeel } from '@/types/admin';

type Props = {
    onderdeel: Omit<Onderdeel, 'created_at' | 'updated_at' | 'pivot'> & {
        relaties?: Array<{
            id: number;
            volledige_naam: string;
            emails?: Array<{ email: string }>;
            pivot?: { functie: string | null };
            types?: Array<{ id: number; naam: string }>;
        }>;
    };
    instrumentsByRelatie: Record<number, string[]>;
};

export default function OnderdeelShow({
    onderdeel,
    instrumentsByRelatie,
}: Props) {
    const { t } = useTranslation();
    const { can } = usePermissions();
    const [editOpen, setEditOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [emailDialogOpen, setEmailDialogOpen] = useState(false);

    const { data, setData, put, processing, errors } = useForm({
        naam: onderdeel.naam,
        afkorting: onderdeel.afkorting ?? '',
        type: onderdeel.type,
        beschrijving: onderdeel.beschrijving ?? '',
        actief: onderdeel.actief,
        beheerd_in_admin: onderdeel.beheerd_in_admin,
    });

    const handleEditSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/admin/onderdelen/${onderdeel.id}`, {
            onSuccess: () => setEditOpen(false),
        });
    };

    const handleDelete = () => {
        setDeleting(true);
        router.delete(`/admin/onderdelen/${onderdeel.id}`, {
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('Sections'), href: '/admin/onderdelen' },
                {
                    title: onderdeel.naam,
                    href: `/admin/onderdelen/${onderdeel.id}`,
                },
            ]}
        >
            <Head title={onderdeel.naam} />
            <div className="space-y-6 p-4">
                <PageBanner
                    eyebrow={
                        <Link
                            href="/admin/onderdelen"
                            className="inline-flex items-center gap-1 hover:underline"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            {t('Sections')}
                        </Link>
                    }
                    title={
                        <>
                            {onderdeel.naam}
                            {onderdeel.afkorting && (
                                <span className="ml-2 text-lg font-normal text-soli-on-dark/70">
                                    ({onderdeel.afkorting})
                                </span>
                            )}
                        </>
                    }
                    description={onderdeel.beschrijving}
                >
                    <Badge variant="outline" className={bannerBadgeClass}>
                        {t(onderdeel.type)}
                    </Badge>
                    <Badge
                        variant="outline"
                        className={
                            onderdeel.actief
                                ? bannerBadgeFilledClass
                                : bannerBadgeClass
                        }
                    >
                        {onderdeel.actief ? t('Active') : t('Inactive')}
                    </Badge>
                    {onderdeel.beheerd_in_admin && (
                        <Badge variant="outline" className={bannerBadgeClass}>
                            <ShieldCheck className="mr-1 h-3 w-3" />
                            {t('Admin-managed')}
                        </Badge>
                    )}
                    {can('onderdelen.edit') && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setEditOpen(true)}
                        >
                            <Pencil className="mr-2 h-4 w-4" />
                            {t('Edit')}
                        </Button>
                    )}
                    {can('onderdelen.delete') && (
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() => setDeleteOpen(true)}
                        >
                            <Trash className="mr-2 h-4 w-4" />
                            {t('Delete')}
                        </Button>
                    )}
                </PageBanner>

                {/* Edit dialog */}
                <Dialog open={editOpen} onOpenChange={setEditOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('Edit section')}</DialogTitle>
                        </DialogHeader>
                        <form onSubmit={handleEditSubmit} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="edit-naam">{t('Name')}</Label>
                                <Input
                                    id="edit-naam"
                                    value={data.naam}
                                    onChange={(e) =>
                                        setData('naam', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={errors.naam} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="edit-afkorting">
                                    {t('Abbreviation')}
                                </Label>
                                <Input
                                    id="edit-afkorting"
                                    value={data.afkorting}
                                    onChange={(e) =>
                                        setData('afkorting', e.target.value)
                                    }
                                    maxLength={10}
                                />
                                <InputError message={errors.afkorting} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="edit-type">{t('Type')}</Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(v) =>
                                        setData('type', v as typeof data.type)
                                    }
                                >
                                    <SelectTrigger id="edit-type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ONDERDEEL_TYPES.map((tp) => (
                                            <SelectItem key={tp} value={tp}>
                                                {t(tp)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.type} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="edit-beschrijving">
                                    {t('Description')}
                                </Label>
                                <Input
                                    id="edit-beschrijving"
                                    value={data.beschrijving}
                                    onChange={(e) =>
                                        setData('beschrijving', e.target.value)
                                    }
                                />
                                <InputError message={errors.beschrijving} />
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="edit-actief"
                                    checked={data.actief}
                                    onCheckedChange={(checked) =>
                                        setData('actief', !!checked)
                                    }
                                />
                                <label
                                    htmlFor="edit-actief"
                                    className="text-sm"
                                >
                                    {t('Active')}
                                </label>
                            </div>
                            <div className="space-y-1">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="edit-beheerd-in-admin"
                                        checked={data.beheerd_in_admin}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'beheerd_in_admin',
                                                !!checked,
                                            )
                                        }
                                    />
                                    <label
                                        htmlFor="edit-beheerd-in-admin"
                                        className="text-sm"
                                    >
                                        {t('Admin-managed')}
                                    </label>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        'When enabled, member assignments to this section will not be removed by the SAD sync.',
                                    )}
                                </p>
                            </div>
                            <Button type="submit" disabled={processing}>
                                {t('Save')}
                            </Button>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Delete confirmation dialog */}
                <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('Delete section')}</DialogTitle>
                            <DialogDescription>
                                {t('Are you sure you want to delete :name?', {
                                    name: onderdeel.naam,
                                })}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button variant="secondary">
                                    {t('Cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                variant="destructive"
                                disabled={deleting}
                                onClick={handleDelete}
                            >
                                {t('Delete')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                <CopyEmailsDialog
                    open={emailDialogOpen}
                    onOpenChange={setEmailDialogOpen}
                    relaties={onderdeel.relaties ?? []}
                />

                <AccentSection
                    icon={Users}
                    title={`${t('Members')} (${onderdeel.relaties?.length ?? 0})`}
                >
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setEmailDialogOpen(true)}
                    >
                        <Mail className="mr-2 h-4 w-4" />
                        {t('Copy emails')}
                    </Button>
                    <div>
                        {onderdeel.relaties && onderdeel.relaties.length > 0 ? (
                            <div className="space-y-2">
                                {onderdeel.relaties.map((relatie) => {
                                    const instruments =
                                        instrumentsByRelatie[relatie.id] ?? [];
                                    return (
                                        <div
                                            key={relatie.id}
                                            className="flex items-center justify-between rounded-md border border-soli-line bg-background p-3 even:bg-soli-cream/60"
                                        >
                                            <div className="flex items-center gap-2">
                                                <RelatieLink
                                                    relatieId={relatie.id}
                                                    className="font-medium"
                                                >
                                                    {relatie.volledige_naam}
                                                </RelatieLink>
                                                {relatie.types?.map((type) => (
                                                    <Badge
                                                        key={type.id}
                                                        variant="outline"
                                                        className="border-soli-line font-normal text-muted-foreground"
                                                    >
                                                        {type.naam}
                                                    </Badge>
                                                ))}
                                                {relatie.pivot?.functie && (
                                                    <Badge variant="secondary">
                                                        {relatie.pivot.functie}
                                                    </Badge>
                                                )}
                                                {instruments.map((soort) => (
                                                    <Badge
                                                        key={soort}
                                                        variant="outline"
                                                        className="border-soli-line font-normal text-muted-foreground"
                                                    >
                                                        {soort}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('No members.')}
                            </p>
                        )}
                    </div>
                </AccentSection>
            </div>
        </AppLayout>
    );
}
