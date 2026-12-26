import { Head, usePage } from '@inertiajs/react';
import { Languages, SunMoon } from 'lucide-react';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import AppearanceTabs from '@/components/appearance-tabs';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/t';
import { edit } from '@/routes/profile';

export default function Appearance({
    languages,
}: {
    /** Those of the panel, by tag, each in its own words. */
    languages: Record<string, string>;
}) {
    const { language } = usePage().props.auth.user;

    return (
        <>
            <Head title={t('Appearance')} />

            <SectionCard
                icon={SunMoon}
                title={t('Theme')}
                description={t(
                    'Applies to this browser. System follows the setting of your device.',
                )}
            >
                <AppearanceTabs />
            </SectionCard>

            {/* The server answers with a full load: the words of the panel are loaded once. */}
            <Form {...AppearanceController.update.form()}>
                {({ processing, errors }) => (
                    <SectionCard
                        icon={Languages}
                        title={t('Language')}
                        description={t(
                            'The language of the admin panel, for your account in every browser. The site and its emails keep their own.',
                        )}
                        footer={
                            <Button disabled={processing}>{t('Save')}</Button>
                        }
                    >
                        <fieldset className="grid gap-3">
                            <legend className="sr-only">{t('Language')}</legend>
                            {Object.entries({
                                '': t('Browser language'),
                                ...languages,
                            }).map(([tag, name]) => (
                                <label
                                    key={tag}
                                    lang={tag || undefined}
                                    className="flex items-center gap-2 text-sm/5"
                                >
                                    <input
                                        type="radio"
                                        name="language"
                                        value={tag}
                                        defaultChecked={
                                            (language ?? '') === tag
                                        }
                                        className="size-4 accent-foreground"
                                    />
                                    {name}
                                </label>
                            ))}
                        </fieldset>
                        <InputError message={errors.language} />
                    </SectionCard>
                )}
            </Form>
        </>
    );
}

Appearance.layout = () => ({
    breadcrumbs: [
        {
            title: t('Your account'),
            href: edit(),
        },
    ],
});
