import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronDown, Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { ImageDialog, ImageInput } from '@/components/blocks/image-input';
import { CheckboxField } from '@/components/checkbox-field';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { languageName } from '@/lib/language';
import { typed, written } from '@/pages/modules/shop/amounts';

type Texts = {
    slug: string;
    title: string;
    description: string | null;
    warnings: string | null;
    title_by_ai: boolean;
    description_by_ai: boolean;
};

type StoredVariant = {
    sku: string;
    options: string[];
    gtin: string | null;
    mpn: string | null;
    picture: string | null;
    stock: number;
    when_sold_out: string;
    available_on: string | null;
    measure: number | null;
    measure_unit: string | null;
};

export type StoredProduct = Texts & {
    id: number;
    code: string;
    status: 'draft' | 'published';
    /** That of its page, once it is published. */
    path: string;
    brand: string | null;
    condition: string;
    category: string | null;
    options: { name: string; kind: string | null }[];
    details: Record<string, string>;
    pictures: { src: string; alt: string | null }[];
    vat_rate: number | null;
    manufacturer: string | null;
    responsible_person: string | null;
    /** Whether a buyer can send it back. */
    withdrawal: boolean;
    translations: Record<string, Texts & { words: Record<string, string> }>;
    variants: StoredVariant[];
    /** Why sales channels may refuse a picture. */
    picture_problems: { src: string; rule: string; message: string }[];
    revision: number;
};

export type ProductProps = {
    /** Null for a new one. */
    product: StoredProduct | null;
    categories: { slug: string; name: string }[];
    /** That of the site, and the others that it has. */
    language: string;
    languages: string[];
};

const address = '/admin/shop/products';

const details = {
    color: 'Colour',
    size: 'Size',
    material: 'Material',
    pattern: 'Pattern',
    gender: 'For',
    age_group: 'Age',
};

const choices: Record<string, [string, string][]> = {
    gender: [
        ['female', 'Women'],
        ['male', 'Men'],
        ['unisex', 'Everybody'],
    ],
    age_group: [
        ['adult', 'Adults'],
        ['kids', 'Children'],
        ['toddler', 'Toddlers, 1 to 5 years'],
        ['infant', 'Infants, 3 to 12 months'],
        ['newborn', 'Newborns, up to 3 months'],
    ],
};

const kinds: [string, string][] = [
    ['size', 'A size'],
    ['color', 'A colour'],
    ['material', 'A material'],
    ['pattern', 'A pattern'],
];

const units: [string, string][] = [
    ['mg', 'mg'],
    ['g', 'g'],
    ['kg', 'kg'],
    ['ml', 'ml'],
    ['cl', 'cl'],
    ['l', 'l'],
    ['cm', 'cm'],
    ['m', 'm'],
    ['sqcm', 'cm²'],
    ['sqm', 'm²'],
    ['piece', 'pieces'],
];

/** A row of the form: a new one has no code yet that could name it. */
let made = 0;
const keyed = <Row extends object>(row: Row) => ({ ...row, key: ++made });

const fields = (variant?: StoredVariant) =>
    keyed({
        isStored: variant !== undefined,
        sku: variant?.sku ?? '',
        options: variant?.options ?? [],
        gtin: variant?.gtin ?? '',
        mpn: variant?.mpn ?? '',
        picture: variant?.picture ?? '',
        stock: String(variant?.stock ?? 0),
        /** What it was when the page was opened: null for a new variant. */
        stock_was: variant?.stock ?? null,
        when_sold_out: variant?.when_sold_out ?? 'stop',
        available_on: variant?.available_on ?? '',
        measure: String(variant?.measure ?? ''),
        measure_unit: variant?.measure_unit ?? '',
    });

type VariantFields = ReturnType<typeof fields>;

const texts = (texts?: Texts & { words?: Record<string, string> }) => ({
    title: texts?.title ?? '',
    slug: texts?.slug ?? '',
    description: texts?.description ?? '',
    warnings: texts?.warnings ?? '',
    words: { ...texts?.words },
    title_by_ai: texts?.title_by_ai ?? false,
    description_by_ai: texts?.description_by_ai ?? false,
});

const withoutKey = <Row extends { key: number }>(
    row: Row,
): Omit<Row, 'key'> => {
    const { key: _, ...sent } = row;

    return sent;
};

