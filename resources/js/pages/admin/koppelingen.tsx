import { Head, router } from '@inertiajs/react';
import { UserRoundX, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { AccentSection } from '@/components/accent-section';
import { PageBanner } from '@/components/page-banner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableFrame,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import type { Translate } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type UnlinkedUser = {
    id: number;
    name: string;
    email: string;
};

type UnlinkedRelatie = {
    id: number;
    relatie_nummer: number;
    voornaam: string;
    tussenvoegsel: string | null;
    achternaam: string;
    volledige_naam: string;
};

type Props = {
    unlinkedUsers: UnlinkedUser[];
    unlinkedRelaties: UnlinkedRelatie[];
};

function UserRow({
    user,
    relaties,
    t,
}: {
    user: UnlinkedUser;
    relaties: UnlinkedRelatie[];
    t: Translate;
}) {
    const [selectedRelatieId, setSelectedRelatieId] = useState<string>('');

    const [deleting, setDeleting] = useState(false);

    function link() {
        if (!selectedRelatieId) return;
        router.post(
            '/admin/koppelingen',
            { user_id: user.id, relatie_id: Number(selectedRelatieId) },
            { preserveScroll: true },
        );
    }

    function deleteUser() {
        setDeleting(true);
        router.delete(`/admin/koppelingen/users/${user.id}`, {
            preserveScroll: true,
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <TableRow>
            <TableCell className="py-2">{user.name}</TableCell>
            <TableCell className="py-2 text-muted-foreground">
                {user.email}
            </TableCell>
            <TableCell className="py-2">
                <div className="flex items-center gap-2">
                    <Select
                        value={selectedRelatieId}
                        onValueChange={setSelectedRelatieId}
                    >
                        <SelectTrigger className="w-[200px]">
                            <SelectValue placeholder={t('Select relation')} />
                        </SelectTrigger>
                        <SelectContent>
                            {relaties.map((r) => (
                                <SelectItem key={r.id} value={String(r.id)}>
                                    {r.volledige_naam} (#{r.relatie_nummer})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button
                        size="sm"
                        onClick={link}
                        disabled={!selectedRelatieId}
                    >
                        {t('Link')}
                    </Button>
                    <Dialog>
                        <DialogTrigger asChild>
                            <Button size="sm" variant="destructive">
                                {t('Delete')}
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>
                                {t('Delete user account')}
                            </DialogTitle>
                            <DialogDescription>
                                {t(
                                    'Are you sure you want to delete the account for :name?',
                                    { name: user.name },
                                )}
                            </DialogDescription>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={deleting}
                                    onClick={deleteUser}
                                >
                                    {t('Delete')}
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </div>
            </TableCell>
        </TableRow>
    );
}

function RelatieRow({
    relatie,
    users,
    t,
}: {
    relatie: UnlinkedRelatie;
    users: UnlinkedUser[];
    t: Translate;
}) {
    const [selectedUserId, setSelectedUserId] = useState<string>('');

    function link() {
        if (!selectedUserId) return;
        router.post(
            '/admin/koppelingen',
            { user_id: Number(selectedUserId), relatie_id: relatie.id },
            { preserveScroll: true },
        );
    }

    return (
        <TableRow>
            <TableCell className="py-2">{relatie.relatie_nummer}</TableCell>
            <TableCell className="py-2">{relatie.volledige_naam}</TableCell>
            <TableCell className="py-2">
                <div className="flex items-center gap-2">
                    <Select
                        value={selectedUserId}
                        onValueChange={setSelectedUserId}
                    >
                        <SelectTrigger className="w-[200px]">
                            <SelectValue placeholder={t('Select user')} />
                        </SelectTrigger>
                        <SelectContent>
                            {users.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.name} ({u.email})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button size="sm" onClick={link} disabled={!selectedUserId}>
                        {t('Link')}
                    </Button>
                </div>
            </TableCell>
        </TableRow>
    );
}

export default function Koppelingen({
    unlinkedUsers,
    unlinkedRelaties,
}: Props) {
    const { t } = useTranslation();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('User-relation links'),
            href: '/admin/koppelingen',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('User-relation links')} />

            <div className="space-y-10 p-4">
                <PageBanner
                    eyebrow={t('Access')}
                    title={t('User-relation links')}
                />

                <AccentSection
                    icon={UserRoundX}
                    title={t('Users without a relation')}
                    description={t(
                        'These users do not have a linked relation record',
                    )}
                >
                    <div>
                        {unlinkedUsers.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No unlinked users found.')}
                            </p>
                        ) : (
                            <TableFrame>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Name')}</TableHead>
                                            <TableHead>{t('E-mail')}</TableHead>
                                            <TableHead>
                                                {t('Actions')}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {unlinkedUsers.map((user) => (
                                            <UserRow
                                                key={user.id}
                                                user={user}
                                                relaties={unlinkedRelaties}
                                                t={t}
                                            />
                                        ))}
                                    </TableBody>
                                </Table>
                            </TableFrame>
                        )}
                    </div>
                </AccentSection>

                <AccentSection
                    icon={UsersRound}
                    title={t('Relations without a user')}
                    description={t(
                        'These active relations do not have a linked user account',
                    )}
                >
                    <div>
                        {unlinkedRelaties.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No unlinked relations found.')}
                            </p>
                        ) : (
                            <TableFrame>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('No.')}</TableHead>
                                            <TableHead>{t('Name')}</TableHead>
                                            <TableHead>
                                                {t('Link to user')}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {unlinkedRelaties.map((relatie) => (
                                            <RelatieRow
                                                key={relatie.id}
                                                relatie={relatie}
                                                users={unlinkedUsers}
                                                t={t}
                                            />
                                        ))}
                                    </TableBody>
                                </Table>
                            </TableFrame>
                        )}
                    </div>
                </AccentSection>
            </div>
        </AppLayout>
    );
}
