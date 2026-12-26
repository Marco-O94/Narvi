import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { CardGrid, Page, PageHeader } from '@/components/page';
import { SectionNav } from '@/components/section-nav';
import { msg, t } from '@/lib/t';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as tokensIndex } from '@/routes/tokens';

const sections = [
    { id: 'settings/profile', title: msg('Profile'), href: edit() },
    { id: 'settings/security', title: msg('Security'), href: editSecurity() },
    {
        id: 'settings/appearance',
        title: msg('Appearance'),
        href: editAppearance(),
    },
    { id: 'settings/tokens', title: msg('Access tokens'), href: tokensIndex() },
];

/** The pages of the account. The others under settings/ are of the administration, and write their own header. */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { component } = usePage();

    if (!sections.some(({ id }) => id === component)) {
        return children;
    }

    return (
        <Page>
            <PageHeader title={t('Your account')} />
            <SectionNav
                label={t('Your account')}
                items={sections.map((section) => ({
                    ...section,
                    title: t(section.title),
                }))}
                value={component}
            />
            <CardGrid>{children}</CardGrid>
        </Page>
    );
}