export default function Product(props: ProductProps) {
    // What was open when it was saved last. Not the prop: a refused save brings the product as it is now, and what is typed is based on the old one.
    const [open, setOpen] = useState({ count: 0, product: props.product });

    return (
        <Editor
            key={open.count}
            {...props}
            product={open.product}
            now={props.product}
            onSaved={(product) => setOpen({ count: open.count + 1, product })}
        />
    );
}

function Editor({
    product,
    now,
    categories,
    language,
    languages,
    onSaved,
}: ProductProps & {
    /** As the server gave it last, also with a refused save. */
    now: StoredProduct | null;
    onSaved: (product: StoredProduct) => void;
}) {
    const form = useForm(() => {
        const { words: _, ...own } = texts(product ?? undefined);

        return {
            ...own,
            code: product?.code ?? '',
            brand: product?.brand ?? '',
            condition: product?.condition ?? 'new',
            category: product?.category ?? '',
            options: (product?.options ?? []).map(keyed),
            details: { ...product?.details } as Record<string, string>,
            pictures: (product?.pictures ?? []).map((picture) =>
                keyed({ src: picture.src, alt: picture.alt ?? '' }),
            ),
            // 22 and 5.5, not 22.00 and 5.50.
            vat_rate:
                product === null || product.vat_rate === null
                    ? ''
                    : String(Number(written(product.vat_rate, 2))),
            manufacturer: product?.manufacturer ?? '',
            responsible_person: product?.responsible_person ?? '',
            withdrawal: product?.withdrawal ?? true,
            translations: Object.fromEntries(
                languages.map((tag) => [
                    tag,
                    texts(product?.translations[tag]),
                ]),
            ),
            variants: product ? product.variants.map(fields) : [fields()],
        };
    });
    const { data } = form;
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string>;
    const title = product?.title ?? 'New product';
    const isPublic = product?.status === 'published';
    const freeDetails = Object.entries(details).filter(
        ([name]) => !data.options.some(({ kind }) => kind === name),
    );
    // What the other languages have a word for.
    const words = [
        ...new Set(
            [
                ...data.options.map(({ name }) => name),
                ...data.variants.flatMap(({ options }) =>
                    options.slice(0, data.options.length),
                ),
                ...freeDetails
                    .filter(([name]) => !(name in choices))
                    .map(([name]) => data.details[name] ?? ''),
            ].filter(Boolean),
        ),
    ];

    const save = (status: StoredProduct['status']) => {
        form.transform((data) => ({
            ...data,
            status,
            revision: product?.revision,
            vat_rate: typed(data.vat_rate, 2),
            options: data.options.map(withoutKey),
            pictures: data.pictures.map(withoutKey),
            details: Object.fromEntries(
                freeDetails.map(([name]) => [name, data.details[name] || null]),
            ),
            // One whose title was emptied is taken away, and one that nobody began is not there.
            translations: Object.fromEntries(
                Object.entries(data.translations).map(([tag, own]) => [
                    tag,
                    [own.title, own.slug, own.description, own.warnings].every(
                        (text) => text === '',
                    )
                        ? null
                        : own,
                ]),
            ),
            variants: data.variants.map((row, index) => {
                const {
                    isStored: _,
                    stock,
                    stock_was,
                    ...variant
                } = withoutKey(row);
                const wasRefused = `variants.${index}.stock` in errors;
                const sent = typed(stock, 0) ?? 0;

                return {
                    ...variant,
                    options: data.options.map(
                        (_, index) => variant.options[index] ?? '',
                    ),
                    // Only what was changed: an order may have lowered the others since.
                    ...((stock_was === null ||
                        wasRefused ||
                        sent !== stock_was) && {
                        stock: sent,
                        // Whoever was told that it changed has seen the present one.
                        stock_was: wasRefused
                            ? now?.variants.find(({ sku }) => sku === row.sku)
                                  ?.stock
                            : (stock_was ?? undefined),
                    }),
                    measure: typed(variant.measure, 0),
                };
            }),
        }));
        form.submit(
            product === null ? 'post' : 'put',
            product === null ? address : `${address}/${product.id}`,
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const saved = (page.props as unknown as ProductProps)
                        .product;

                    // After the first save the prices are open.
                    if (saved?.variants && 'translations' in saved) {
                        onSaved(saved);
                    }
                },
                // Where it says why.
                onError: () => window.scrollTo({ top: 0 }),
            },
        );
    };

    const field = (
        name: 'title' | 'slug' | 'code' | 'brand' | 'vat_rate',
        label: string,
        hint?: ReactNode,
        input?: Omit<ComponentProps<typeof Input>, 'id' | 'value' | 'onChange'>,
    ) => (
        <Line
            id={name}
            label={label}
            hint={hint}
            error={errors[name]}
            value={data[name]}
            onChange={(value) =>
                form.setData({ ...data, ...rewritten(name, value) })
            }
            {...input}
        />
    );

    const area = (
        name:
            | 'description'
            | 'manufacturer'
            | 'responsible_person'
            | 'warnings',
        label: string,
        hint: ReactNode,
        rows: number,
        maxLength: number,
    ) => (
        <Area
            id={name}
            label={label}
            hint={hint}
            error={errors[name]}
            rows={rows}
            maxLength={maxLength}
            value={data[name]}
            onChange={(value) =>
                form.setData({ ...data, ...rewritten(name, value) })
            }
        />
    );

    return (
        <>
            <Head title={title} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={title}
                    description="Written once, for the site, for search engines and for sales channels. Write only what is true."
                    actions={
                        <>
                            {product && (
                                <>
                                    {/* On a phone the button beside it says the same. */}
                                    <span className="max-sm:hidden">
                                        <StatusBadge
                                            tone={
                                                isPublic
                                                    ? 'positive'
                                                    : 'neutral'
                                            }
                                        >
                                            {isPublic ? 'Published' : 'Draft'}
                                        </StatusBadge>
                                    </span>
                                    <ConfirmDialog
                                        trigger={
                                            <Button
                                                variant="ghost"
                                                className="text-danger hover:bg-danger-soft hover:text-danger"
                                            >
                                                Delete
                                            </Button>
                                        }
                                        title={`Delete ${title}?`}
                                        description="Visitors stop seeing it, and sales channels take a long time to show a product again: for one that is only sold out, set the stock to 0. You can restore it from the list of the deleted ones. Its codes are never used again."
                                        confirmLabel="Delete product"
                                        data={{ revision: product.revision }}
                                        conflictHint="Reload to see it as it is."
                                        form={{
                                            action: `${address}/${product.id}`,
                                            method: 'delete',
                                        }}
                                    />
                                    {isPublic && (
                                        <Button variant="ghost" asChild>
                                            <a
                                                href={product.path}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                View
                                            </a>
                                        </Button>
                                    )}
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={`${address}/${product.id}/prices`}
                                        >
                                            Prices
                                        </Link>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={`${address}/${product.id}/channels`}
                                        >
                                            Channels
                                        </Link>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={() =>
                                            save(
                                                isPublic
                                                    ? 'draft'
                                                    : 'published',
                                            )
                                        }
                                    >
                                        {isPublic ? 'Unpublish' : 'Publish'}
                                    </Button>
                                </>
                            )}
                            <Button form="product" disabled={form.processing}>
                                {isPublic ? 'Save' : 'Save draft'}
                            </Button>
                        </>
                    }
                />

                <SaveErrors errors={errors} />

                <form
                    id="product"
                    noValidate
                    className="max-w-3xl space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save(product?.status ?? 'draft');
                    }}
                >
                    <SectionCard title="What it is">
                        <div className="space-y-5">
                            {field(
                                'title',
                                'Title',
                                'Such as Wool coat, without the size, the colour or the price.',
                                { required: true, maxLength: 150 },
                            )}
                            <ByAi
                                what="title"
                                own={data}
                                onChange={(own) =>
                                    form.setData({ ...data, ...own })
                                }
                            />
                            {area(
                                'description',
                                'Description',
                                'Plain text: what a buyer needs to know.',
                                8,
                                5000,
                            )}
                            <ByAi
                                what="description"
                                own={data}
                                onChange={(own) =>
                                    form.setData({ ...data, ...own })
                                }
                            />
                            <Pair>
                                {field('brand', 'Brand', undefined, {
                                    maxLength: 70,
                                })}
                                <Choice
                                    id="condition"
                                    label="Condition"
                                    error={errors.condition}
                                    value={data.condition}
                                    options={[
                                        ['new', 'New'],
                                        ['refurbished', 'Refurbished'],
                                        ['used', 'Used'],
                                    ]}
                                    onChange={(condition) =>
                                        form.setData('condition', condition)
                                    }
                                />
                                <Choice
                                    id="category"
                                    label="Category"
                                    none="None"
                                    error={errors.category}
                                    value={data.category}
                                    options={categories.map(
                                        ({ slug, name }) => [slug, name],
                                    )}
                                    onChange={(category) =>
                                        form.setData('category', category)
                                    }
                                />
                                {field(
                                    'vat_rate',
                                    'VAT rate, in percent',
                                    'The prices hold it already.',
                                    { inputMode: 'decimal' },
                                )}
                            </Pair>
                        </div>
                    </SectionCard>

                    <Pictures
                        pictures={data.pictures}
                        problems={product?.picture_problems ?? []}
                        errors={errors}
                        onChange={(pictures) =>
                            form.setData('pictures', pictures)
                        }
                    />

                    <SectionCard
                        title="Options"
                        description="What a visitor chooses, such as the size. Leave this empty when there is nothing to choose."
                    >
                        <Rows
                            rows={data.options}
                            max={4}
                            add="Add option"
                            remove={(option) =>
                                `Remove the option ${option.name}`
                            }
                            empty={() => keyed({ name: '', kind: null })}
                            onChange={(options, removed) =>
                                form.setData({
                                    ...data,
                                    options,
                                    variants:
                                        removed === undefined
                                            ? data.variants
                                            : data.variants.map((variant) => ({
                                                  ...variant,
                                                  options:
                                                      variant.options.filter(
                                                          (_, index) =>
                                                              index !== removed,
                                                      ),
                                              })),
                                })
                            }
                        >
                            {(option, index, change) => (
                                <Pair>
                                    <Line
                                        id={`option-${index}`}
                                        label="Name"
                                        error={errors[`options.${index}.name`]}
                                        maxLength={50}
                                        value={option.name}
                                        onChange={(name) => change({ name })}
                                    />
                                    <Choice
                                        id={`kind-${index}`}
                                        label="What it is for sales channels"
                                        none="Something else"
                                        error={errors[`options.${index}.kind`]}
                                        value={option.kind ?? ''}
                                        options={kinds}
                                        onChange={(kind) =>
                                            change({ kind: kind || null })
                                        }
                                    />
                                </Pair>
                            )}
                        </Rows>
                        <InputError message={errors.options} />
                    </SectionCard>

                    <SectionCard
                        title={
                            data.options.length > 0
                                ? 'Variants'
                                : 'Code and stock'
                        }
                        description="The code is what every sales channel and every order knows it by. It never changes, and is never used for anything else."
                    >
                        <Rows
                            rows={data.variants}
                            min={1}
                            max={data.options.length > 0 ? 200 : 1}
                            add="Add variant"
                            remove={(variant) =>
                                `Remove the variant ${variant.sku}`
                            }
                            empty={() => fields()}
                            onChange={(variants) =>
                                form.setData('variants', variants)
                            }
                        >
                            {(variant, index, change) => (
                                <Variant
                                    variant={variant}
                                    index={index}
                                    options={data.options}
                                    problems={product?.picture_problems ?? []}
                                    errors={errors}
                                    change={change}
                                />
                            )}
                        </Rows>
                        <InputError message={errors.variants} />
                    </SectionCard>

                    <SectionCard
                        title="Details"
                        description="What is the same for every variant. Sales channels ask for it for clothes, and visitors look for it."
                    >
                        <Pair>
                            {freeDetails.map(([name, label]) =>
                                name in choices ? (
                                    <Choice
                                        key={name}
                                        id={name}
                                        label={label}
                                        none="Not said"
                                        error={errors[`details.${name}`]}
                                        value={data.details[name] ?? ''}
                                        options={choices[name]}
                                        onChange={(value) =>
                                            form.setData('details', {
                                                ...data.details,
                                                [name]: value,
                                            })
                                        }
                                    />
                                ) : (
                                    <Line
                                        key={name}
                                        id={name}
                                        label={label}
                                        maxLength={100}
                                        error={errors[`details.${name}`]}
                                        value={data.details[name] ?? ''}
                                        onChange={(value) =>
                                            form.setData('details', {
                                                ...data.details,
                                                [name]: value,
                                            })
                                        }
                                    />
                                ),
                            )}
                        </Pair>
                    </SectionCard>

                    <SectionCard
                        title="Safety"
                        description="The European rules on product safety ask for these in an offer to consumers. Check which of them your products need."
                    >
                        <div className="space-y-5">
                            {area(
                                'manufacturer',
                                'Manufacturer',
                                'Name, postal address, and email or website.',
                                3,
                                1000,
                            )}
                            {area(
                                'responsible_person',
                                'Responsible person in the European Union',
                                'The same, when the manufacturer is elsewhere.',
                                3,
                                1000,
                            )}
                            {area(
                                'warnings',
                                'Warnings',
                                'As they are on the product.',
                                3,
                                5000,
                            )}
                        </div>
                    </SectionCard>

                    <SectionCard title="Returns">
                        <CheckboxField
                            label="A buyer can send it back"
                            hint="Consumers have 14 days to withdraw from what they buy at a distance. The law lists the few exceptions, such as goods made to measure or that go off quickly: turn it off only for one of those."
                            checked={data.withdrawal}
                            onChange={(withdrawal) =>
                                form.setData('withdrawal', withdrawal)
                            }
                        />
                    </SectionCard>

                    <SectionCard title="Address and code">
                        <Pair>
                            {field(
                                'slug',
                                'Name in the address',
                                isPublic
                                    ? 'The old address then leads to the new one.'
                                    : 'Such as wool-coat. Leave it empty to make it from the title.',
                                {
                                    maxLength: 150,
                                    autoCapitalize: 'none',
                                    spellCheck: false,
                                },
                            )}
                            {field(
                                'code',
                                'Code of the product',
                                product
                                    ? 'It groups the variants in the sales channels, and never changes.'
                                    : 'It groups the variants in the sales channels, and never changes. Leave it empty to make it from the title.',
                                {
                                    maxLength: 50,
                                    spellCheck: false,
                                    readOnly: product !== null,
                                },
                            )}
                        </Pair>
                    </SectionCard>

                    {languages.map((tag) => (
                        <Translation
                            key={tag}
                            tag={tag}
                            main={language}
                            words={words}
                            own={data.translations[tag]}
                            errors={errors}
                            onChange={(own) =>
                                form.setData('translations', {
                                    ...data.translations,
                                    [tag]: own,
                                })
                            }
                        />
                    ))}
                </form>
            </Page>
        </>
    );
}

