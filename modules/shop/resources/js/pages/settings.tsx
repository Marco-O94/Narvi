import { Head, useForm } from '@inertiajs/react';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { typed } from '@/pages/modules/shop/amounts';

type Settings = {
    currency: string;
    price_days: number;
    /** Null for no limit. */
    price_limit: number | null;
    timezone: string;
};

const address = '/admin/shop/settings';

export default function ShopSettings({
    settings,
    hasPrices,
}: {
    settings: Settings;
    /** The currency stays then. */
    hasPrices: boolean;
}) {
    const form = useForm({
        currency: settings.currency,
        price_days: String(settings.price_days),
        price_limit: String(settings.price_limit ?? ''),
        timezone: settings.timezone,
    });
    const names = new Intl.DisplayNames('en', { type: 'currency' });

    const save = () => {
        form.transform((data) => ({
            ...data,
            price_days: typed(data.price_days, 0),
            price_limit: typed(data.price_limit, 0),
        }));
        form.put(address, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Shop settings" />

            <Page>
                <PageHeader
                    title="Shop settings"
                    description="What holds for every product."
                    actions={
                        <Button form="shop" disabled={form.processing}>
                            Save
                        </Button>
                    }
                />

                <SaveErrors errors={form.errors as Record<string, string>} />

                <form
                    id="shop"
                    noValidate
                    className="max-w-3xl"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SectionCard title="Prices">
                        <div className="space-y-5">
                            <FieldRow
                                id="currency"
                                label="Currency"
                                hint={
                                    hasPrices
                                        ? 'There are prices in it already, so it stays.'
                                        : 'That of every price. It stays once a product has a price.'
                                }
                                error={form.errors.currency}
                            >
                                {(control) => (
                                    <Select
                                        value={form.data.currency}
                                        disabled={hasPrices}
                                        onValueChange={(currency) =>
                                            form.setData('currency', currency)
                                        }
                                    >
                                        <SelectTrigger
                                            {...control}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {[
                                                ...new Set([
                                                    settings.currency,
                                                    ...Intl.supportedValuesOf(
                                                        'currency',
                                                    ),
                                                ]),
                                            ].map((code) => (
                                                <SelectItem
                                                    key={code}
                                                    value={code}
                                                >
                                                    {code}, {names.of(code)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                            <FieldRow
                                id="price_days"
                                label="Days of the lowest price"
                                hint="A reduction is shown from the lowest price of this many days before it. In the European Union they are at least 30, and some countries have other rules for goods that go off or for new products: check those of yours."
                                error={form.errors.price_days}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        inputMode="numeric"
                                        value={form.data.price_days}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'price_days',
                                                target.value,
                                            )
                                        }
                                    />
                                )}
                            </FieldRow>
                            <FieldRow
                                id="price_limit"
                                label="Largest change by an AI agent, in percent"
                                hint="A larger one, up or down, waits until an administrator confirms it. With 0 every change waits, and empty none does."
                                error={form.errors.price_limit}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        inputMode="numeric"
                                        value={form.data.price_limit}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'price_limit',
                                                target.value,
                                            )
                                        }
                                    />
                                )}
                            </FieldRow>
                            <FieldRow
                                id="timezone"
                                label="Time zone"
                                hint="Where the shop is. It decides which day visitors read as the last one of a reduction."
                                error={form.errors.timezone}
                            >
                                {(control) => (
                                    <Select
                                        value={form.data.timezone}
                                        onValueChange={(timezone) =>
                                            form.setData('timezone', timezone)
                                        }
                                    >
                                        <SelectTrigger
                                            {...control}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {[
                                                ...new Set([
                                                    settings.timezone,
                                                    'UTC',
                                                    ...Intl.supportedValuesOf(
                                                        'timeZone',
                                                    ),
                                                ]),
                                            ].map((zone) => (
                                                <SelectItem
                                                    key={zone}
                                                    value={zone}
                                                >
                                                    {zone}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                        </div>
                    </SectionCard>
                </form>
            </Page>
        </>
    );
}

ShopSettings.layout = {
    breadcrumbs: [{ title: 'Shop settings', href: address }],
};
