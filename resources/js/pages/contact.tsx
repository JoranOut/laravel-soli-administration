import { Head } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { PageBanner } from '@/components/page-banner';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';

type ContactPerson = {
    id: number;
    volledige_naam: string;
    functie: string | null;
    email: string | null;
};

type Props = {
    bestuur: ContactPerson[];
    contactpersonen: ContactPerson[];
};

export default function Contact({ bestuur, contactpersonen }: Props) {
    const { t } = useTranslation();

    return (
        <AppLayout breadcrumbs={[{ title: t('Contact'), href: '/contact' }]}>
            <Head title={t('Contact')} />
            <div className="space-y-6 p-4">
                <PageBanner eyebrow={t('Platform')} title={t('Contact')} />

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Mail className="h-4 w-4" />
                            {t('Membership administration')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="mb-2 text-muted-foreground">
                            {t(
                                'For questions about your membership, contributions, or personal data, please contact the membership administration.',
                            )}
                        </p>
                        <a
                            href="mailto:ledenadministratie@soli.nl"
                            className="font-medium underline"
                        >
                            ledenadministratie@soli.nl
                        </a>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Board members')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {bestuur.length > 0 ? (
                            <div className="space-y-3">
                                {bestuur.map((member) => (
                                    <div
                                        key={member.id}
                                        className="flex items-center justify-between rounded-md border p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {member.functie && (
                                                    <>{member.functie} — </>
                                                )}
                                                <span className="text-sm text-muted-foreground">
                                                    {member.volledige_naam}
                                                </span>
                                            </p>
                                            {member.email && (
                                                <a
                                                    href={`mailto:${member.email}`}
                                                    className="text-sm text-muted-foreground underline"
                                                >
                                                    {member.email}
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('No board members found.')}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Contact persons')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {contactpersonen.length > 0 ? (
                            <div className="space-y-3">
                                {contactpersonen.map((person) => (
                                    <div
                                        key={person.id}
                                        className="flex items-center justify-between rounded-md border p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {person.functie && (
                                                    <>{person.functie} — </>
                                                )}
                                                <span className="text-sm text-muted-foreground">
                                                    {person.volledige_naam}
                                                </span>
                                            </p>
                                            {person.email && (
                                                <a
                                                    href={`mailto:${person.email}`}
                                                    className="text-sm text-muted-foreground underline"
                                                >
                                                    {person.email}
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('No contact persons found.')}
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
