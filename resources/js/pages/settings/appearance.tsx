import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import { SectionCard } from '@/components/section-card';
import { edit } from '@/routes/profile';

export default function Appearance() {
    return (
        <>
            <Head title="Appearance" />

            <SectionCard
                title="Theme"
                description="Applies to this browser. System follows the setting of your device."
            >
                <AppearanceTabs />
            </SectionCard>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Your account',
            href: edit(),
        },
    ],
};
