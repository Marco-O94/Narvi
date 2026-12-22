import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { Page, PageHeader } from '@/components/page';
import { SectionNav } from '@/components/section-nav';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as tokensIndex } from '@/routes/tokens';

const sections = [
    { id: 'settings/profile', title: 'Profile', href: edit() },
    { id: 'settings/security', title: 'Security', href: editSecurity() },
    { id: 'settings/appearance', title: 'Appearance', href: editAppearance() },
    { id: 'settings/tokens', title: 'Tokens', href: tokensIndex() },
];

/** The pages of the account. The others under settings/ are of the administration, and write their own header. */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { component } = usePage();

    if (!sections.some(({ id }) => id === component)) {
        return children;
    }

    return (
        <Page>
            <PageHeader title="Your account" />
            <SectionNav
                label="Your account"
                items={sections}
                value={component}
            />
            <div className="max-w-2xl space-y-6">{children}</div>
        </Page>
    );
}
