import { Head, Link } from '@inertiajs/react';
import { Info, Tag } from 'lucide-react';
import { FieldRow } from '@/components/field-row';
import { Columns, Page, PageHeader } from '@/components/page';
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
import { useForm } from '@/hooks/use-form';
import { typed } from '@/pages/modules/shop/amounts';
import { textLink } from '@/pages/modules/shop/product-parts';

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
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns aside={<Consequences {...form.data} />}>
                        <SectionCard icon={Tag} title="Prices">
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
                                                form.setData(
                                                    'currency',
                                                    currency,
                                                )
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
                                                form.setData(
                                                    'timezone',
                                                    timezone,
                                                )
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
                    </Columns>
                </form>
            </Page>
        </>
    );
}

/** What follows from the fields, as they are typed. */
function Consequences({
    price_days,
    price_limit,
}: {
    price_days: string;
    price_limit: string;
}) {
    const days = typed(price_days, 0);
    const limit = typed(price_limit, 0);

    return (
        <SectionCard icon={Info} title="What it does">
            <ul className="space-y-3 text-sm/6 text-muted-foreground">
                {typeof days === 'number' && (
                    <li>
                        A reduction names the lowest price of the {days} days
                        before it.
                    </li>
                )}
                {typeof limit !== 'string' && (
                    <li>
                        {limit === null
                            ? 'No price of an AI agent waits because of how much it changes.'
                            : limit === 0
                              ? 'Every price of an AI agent waits for an administrator.'
                              : `100.00 can become from ${Math.max(0, 100 - limit)}.00 to ${100 + limit}.00 by an AI agent. Beyond that it waits for an administrator.`}
                    </li>
                )}
                <li>
                    The country, the pages and the rules of the sale are under{' '}
                    <Link href="/admin/shop/selling" className={textLink}>
                        Selling
                    </Link>
                    .
                </li>
            </ul>
        </SectionCard>
    );
}

ShopSettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: address }],
};