function Variant({
    variant,
    index,
    options,
    problems,
    errors,
    change,
}: {
    variant: VariantFields;
    index: number;
    options: { key: number; name: string }[];
    problems: StoredProduct['picture_problems'];
    errors: Record<string, string>;
    change: (values: Partial<VariantFields>) => void;
}) {
    const field = (
        name: 'sku' | 'gtin' | 'mpn' | 'stock' | 'available_on' | 'measure',
        label: string,
        input?: Omit<
            ComponentProps<typeof Line>,
            'id' | 'label' | 'value' | 'onChange'
        >,
    ) => (
        <Line
            id={`${name}-${index}`}
            label={label}
            error={errors[`variants.${index}.${name}`]}
            value={variant[name]}
            onChange={(value) => change({ [name]: value })}
            {...input}
        />
    );
    // Not hidden when the server refused one of them.
    const isRefused = [
        'mpn',
        'picture',
        'when_sold_out',
        'available_on',
        'measure',
        'measure_unit',
    ].some((name) => `variants.${index}.${name}` in errors);
    const [open, setOpen] = useState(false);

    return (
        <div className="space-y-5">
            <Pair>
                {options.map((option, at) => (
                    <Line
                        key={option.key}
                        id={`variant-${index}-${at}`}
                        label={option.name || 'Option'}
                        maxLength={100}
                        error={errors[`variants.${index}.options.${at}`]}
                        value={variant.options[at] ?? ''}
                        onChange={(value) =>
                            change({
                                options: options.map((_, other) =>
                                    other === at
                                        ? value
                                        : (variant.options[other] ?? ''),
                                ),
                            })
                        }
                    />
                ))}
                {field('sku', 'Code (SKU)', {
                    required: true,
                    maxLength: 50,
                    spellCheck: false,
                    readOnly: variant.isStored,
                })}
                {field('stock', 'In stock', { inputMode: 'numeric' })}
                {field('gtin', 'GTIN', {
                    hint: 'The number under the barcode. Empty when there is none.',
                    inputMode: 'numeric',
                })}
            </Pair>
            <InputError
                message={
                    errors[`variants.${index}.options`] ??
                    errors[`variants.${index}.price`]
                }
            />
            <Collapsible open={open || isRefused} onOpenChange={setOpen}>
                <CollapsibleTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="group -ml-3"
                    >
                        <ChevronDown
                            aria-hidden="true"
                            className="group-data-[state=open]:rotate-180"
                        />
                        More
                    </Button>
                </CollapsibleTrigger>
                <CollapsibleContent className="mt-3 space-y-5">
                    <Pair>
                        <Choice
                            id={`when_sold_out-${index}`}
                            label="When it is sold out"
                            error={errors[`variants.${index}.when_sold_out`]}
                            value={variant.when_sold_out}
                            options={[
                                ['stop', 'It is out of stock'],
                                [
                                    'preorder',
                                    'It can be ordered before it is out',
                                ],
                                [
                                    'backorder',
                                    'It can be ordered and comes later',
                                ],
                            ]}
                            onChange={(when_sold_out) =>
                                change({ when_sold_out })
                            }
                        />
                        {field('available_on', 'Sent on', {
                            type: 'date',
                            hint: 'For an order before that day.',
                        })}
                        {field('measure', 'Quantity in it', {
                            inputMode: 'numeric',
                            hint: 'For the price per kilogram, litre or metre, such as 750 ml.',
                        })}
                        <Choice
                            id={`measure_unit-${index}`}
                            label="Unit"
                            none="None"
                            error={errors[`variants.${index}.measure_unit`]}
                            value={variant.measure_unit}
                            options={units}
                            onChange={(measure_unit) =>
                                change({ measure_unit })
                            }
                        />
                        {field('mpn', 'Part number (MPN)', { maxLength: 70 })}
                    </Pair>
                    <FieldRow
                        id={`picture-${index}`}
                        label="Picture of this variant"
                        hint="When it looks different from the others."
                        error={errors[`variants.${index}.picture`]}
                    >
                        {(control) => (
                            <ImageInput
                                {...control}
                                label="the picture of this variant"
                                spellCheck={false}
                                value={variant.picture}
                                onChange={({ target }) =>
                                    change({ picture: target.value })
                                }
                                onPick={(picture) => change({ picture })}
                            />
                        )}
                    </FieldRow>
                    <PictureProblems
                        src={variant.picture}
                        problems={problems}
                    />
                </CollapsibleContent>
            </Collapsible>
        </div>
    );
}

