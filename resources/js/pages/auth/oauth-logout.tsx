import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    redirectUri: string | null;
};

export default function OAuthLogout({ redirectUri }: Props) {
    const { t } = useTranslation();
    const { post, processing } = useForm({ redirect_uri: redirectUri ?? '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/oauth/logout');
    };

    return (
        <AuthLayout
            title={t('Log out of Soli?')}
            description={t(
                'A Soli website asked to log you out. This logs you out of your Soli account.',
            )}
        >
            <Head title={t('Log out')} />

            <div className="flex gap-3">
                <form onSubmit={submit} className="flex-1">
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={processing}
                        data-test="confirm-logout-button"
                    >
                        {t('Log out')}
                    </Button>
                </form>

                <Button variant="outline" className="flex-1" asChild>
                    <a href={redirectUri ?? '/'}>{t('Cancel')}</a>
                </Button>
            </div>
        </AuthLayout>
    );
}