type Picture = { key: number; src: string; alt: string };

function Pictures({
    pictures,
    problems,
    errors,
    onChange,
}: {
    pictures: Picture[];
    problems: StoredProduct['picture_problems'];
    errors: Record<string, string>;
    onChange: (pictures: Picture[]) => void;
}) {
    const [open, setOpen] = useState(false);
    const add = useRef<HTMLButtonElement>(null);

    return (
        <SectionCard
            title="Pictures"
            description="From the library, the main one first. Sales channels want at least 500 by 500 pixels, without text or a watermark."
            action={
                <ImageDialog
                    trigger={
                        <Button
                            ref={add}
                            type="button"
                            variant="outline"
                            disabled={pictures.length >= 20}
                        >
                            <Plus aria-hidden="true" />
                            Add picture
                        </Button>
                    }
                    open={open}
                    onOpenChange={setOpen}
                    onPick={(src, alt) => {
                        if (!pictures.some((picture) => picture.src === src)) {
                            onChange([
                                ...pictures,
                                keyed({ src, alt: alt ?? '' }),
                            ]);
                        }
                    }}
                />
            }
        >
            {pictures.length > 0 && (
                <AnimatedList className="space-y-4">
                    {pictures.map((picture, index) => (
                        <AnimatedItem
                            key={picture.key}
                            className="flex flex-wrap items-end gap-3"
                        >
                            <img
                                src={picture.src}
                                alt=""
                                className="size-16 rounded-md border bg-muted object-contain"
                            />
                            <div className="min-w-40 flex-1">
                                <Line
                                    id={`picture-alt-${index}`}
                                    label={
                                        index === 0
                                            ? 'What the main picture shows'
                                            : 'What it shows'
                                    }
                                    error={
                                        errors[`pictures.${index}.src`] ??
                                        errors[`pictures.${index}.alt`]
                                    }
                                    value={picture.alt}
                                    onChange={(alt) =>
                                        onChange(
                                            pictures.map((other) =>
                                                other === picture
                                                    ? { ...other, alt }
                                                    : other,
                                            ),
                                        )
                                    }
                                />
                                <PictureProblems
                                    src={picture.src}
                                    problems={problems}
                                />
                            </div>
                            {index > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        onChange([
                                            picture,
                                            ...pictures.filter(
                                                (other) => other !== picture,
                                            ),
                                        ])
                                    }
                                    aria-label={`Make picture ${index + 1} the main one`}
                                >
                                    Make main
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Remove picture ${index + 1}`}
                                onClick={() => {
                                    flushSync(() =>
                                        onChange(
                                            pictures.filter(
                                                (other) => other !== picture,
                                            ),
                                        ),
                                    );
                                    add.current?.focus();
                                }}
                            >
                                <X />
                            </Button>
                        </AnimatedItem>
                    ))}
                </AnimatedList>
            )}
            <InputError message={errors.pictures} />
        </SectionCard>
    );
}

function PictureProblems({
    src,
    problems,
}: {
    src: string;
    problems: StoredProduct['picture_problems'];
}) {
    return problems
        .filter((problem) => problem.src === src)
        .map(({ rule, message }) => (
            <p key={rule} className="mt-1 text-xs/5 text-warning">
                {message}
            </p>
        ));
}

type OwnTexts = ReturnType<typeof texts>;

/** The new text. A person who writes a title or a description makes it theirs, until they say that an AI wrote it. */
const rewritten = (name: string, value: string) => ({
    [name]: value,
    ...((name === 'title' || name === 'description') && {
        [`${name}_by_ai`]: false,
    }),
});

function ByAi({
    what,
    own,
    onChange,
}: {
    what: 'title' | 'description';
    own: Pick<
        OwnTexts,
        'title' | 'description' | 'title_by_ai' | 'description_by_ai'
    >;
    onChange: (said: Partial<OwnTexts>) => void;
}) {
    return (
        own[what] !== '' && (
            <CheckboxField
                label={`An AI wrote this ${what}`}
                hint="Some sales channels ask. Changing the text makes it yours: tick this again when an AI wrote the new one too."
                checked={own[`${what}_by_ai`]}
                onChange={(byAi) => onChange({ [`${what}_by_ai`]: byAi })}
            />
        )
    );
}

function Translation({
    tag,
    main,
    words,
    own,
    errors,
    onChange,
}: {
    tag: string;
    main: string;
    words: string[];
    own: OwnTexts;
    errors: Record<string, string>;
    onChange: (own: OwnTexts) => void;
}) {
    const error = (name: string) => errors[`translations.${tag}.${name}`];
    const id = (name: string) => `${tag}-${name}`;

    return (
        <SectionCard
            title={`In ${languageName(tag)}`}
            description={`Leave the texts empty and the product is not shown in ${languageName(tag)}. Its codes, stock and prices are the same.`}
        >
            <div className="space-y-5">
                <Line
                    id={id('title')}
                    label="Title"
                    maxLength={150}
                    error={error('title')}
                    value={own.title}
                    onChange={(title) =>
                        onChange({ ...own, ...rewritten('title', title) })
                    }
                />
                <ByAi
                    what="title"
                    own={own}
                    onChange={(said) => onChange({ ...own, ...said })}
                />
                <Area
                    id={id('description')}
                    label="Description"
                    rows={6}
                    maxLength={5000}
                    error={error('description')}
                    value={own.description}
                    onChange={(description) =>
                        onChange({
                            ...own,
                            ...rewritten('description', description),
                        })
                    }
                />
                <ByAi
                    what="description"
                    own={own}
                    onChange={(said) => onChange({ ...own, ...said })}
                />
                <Area
                    id={id('warnings')}
                    label="Warnings"
                    rows={2}
                    maxLength={5000}
                    error={error('warnings')}
                    value={own.warnings}
                    onChange={(warnings) => onChange({ ...own, warnings })}
                />
                <Line
                    id={id('slug')}
                    label="Name in the address"
                    hint="Leave it empty to make it from the title."
                    maxLength={150}
                    autoCapitalize="none"
                    spellCheck={false}
                    error={error('slug')}
                    value={own.slug}
                    onChange={(slug) => onChange({ ...own, slug })}
                />
                {words.length > 0 && (
                    <Pair>
                        {words.map((word) => (
                            <Line
                                key={word}
                                id={id(`word-${word}`)}
                                label={`“${word}”`}
                                hint={`Empty when it is the same as in ${languageName(main)}.`}
                                maxLength={100}
                                value={own.words[word] ?? ''}
                                onChange={(value) =>
                                    onChange({
                                        ...own,
                                        words: { ...own.words, [word]: value },
                                    })
                                }
                            />
                        ))}
                    </Pair>
                )}
                <InputError message={error('words')} />
            </div>
        </SectionCard>
    );
}

/** Rows that a person adds and takes away. */
function Rows<Row extends { key: number }>({
    rows,
    min = 0,
    max,
    add,
    remove,
    empty,
    onChange,
    children,
}: {
    rows: Row[];
    min?: number;
    max: number;
    add: string;
    /** The name of the button that takes a row away. */
    remove: (row: Row) => string;
    empty: () => Row;
    onChange: (rows: Row[], removed?: number) => void;
    children: (
        row: Row,
        index: number,
        change: (values: Partial<Row>) => void,
    ) => ReactNode;
}) {
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <div className="space-y-5">
            {rows.length > 0 && (
                <AnimatedList className="divide-y">
                    {rows.map((row, index) => (
                        <AnimatedItem
                            key={row.key}
                            className="flex items-start gap-3 py-5 first:pt-0"
                        >
                            <div className="min-w-0 flex-1">
                                {children(row, index, (values) =>
                                    onChange(
                                        rows.map((other) =>
                                            other === row
                                                ? { ...other, ...values }
                                                : other,
                                        ),
                                    ),
                                )}
                            </div>
                            {rows.length > min && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={remove(row)}
                                    onClick={() => {
                                        flushSync(() =>
                                            onChange(
                                                rows.filter(
                                                    (other) => other !== row,
                                                ),
                                                index,
                                            ),
                                        );
                                        // The button is gone, and the focus with it.
                                        addButton.current?.focus();
                                    }}
                                >
                                    <X />
                                </Button>
                            )}
                        </AnimatedItem>
                    ))}
                </AnimatedList>
            )}
            {rows.length < max && (
                <Button
                    ref={addButton}
                    type="button"
                    variant="outline"
                    onClick={() => onChange([...rows, empty()])}
                >
                    <Plus aria-hidden="true" />
                    {add}
                </Button>
            )}
        </div>
    );
}

const Pair = ({ children }: { children: ReactNode }) => (
    <div className="grid items-start gap-5 sm:grid-cols-2">{children}</div>
);

function Line({
    id,
    label,
    hint,
    error,
    required,
    value,
    onChange,
    ...input
}: Omit<ComponentProps<typeof Input>, 'value' | 'onChange'> & {
    id: string;
    label: string;
    hint?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow
            id={id}
            label={label}
            hint={hint}
            error={error}
            required={required}
        >
            {(control) => (
                <Input
                    {...control}
                    {...input}
                    value={value}
                    onChange={({ target }) => onChange(target.value)}
                />
            )}
        </FieldRow>
    );
}

function Area({
    id,
    label,
    hint,
    error,
    value,
    onChange,
    ...textarea
}: Omit<ComponentProps<typeof Textarea>, 'value' | 'onChange'> & {
    id: string;
    label: string;
    hint?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow id={id} label={label} hint={hint} error={error}>
            {(control) => (
                <Textarea
                    {...control}
                    {...textarea}
                    value={value}
                    onChange={({ target }) => onChange(target.value)}
                />
            )}
        </FieldRow>
    );
}

/** A list to choose from. With "none" it can be left empty. */
function Choice({
    id,
    label,
    error,
    none,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    error?: string;
    none?: string;
    value: string;
    options: [string, string][];
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow id={id} label={label} error={error}>
            {(control) => (
                <Select
                    value={value || '-'}
                    onValueChange={(value) =>
                        onChange(value === '-' ? '' : value)
                    }
                >
                    <SelectTrigger {...control} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {none && <SelectItem value="-">{none}</SelectItem>}
                        {options.map(([option, text]) => (
                            <SelectItem key={option} value={option}>
                                {text}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FieldRow>
    );
}

Product.layout = {
    breadcrumbs: [
        { title: 'Products', href: address },
        { title: 'Product', href: address },
    ],
};
