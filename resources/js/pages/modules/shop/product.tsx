import { Head, Link } from '@inertiajs/react';
import {
    ChevronDown,
    CircleAlert,
    EyeOff,
    FileText,
    Images,
    Languages,
    Link2,
    List,
    ListChecks,
    Package,
    Plus,
    ShieldCheck,
    Store,
    Trash2,
    X,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { ImageDialog } from '@/components/blocks/image-input';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { CheckboxField } from '@/components/checkbox-field';
import { DataTable } from '@/components/data-table';
import { DateField } from '@/components/date-field';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList, AnimatedRow } from '@/components/motion';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { languageName } from '@/lib/language';
import { cn } from '@/lib/utils';
import {
    bare,
    priced,
    said,
    typed,
    written,
} from '@/pages/modules/shop/amounts';
import type { Asked } from '@/pages/modules/shop/amounts';
import {
    Picture,
    productBreadcrumbs,
    ProductHeader,
    Refused,
    textLink,
} from '@/pages/modules/shop/product-parts';
import type { ProductHead } from '@/pages/modules/shop/product-parts';
import { msg, t } from '@/lib/t';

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
    currency: string | null;
    price: number | null;
    waiting_price: Asked | null;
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
    head: ProductHead | null;
    categories: { slug: string; name: string }[];
    /** That of the site, and the others that it has. */
    language: string;
    languages: string[];
};

const address = '/admin/shop/products';

const details = {
    color: msg('Colour'),
    size: msg('Size'),
    material: msg('Material'),
    pattern: msg('Pattern'),
    gender: msg('For'),
    age_group: msg('Age'),
};

const choices: Record<string, [string, string][]> = {
    gender: [
        ['female', msg('Women')],
        ['male', msg('Men')],
        ['unisex', msg('Everybody')],
    ],
    age_group: [
        ['adult', msg('Adults')],
        ['kids', msg('Children')],
        ['toddler', msg('Toddlers, 1 to 5 years')],
        ['infant', msg('Infants, 3 to 12 months')],
        ['newborn', msg('Newborns, up to 3 months')],
    ],
};

const kinds: [string, string][] = [
    ['size', msg('A size')],
    ['color', msg('A colour')],
    ['material', msg('A material')],
    ['pattern', msg('A pattern')],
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
    ['piece', msg('pieces')],
];

const translated = (options: [string, string][]) =>
    options.map(([value, text]): [string, string] => [value, t(text)]);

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

/** In words, for the notice of a refused save. */
const names: Record<string, string> = {
    title: msg('the title'),
    description: msg('the description'),
    category: msg('the category'),
    brand: msg('the brand'),
    condition: msg('the condition'),
    vat_rate: msg('the VAT rate'),
    pictures: msg('the pictures'),
    options: msg('the options'),
    variants: msg('the variants'),
    manufacturer: msg('the manufacturer'),
    responsible_person: msg('the responsible person'),
    warnings: msg('the warnings'),
    withdrawal: msg('the returns'),
    slug: msg('the name in the address'),
    code: msg('the code of the product'),
    sku: msg('the code'),
    gtin: msg('the GTIN'),
    stock: msg('the stock'),
    price: msg('the price'),
    mpn: msg('the part number'),
    picture: msg('the picture'),
    when_sold_out: msg('the choice for when it is sold out'),
    available_on: msg('the day'),
    measure: msg('the quantity'),
    measure_unit: msg('the unit'),
    words: msg('the words of the choices'),
    color: msg('the colour'),
    size: msg('the size'),
    material: msg('the material'),
    pattern: msg('the pattern'),
    gender: msg('the for'),
    age_group: msg('the age'),
};

/** What is under "More" of a variant. */
const folded = [
    'mpn',
    'picture',
    'when_sold_out',
    'available_on',
    'measure',
    'measure_unit',
];

/** "the title", for the notice too. One that has no name there keeps that of the server. */
const theField = (name: string) =>
    names[name] ? t(names[name]) : t('the :field', { field: name });

/** Where an error of the server belongs: the id of its field, and what it is about. */
function placeOf(key: string, nameOf: (variant: number) => string) {
    const [part, at, name, option] = key.split('.');

    if (at === undefined) {
        return { id: part, label: theField(part) };
    }

    if (part === 'variants') {
        const index = Number(at);
        const id =
            name === 'options' || name === 'price' || name === undefined
                ? `variant-${at}-${option ?? 0}`
                : `${name}-${at}`;

        return {
            id,
            label: t(':field of :name', {
                field: name === 'options' ? t('the choices') : theField(name),
                name: nameOf(index),
            }),
        };
    }

    if (part === 'pictures') {
        return {
            id: `picture-alt-${at}`,
            label: t('picture :number', { number: Number(at) + 1 }),
        };
    }

    if (part === 'options') {
        return {
            id: name === 'kind' ? `kind-${at}` : `option-${at}`,
            label: t('option :number', { number: Number(at) + 1 }),
        };
    }

    return part === 'translations'
        ? {
              id: name === undefined ? `${at}-title` : `${at}-${name}`,
              language: at,
              label: t(':field in :language', {
                  field: names[name] ? t(names[name]) : t('the texts'),
                  language: languageName(at),
              }),
          }
        : { id: at, label: theField(at) };
}

/** To a field or a part of the screen, for who uses the keyboard too. */
const goTo = (id: string) => {
    const element = document.getElementById(id);
    element?.scrollIntoView?.();
    (element?.matches('section')
        ? element.querySelector<HTMLElement>('input, textarea, button')
        : element
    )?.focus({ preventScroll: true });
};

/** The field that an address leads to, such as "#brand" from the page of the channels. */
const wanted = () =>
    typeof window === 'undefined' ? '' : window.location.hash.slice(1);

const grid = {
    four: 'grid items-start gap-x-5 gap-y-4 grid-cols-[repeat(auto-fit,minmax(min(100%,8.125rem),1fr))]',
    three: 'grid items-start gap-x-5 gap-y-4 grid-cols-[repeat(auto-fit,minmax(min(100%,12.5rem),1fr))]',
    two: 'grid items-start gap-x-5 gap-y-4 grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))]',
};

export default function Product(props: ProductProps) {
    // What was open when it was saved last. Not the prop: a refused save brings the product as it is now, and what is typed is based on the old one.
    const [open, setOpen] = useState({ count: 0, product: props.product });
    // It stays when a save opens the form again.
    const [language, setLanguage] = useState(
        () =>
            props.languages.find((tag) => wanted().startsWith(`${tag}-`)) ??
            props.language,
    );

    useEffect(() => {
        if (wanted() !== '') {
            goTo(wanted());
        }
    }, []);

    return (
        <Editor
            key={open.count}
            {...props}
            product={open.product}
            now={props.product}
            shown={language}
            onShow={setLanguage}
            onSaved={(product) => setOpen({ count: open.count + 1, product })}
        />
    );
}

function Editor({
    product,
    head,
    now,
    categories,
    language,
    languages,
    shown,
    onShow,
    onSaved,
}: ProductProps & {
    /** As the server gave it last, also with a refused save. */
    now: StoredProduct | null;
    /** The language whose texts are open. */
    shown: string;
    onShow: (language: string) => void;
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
    /** The variant whose other fields are open, by its key. */
    const [more, setMore] = useState<number | null>(null);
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
    const place = (key: string) =>
        placeOf(key, (index) => nameOf(data.variants[index], data.options));

    /** Opens what holds the field of an error. */
    const reveal = (key: string) => {
        const [part, index, name] = key.split('.');
        onShow(place(key).language ?? language);

        if (part === 'variants' && folded.includes(name)) {
            setMore(data.variants[Number(index)]?.key ?? null);
        }
    };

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
                onError: (errors) => {
                    const [first] = Object.keys(errors);

                    if (first) {
                        reveal(first);
                    }

                    // Where it says why.
                    window.scrollTo({ top: 0 });
                },
            },
        );
    };

    const field = (
        name: 'title' | 'slug' | 'code' | 'brand' | 'vat_rate',
        label: string,
        hint?: ReactNode,
        input?: Omit<
            ComponentProps<typeof Line>,
            'id' | 'label' | 'value' | 'onChange'
        >,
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
        beside?: ReactNode,
    ) => (
        <Area
            id={name}
            label={label}
            beside={beside}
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

    const byAi = (what: 'title' | 'description') => (
        <ByAi
            id={`${what}-by-ai`}
            what={what}
            own={data}
            onChange={(own) => form.setData({ ...data, ...own })}
        />
    );

    const saveButton = (
        <Button form="product" disabled={form.processing}>
            {t(isPublic ? 'Save' : 'Save draft')}
        </Button>
    );

    return (
        <>
            <Head title={product?.title ?? t('New product')} />
            {leaveDialog}

            <Page>
                {product && head ? (
                    <ProductHeader
                        head={head}
                        part="product"
                        revision={product.revision}
                        menu={
                            isPublic && (
                                <DropdownMenuItem
                                    disabled={form.processing}
                                    onSelect={() => save('draft')}
                                >
                                    <EyeOff aria-hidden="true" />
                                    {t('Unpublish')}
                                </DropdownMenuItem>
                            )
                        }
                        publish={
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => save('published')}
                            >
                                {t('Publish')}
                            </Button>
                        }
                        actions={saveButton}
                    />
                ) : (
                    <PageHeader
                        sticky
                        title={t('New product')}
                        actions={saveButton}
                    />
                )}

                {errors.revision ? (
                    <SaveErrors errors={errors} />
                ) : (
                    <Refused
                        places={Object.keys(errors).map((key) => ({
                            key,
                            label: place(key).label,
                            go: () => {
                                flushSync(() => reveal(key));
                                goTo(
                                    document.getElementById(place(key).id)
                                        ? place(key).id
                                        : key.split('.')[0],
                                );
                            },
                        }))}
                    />
                )}

                <form
                    id="product"
                    noValidate
                    // A link to a field shows its label too, under the bar.
                    className="[&_:is(input,textarea,button)]:scroll-mt-10"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save(product?.status ?? 'draft');
                    }}
                >
                    <Columns
                        aside={
                            <>
                                {product && head && (
                                    <InShop product={product} head={head} />
                                )}
                                {shown === language && (
                                    <SectionCard
                                        id="address"
                                        icon={Link2}
                                        title={t('Address and code')}
                                    >
                                        <div className={grid.two}>
                                            {field(
                                                'slug',
                                                t('Name in the address'),
                                                t(
                                                    isPublic
                                                        ? 'The old address then leads to the new one.'
                                                        : 'Such as wool-coat. Empty, it is made from the title.',
                                                ),
                                                {
                                                    maxLength: 150,
                                                    autoCapitalize: 'none',
                                                    spellCheck: false,
                                                },
                                            )}
                                            {field(
                                                'code',
                                                t('Code of the product'),
                                                product
                                                    ? undefined
                                                    : t(
                                                          'It never changes. Empty, it is made from the title.',
                                                      ),
                                                {
                                                    maxLength: 50,
                                                    spellCheck: false,
                                                    readOnly: product !== null,
                                                    className:
                                                        'read-only:bg-muted',
                                                },
                                            )}
                                        </div>
                                    </SectionCard>
                                )}
                                {shown === language && (
                                    <OnThisPage
                                        parts={[
                                            ['what', t('What it is')],
                                            ['pictures', t('Pictures')],
                                            [
                                                'variants',
                                                t('Variants and stock'),
                                            ],
                                            ['details', t('Details')],
                                            ['safety', t('Safety and returns')],
                                        ]}
                                    />
                                )}
                            </>
                        }
                    >
                        {languages.length > 0 && (
                            <div className="flex overflow-x-auto p-0.5 [&_button]:flex-none">
                                <Segments label={t('Language of the texts')}>
                                    {[language, ...languages].map((tag) => (
                                        <SegmentButton
                                            key={tag}
                                            active={tag === shown}
                                            onClick={() => onShow(tag)}
                                        >
                                            <span className="flex items-center gap-2 px-3 whitespace-nowrap">
                                                {languageName(tag)}{' '}
                                                {tag !== language && (
                                                    <Progress
                                                        {...data.translations[
                                                            tag
                                                        ]}
                                                    />
                                                )}
                                                {tag !== language &&
                                                    Object.keys(errors).some(
                                                        (key) =>
                                                            key.startsWith(
                                                                `translations.${tag}`,
                                                            ),
                                                    ) && (
                                                        <>
                                                            <CircleAlert
                                                                aria-hidden="true"
                                                                className="text-danger"
                                                            />
                                                            <span className="sr-only">
                                                                {t(
                                                                    'has problems',
                                                                )}
                                                            </span>
                                                        </>
                                                    )}
                                            </span>
                                        </SegmentButton>
                                    ))}
                                </Segments>
                            </div>
                        )}

                        {shown === language ? (
                            <>
                                <SectionCard
                                    id="what"
                                    icon={FileText}
                                    title={t('What it is')}
                                >
                                    <div className="space-y-5">
                                        {field(
                                            'title',
                                            t('Title'),
                                            t(
                                                'Without the size, the colour or the price.',
                                            ),
                                            {
                                                required: true,
                                                maxLength: 150,
                                                beside: byAi('title'),
                                            },
                                        )}
                                        {area(
                                            'description',
                                            t('Description'),
                                            undefined,
                                            5,
                                            5000,
                                            byAi('description'),
                                        )}
                                        <div className={grid.four}>
                                            <Choice
                                                id="category"
                                                label={t('Category')}
                                                none={t('None', {}, 'category')}
                                                error={errors.category}
                                                value={data.category}
                                                options={categories.map(
                                                    ({ slug, name }) => [
                                                        slug,
                                                        name,
                                                    ],
                                                )}
                                                onChange={(category) =>
                                                    form.setData(
                                                        'category',
                                                        category,
                                                    )
                                                }
                                            />
                                            {field(
                                                'brand',
                                                t('Brand'),
                                                undefined,
                                                {
                                                    maxLength: 70,
                                                },
                                            )}
                                            <Choice
                                                id="condition"
                                                label={t('Condition')}
                                                error={errors.condition}
                                                value={data.condition}
                                                options={[
                                                    [
                                                        'new',
                                                        t(
                                                            'New',
                                                            {},
                                                            'condition',
                                                        ),
                                                    ],
                                                    [
                                                        'refurbished',
                                                        t(
                                                            'Refurbished',
                                                            {},
                                                            'condition',
                                                        ),
                                                    ],
                                                    [
                                                        'used',
                                                        t(
                                                            'Used',
                                                            {},
                                                            'condition',
                                                        ),
                                                    ],
                                                ]}
                                                onChange={(condition) =>
                                                    form.setData(
                                                        'condition',
                                                        condition,
                                                    )
                                                }
                                            />
                                            {field(
                                                'vat_rate',
                                                t('VAT rate, %'),
                                                t('Already in the prices.'),
                                                { inputMode: 'decimal' },
                                            )}
                                        </div>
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

                                <Variants
                                    options={data.options}
                                    variants={data.variants}
                                    pictures={data.pictures}
                                    problems={product?.picture_problems ?? []}
                                    now={now}
                                    errors={errors}
                                    more={more}
                                    onMore={setMore}
                                    onChange={(changed) =>
                                        form.setData({ ...data, ...changed })
                                    }
                                />

                                <SectionCard
                                    id="details"
                                    icon={List}
                                    title={t('Details')}
                                    description={t(
                                        'The same for every variant. Channels ask for them for clothes.',
                                    )}
                                >
                                    <div className={grid.three}>
                                        {freeDetails.map(([name, label]) => {
                                            const own = {
                                                id: name,
                                                label: t(label),
                                                error: errors[
                                                    `details.${name}`
                                                ],
                                                value: data.details[name] ?? '',
                                                onChange: (value: string) =>
                                                    form.setData('details', {
                                                        ...data.details,
                                                        [name]: value,
                                                    }),
                                            };

                                            return name in choices ? (
                                                <Choice
                                                    key={name}
                                                    {...own}
                                                    none={t('Not said')}
                                                    options={translated(
                                                        choices[name],
                                                    )}
                                                />
                                            ) : (
                                                <Line
                                                    key={name}
                                                    {...own}
                                                    maxLength={100}
                                                />
                                            );
                                        })}
                                    </div>
                                </SectionCard>

                                <SectionCard
                                    id="safety"
                                    icon={ShieldCheck}
                                    title={t('Safety and returns')}
                                    description={t(
                                        'The European rules on product safety ask for these in an offer to consumers.',
                                    )}
                                >
                                    <div className="space-y-5">
                                        <div className={grid.two}>
                                            {area(
                                                'manufacturer',
                                                t('Manufacturer'),
                                                t(
                                                    'Name, postal address, and email or website.',
                                                ),
                                                3,
                                                1000,
                                            )}
                                            {area(
                                                'responsible_person',
                                                t(
                                                    'Responsible person in the European Union',
                                                ),
                                                t(
                                                    'When the manufacturer is elsewhere.',
                                                ),
                                                3,
                                                1000,
                                            )}
                                        </div>
                                        {area(
                                            'warnings',
                                            t('Warnings', {}, 'product'),
                                            t('As they are on the product.'),
                                            2,
                                            5000,
                                        )}
                                        <div className="border-t pt-5">
                                            <CheckboxField
                                                label={t(
                                                    'A buyer can send it back',
                                                )}
                                                hint={t(
                                                    'Consumers have 14 days. Turn it off only for the few exceptions of the law, such as goods made to measure.',
                                                )}
                                                checked={data.withdrawal}
                                                onChange={(withdrawal) =>
                                                    form.setData(
                                                        'withdrawal',
                                                        withdrawal,
                                                    )
                                                }
                                            />
                                        </div>
                                    </div>
                                </SectionCard>
                            </>
                        ) : (
                            <Translation
                                key={shown}
                                tag={shown}
                                main={language}
                                original={data}
                                words={words}
                                own={data.translations[shown]}
                                errors={errors}
                                onChange={(own) =>
                                    form.setData('translations', {
                                        ...data.translations,
                                        [shown]: own,
                                    })
                                }
                            />
                        )}
                    </Columns>
                </form>
            </Page>
        </>
    );
}

/** What is stored, and not what is typed. */
function InShop({
    product,
    head,
}: {
    product: StoredProduct;
    head: ProductHead;
}) {
    const { price } = head;
    const { variants } = product;
    const stock = variants.reduce((sum, variant) => sum + variant.stock, 0);
    const nameOf = ({ sku, options }: StoredVariant) =>
        options.join(', ') || sku;
    const without = variants.filter((variant) => variant.price === null);
    const over = variants.filter(
        (variant) => variant.stock === 0 && variant.when_sold_out === 'stop',
    );
    const prices = (
        <Link href={`${address}/${product.id}/prices`} className={textLink}>
            {t('Open the prices')}
        </Link>
    );
    const checks: [state: 'waits' | 'improve', name: string, ReactNode][] = [
        ...variants
            .filter((variant) => variant.waiting_price !== null)
            .map((variant): (typeof checks)[number] => [
                'waits',
                t('Price to confirm'),
                <>
                    {variant.price === null
                        ? t(':name, to :asked.', {
                              name: nameOf(variant),
                              asked: said(
                                  variant.waiting_price!,
                                  variant.currency ?? '',
                              ),
                          })
                        : t(':name, from :price to :asked.', {
                              name: nameOf(variant),
                              price: priced(
                                  variant.price,
                                  variant.currency ?? '',
                              ),
                              asked: said(
                                  variant.waiting_price!,
                                  variant.currency ?? '',
                              ),
                          })}{' '}
                    {prices}
                </>,
            ]),
        ...(without.length > 0
            ? [
                  [
                      'improve',
                      t('No price'),
                      <>
                          {t(':names. Visitors do not see it without one.', {
                              names: without.map(nameOf).join(', '),
                          })}{' '}
                          {prices}
                      </>,
                  ] as (typeof checks)[number],
              ]
            : []),
        ...(product.vat_rate === null
            ? [
                  [
                      'improve',
                      t('No VAT rate yet'),
                      <>
                          {t('A public product needs one.')}{' '}
                          <button
                              type="button"
                              className={textLink}
                              onClick={() => goTo('vat_rate')}
                          >
                              {t('Write the rate')}
                          </button>
                      </>,
                  ] as (typeof checks)[number],
              ]
            : []),
        ...(over.length > 0
            ? [
                  [
                      'improve',
                      t('Sold out'),
                      <>
                          {t(':names. Nothing is left.', {
                              names: over.map(nameOf).join(', '),
                          })}{' '}
                          <button
                              type="button"
                              className={textLink}
                              onClick={() => goTo('variants')}
                          >
                              {t('Change the stock')}
                          </button>
                      </>,
                  ] as (typeof checks)[number],
              ]
            : []),
    ];

    return (
        <>
            <SectionCard icon={Store} title={t('In the shop now')}>
                <dl className="space-y-3 text-sm/5">
                    {[
                        [
                            t('Price'),
                            price === null
                                ? t('None yet', {}, 'price')
                                : price.from === price.to
                                  ? priced(price.from, price.currency)
                                  : t(':from to :to', {
                                        from: bare(price.from, price.currency),
                                        to: priced(price.to, price.currency),
                                    }),
                        ],
                        ...(variants.length > 1
                            ? [
                                  [
                                      t('In stock'),
                                      t(':stock in :count variants', {
                                          stock,
                                          count: variants.length,
                                      }),
                                  ],
                              ]
                            : []),
                    ].map(([name, value]) => (
                        <div key={name} className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">{name}</dt>
                            <dd className="text-right wrap-anywhere tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </SectionCard>
            {checks.length > 0 && (
                <SectionCard icon={ListChecks} title={t('To look at')} flush>
                    <ul className="divide-y text-sm/5">
                        {checks.map(([state, name, text], index) => (
                            <li
                                key={index}
                                className="flex flex-col items-start gap-1.5 py-3"
                            >
                                <StatusBadge state={state}>{name}</StatusBadge>
                                <span className="wrap-anywhere">{text}</span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
        </>
    );
}

const OnThisPage = ({ parts }: { parts: [id: string, title: string][] }) => (
    <nav
        aria-labelledby="on-this-page"
        className="px-2 text-sm/5 max-xl:hidden xl:sticky xl:top-38"
    >
        <h2
            id="on-this-page"
            className="mb-1 px-2 text-xs/4 font-medium text-muted-foreground"
        >
            {t('On this page')}
        </h2>
        <ul>
            {parts.map(([id, title]) => (
                <li key={id}>
                    <button
                        type="button"
                        className="flex h-8 w-full items-center rounded-md px-2 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        onClick={() => goTo(id)}
                    >
                        {title}
                    </button>
                </li>
            ))}
        </ul>
    </nav>
);

type Option = { key: number; name: string; kind: string | null };
type PictureRow = { key: number; src: string; alt: string };

/** "Sand", or its code before it has a value. */
const ownNameOf = (variant: VariantFields | undefined, options: Option[]) =>
    variant?.options.slice(0, options.length).filter(Boolean).join(', ') ||
    variant?.sku;

const nameOf = (variant: VariantFields | undefined, options: Option[]) =>
    ownNameOf(variant, options) || t('the new variant');

function Variants({
    options,
    variants,
    pictures,
    problems,
    now,
    errors,
    more,
    onMore,
    onChange,
}: {
    options: Option[];
    variants: VariantFields[];
    pictures: PictureRow[];
    problems: StoredProduct['picture_problems'];
    now: StoredProduct | null;
    errors: Record<string, string>;
    more: number | null;
    onMore: (key: number | null) => void;
    onChange: (changed: {
        options?: Option[];
        variants?: VariantFields[];
    }) => void;
}) {
    const add = useRef<HTMLButtonElement>(null);
    const addOption = useRef<HTMLButtonElement>(null);
    const change = (row: VariantFields, values: Partial<VariantFields>) =>
        onChange({
            variants: variants.map((other) =>
                other === row ? { ...other, ...values } : other,
            ),
        });
    const errorsOf = (index: number) =>
        Object.entries(errors).filter(([key]) =>
            key.startsWith(`variants.${index}.`),
        );

    return (
        <SectionCard
            id="variants"
            icon={Package}
            title={t('Variants and stock')}
            description={t('A code cannot change once it is saved.')}
            flush
            action={
                options.length > 0 && (
                    <Button
                        ref={add}
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={variants.length >= 200}
                        onClick={() =>
                            onChange({ variants: [...variants, fields()] })
                        }
                    >
                        <Plus aria-hidden="true" />
                        {t('Add variant')}
                    </Button>
                )
            }
        >
            {variants.map((variant, index) => {
                const refused = errorsOf(index);
                const name = nameOf(variant, options);
                const stored = now?.variants.find(
                    ({ sku }) => sku === variant.sku,
                )?.stock;

                return (
                    refused.length > 0 && (
                        <div key={variant.key} className="px-5 pt-4 md:px-6">
                            <Alert variant="destructive">
                                <CircleAlert aria-hidden="true" />
                                <AlertTitle>
                                    {`variants.${index}.stock` in errors &&
                                    variant.stock_was !== null &&
                                    stored !== variant.stock_was
                                        ? t(
                                              ':name: the stock changed while you were writing',
                                              { name },
                                          )
                                        : ownNameOf(variant, options) ||
                                          t('New variant')}
                                </AlertTitle>
                                <AlertDescription>
                                    {refused.map(([key, message]) => (
                                        <p key={key} id={errorId(key)}>
                                            {message}
                                        </p>
                                    ))}
                                </AlertDescription>
                            </Alert>
                        </div>
                    )
                );
            })}
            {errors.variants && (
                <InputError
                    className="px-5 pt-4 md:px-6"
                    message={errors.variants}
                />
            )}
            <div className="flex flex-wrap items-end gap-x-3 gap-y-4 border-b px-5 py-4 md:px-6">
                {options.length > 0 && (
                    <AnimatedList className="min-w-0 flex-1 basis-80 space-y-3">
                        {options.map((option, index) => {
                            const set = (values: Partial<Option>) =>
                                onChange({
                                    options: options.map((other) =>
                                        other === option
                                            ? { ...other, ...values }
                                            : other,
                                    ),
                                });

                            return (
                                <AnimatedItem
                                    key={option.key}
                                    className="flex items-end gap-3"
                                >
                                    <div className="grid min-w-0 flex-1 items-end gap-3 sm:grid-cols-2">
                                        <Line
                                            id={`option-${index}`}
                                            label={t(
                                                index === 0
                                                    ? 'Visitors choose'
                                                    : 'And they choose',
                                            )}
                                            error={
                                                errors[`options.${index}.name`]
                                            }
                                            maxLength={50}
                                            value={option.name}
                                            onChange={(name) => set({ name })}
                                        />
                                        <Choice
                                            id={`kind-${index}`}
                                            label={t(
                                                'For sales channels it is',
                                            )}
                                            none={t('Something else')}
                                            error={
                                                errors[`options.${index}.kind`]
                                            }
                                            value={option.kind ?? ''}
                                            options={translated(kinds)}
                                            onChange={(kind) =>
                                                set({ kind: kind || null })
                                            }
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={t(
                                            'Remove the option :name',
                                            { name: option.name },
                                        )}
                                        onClick={() => {
                                            flushSync(() =>
                                                onChange({
                                                    options: options.filter(
                                                        (other) =>
                                                            other !== option,
                                                    ),
                                                    variants: variants.map(
                                                        (variant) => ({
                                                            ...variant,
                                                            options:
                                                                variant.options.filter(
                                                                    (_, at) =>
                                                                        at !==
                                                                        index,
                                                                ),
                                                        }),
                                                    ),
                                                }),
                                            );
                                            // The button is gone, and the focus with it.
                                            addOption.current?.focus();
                                        }}
                                    >
                                        <X />
                                    </Button>
                                </AnimatedItem>
                            );
                        })}
                    </AnimatedList>
                )}
                {options.length === 0 && (
                    <p className="min-w-0 flex-1 basis-60 self-center text-sm/5 text-muted-foreground">
                        {t(
                            'Add an option, such as the size, when there is more than one kind of it.',
                        )}
                    </p>
                )}
                {options.length < 4 && (
                    <Button
                        ref={addOption}
                        type="button"
                        variant="ghost"
                        onClick={() =>
                            onChange({
                                options: [
                                    ...options,
                                    keyed({ name: '', kind: null }),
                                ],
                            })
                        }
                    >
                        <Plus aria-hidden="true" />
                        {t('Add option')}
                    </Button>
                )}
                <InputError className="basis-full" message={errors.options} />
            </div>
            <div className="@container md:[&_:is(th,td):first-child]:pl-6 md:[&_:is(th,td):last-child]:pr-6">
                <DataTable
                    className="min-w-165"
                    columns={[
                        ...(options.length === 0
                            ? []
                            : options.map(({ name }, index) => ({
                                  // Two of them can have the same name while somebody writes.
                                  title: options.some(
                                      (other, at) =>
                                          at < index && other.name === name,
                                  )
                                      ? `${name || t('Option')} ${index + 1}`
                                      : name || t('Option'),
                                  width:
                                      options.length === 1 ? '32%' : undefined,
                              }))),
                        { title: t('Code (SKU), required') },
                        { title: t('GTIN'), width: '22%' },
                        { title: t('In stock'), width: '13%', numeric: true },
                        { title: t('More'), width: '14%', hidden: true },
                    ].map((column) => ({ ...column, className: 'px-3' }))}
                >
                    {variants.map((variant, index) => {
                        const name = nameOf(variant, options);
                        const input = (
                            field: 'sku' | 'gtin' | 'stock',
                            label: string,
                            props: ComponentProps<typeof Input>,
                        ) => (
                            <Input
                                id={`${field}-${index}`}
                                aria-label={label}
                                {...invalid(
                                    errors,
                                    `variants.${index}.${field}`,
                                )}
                                spellCheck={false}
                                value={variant[field]}
                                onChange={({ target }) =>
                                    change(variant, { [field]: target.value })
                                }
                                {...props}
                            />
                        );
                        const picture = (
                            <Picture
                                src={
                                    variant.picture || pictures[0]?.src || null
                                }
                            />
                        );
                        const code = variant.isStored ? (
                            <span className="wrap-anywhere">{variant.sku}</span>
                        ) : (
                            input('sku', t('Code (SKU) of :name', { name }), {
                                required: true,
                                maxLength: 50,
                            })
                        );

                        return (
                            <Fragment key={variant.key}>
                                <AnimatedRow className="border-b last:border-0">
                                    {options.map((option, at) => {
                                        const value = (
                                            <Input
                                                id={`variant-${index}-${at}`}
                                                aria-label={t(
                                                    ':option of :name',
                                                    {
                                                        option:
                                                            option.name ||
                                                            t('Option'),
                                                        name:
                                                            variant.sku ||
                                                            t(
                                                                'the new variant',
                                                            ),
                                                    },
                                                )}
                                                {...invalid(
                                                    errors,
                                                    `variants.${index}.options.${at}`,
                                                )}
                                                maxLength={100}
                                                value={
                                                    variant.options[at] ?? ''
                                                }
                                                onChange={({ target }) =>
                                                    change(variant, {
                                                        options: options.map(
                                                            (_, other) =>
                                                                other === at
                                                                    ? target.value
                                                                    : (variant
                                                                          .options[
                                                                          other
                                                                      ] ?? ''),
                                                        ),
                                                    })
                                                }
                                            />
                                        );

                                        return at === 0 ? (
                                            <th
                                                key={option.key}
                                                scope="row"
                                                className="px-3 py-2.5 text-left font-normal"
                                            >
                                                <div className="flex items-center gap-3">
                                                    {picture}
                                                    {value}
                                                </div>
                                            </th>
                                        ) : (
                                            <td
                                                key={option.key}
                                                className="px-3 py-2.5"
                                            >
                                                {value}
                                            </td>
                                        );
                                    })}
                                    {options.length === 0 ? (
                                        <th
                                            scope="row"
                                            className="px-3 py-2.5 text-left font-normal"
                                        >
                                            <div className="flex items-center gap-3">
                                                {picture}
                                                {code}
                                            </div>
                                        </th>
                                    ) : (
                                        <td className="px-3 py-2.5">{code}</td>
                                    )}
                                    <td className="px-3 py-2.5">
                                        {input(
                                            'gtin',
                                            t('GTIN of :name', { name }),
                                            {
                                                inputMode: 'numeric',
                                                className: 'tabular-nums',
                                            },
                                        )}
                                    </td>
                                    <td className="px-3 py-2.5">
                                        {input(
                                            'stock',
                                            t('In stock, :name', { name }),
                                            {
                                                inputMode: 'numeric',
                                                className: cn(
                                                    'text-right tabular-nums',
                                                    variant.stock.trim() ===
                                                        '0' &&
                                                        'font-semibold text-warning',
                                                ),
                                            },
                                        )}
                                    </td>
                                    <td className="px-3 py-2.5 text-right">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            aria-expanded={variant.key === more}
                                            aria-label={t('More about :name', {
                                                name,
                                            })}
                                            className="aria-expanded:bg-muted"
                                            onClick={() =>
                                                onMore(
                                                    variant.key === more
                                                        ? null
                                                        : variant.key,
                                                )
                                            }
                                        >
                                            {t('More')}
                                            <ChevronDown
                                                aria-hidden="true"
                                                className={cn(
                                                    'transition-transform',
                                                    variant.key === more &&
                                                        'rotate-180',
                                                )}
                                            />
                                        </Button>
                                    </td>
                                </AnimatedRow>
                                {variant.key === more && (
                                    <tr className="border-b bg-muted/50 last:border-0">
                                        <td
                                            colSpan={options.length + 4}
                                            className="p-0!"
                                        >
                                            <More
                                                variant={variant}
                                                index={index}
                                                name={name}
                                                problems={problems}
                                                errors={errors}
                                                change={(values) =>
                                                    change(variant, values)
                                                }
                                                remove={
                                                    variants.length > 1
                                                        ? () => {
                                                              flushSync(() => {
                                                                  onMore(null);
                                                                  onChange({
                                                                      variants:
                                                                          variants.filter(
                                                                              (
                                                                                  other,
                                                                              ) =>
                                                                                  other !==
                                                                                  variant,
                                                                          ),
                                                                  });
                                                              });
                                                              (
                                                                  add.current ??
                                                                  addOption.current
                                                              )?.focus();
                                                          }
                                                        : undefined
                                                }
                                            />
                                        </td>
                                    </tr>
                                )}
                            </Fragment>
                        );
                    })}
                </DataTable>
            </div>
        </SectionCard>
    );
}

const errorId = (key: string) => `error-${key.replaceAll('.', '-')}`;

/** For a field in the table: its error stands above it, by the name of the variant. */
const invalid = (errors: Record<string, string>, key: string) => ({
    'aria-invalid': key in errors ? (true as const) : undefined,
    'aria-describedby': key in errors ? errorId(key) : undefined,
});

/** The fields of a variant that few of them need. */
function More({
    variant,
    index,
    name,
    problems,
    errors,
    change,
    remove,
}: {
    variant: VariantFields;
    index: number;
    name: string;
    problems: StoredProduct['picture_problems'];
    errors: Record<string, string>;
    change: (values: Partial<VariantFields>) => void;
    remove?: () => void;
}) {
    const [choosing, setChoosing] = useState(false);

    const field = (
        field: 'mpn' | 'available_on' | 'measure',
        label: string,
        input?: Omit<
            ComponentProps<typeof Line>,
            'id' | 'label' | 'value' | 'onChange'
        >,
    ) => (
        <Line
            id={`${field}-${index}`}
            label={label}
            error={errors[`variants.${index}.${field}`]}
            value={variant[field]}
            onChange={(value) => change({ [field]: value })}
            {...input}
        />
    );

    return (
        <section
            aria-label={t('More about :name', { name })}
            // As wide as the card, also where the table is wider and scrolls.
            className="sticky left-0 w-[100cqi] space-y-4 px-5 py-5 md:px-6"
        >
            <div className={grid.three}>
                <Choice
                    id={`when_sold_out-${index}`}
                    label={t('When it is sold out')}
                    error={errors[`variants.${index}.when_sold_out`]}
                    value={variant.when_sold_out}
                    options={[
                        ['stop', t('It is out of stock')],
                        ['preorder', t('It can be ordered before it is out')],
                        ['backorder', t('It can be ordered and comes later')],
                    ]}
                    onChange={(when_sold_out) => change({ when_sold_out })}
                />
                {field('available_on', t('Sent on'), {
                    type: 'date',
                    hint: t('For an order before that day.'),
                })}
                {field('mpn', t('Part number (MPN)'), { maxLength: 70 })}
                {field('measure', t('Quantity in it'), {
                    inputMode: 'numeric',
                    hint: t('For the price per litre or kilogram.'),
                })}
                <Choice
                    id={`measure_unit-${index}`}
                    label={t('Unit')}
                    none={t('None', {}, 'unit')}
                    error={errors[`variants.${index}.measure_unit`]}
                    value={variant.measure_unit}
                    options={translated(units)}
                    onChange={(measure_unit) => change({ measure_unit })}
                />
                <div className="grid gap-2">
                    <span className="text-sm leading-none font-medium">
                        {t('Picture of this variant')}
                    </span>
                    <div className="flex items-center gap-3">
                        {variant.picture && (
                            <Picture src={variant.picture} className="size-9" />
                        )}
                        <ImageDialog
                            open={choosing}
                            onOpenChange={setChoosing}
                            onPick={(picture) => change({ picture })}
                            trigger={
                                <Button
                                    id={`picture-${index}`}
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={t(
                                        variant.picture
                                            ? 'Change the picture of :name'
                                            : 'Choose the picture of :name',
                                        { name },
                                    )}
                                >
                                    {t(variant.picture ? 'Change' : 'Choose')}
                                </Button>
                            }
                        />
                        {variant.picture && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={t('Remove the picture of :name', {
                                    name,
                                })}
                                onClick={() => {
                                    flushSync(() => change({ picture: '' }));
                                    document
                                        .getElementById(`picture-${index}`)
                                        ?.focus();
                                }}
                            >
                                <X />
                            </Button>
                        )}
                    </div>
                    <InputError message={errors[`variants.${index}.picture`]} />
                    <PictureProblems
                        src={variant.picture}
                        problems={problems}
                    />
                </div>
            </div>
            {remove && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="-ml-2.5 text-danger hover:bg-danger-soft hover:text-danger"
                    onClick={remove}
                >
                    <Trash2 aria-hidden="true" />
                    {t('Remove variant')}
                </Button>
            )}
        </section>
    );
}

function Pictures({
    pictures,
    problems,
    errors,
    onChange,
}: {
    pictures: PictureRow[];
    problems: StoredProduct['picture_problems'];
    errors: Record<string, string>;
    onChange: (pictures: PictureRow[]) => void;
}) {
    const [open, setOpen] = useState(false);
    const add = useRef<HTMLButtonElement>(null);

    return (
        <SectionCard
            id="pictures"
            icon={Images}
            title={t('Pictures')}
            description={t(
                'Sales channels want 500 by 500 pixels or more, without text on them.',
            )}
            action={
                <ImageDialog
                    trigger={
                        <Button
                            ref={add}
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={pictures.length >= 20}
                        >
                            <Plus aria-hidden="true" />
                            {t('Add picture')}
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
            {pictures.length > 0 ? (
                <AnimatedList className="grid grid-cols-[repeat(auto-fill,minmax(8.125rem,1fr))] items-start gap-x-5 gap-y-4">
                    {pictures.map((picture, index) => {
                        const id = `picture-alt-${index}`;
                        const error =
                            errors[`pictures.${index}.src`] ??
                            errors[`pictures.${index}.alt`];

                        return (
                            <AnimatedItem
                                key={picture.key}
                                className="grid gap-2"
                            >
                                <div className="relative">
                                    <img
                                        src={picture.src}
                                        alt=""
                                        className="aspect-square w-full rounded-md bg-muted object-cover"
                                    />
                                    {index === 0 && (
                                        <span className="absolute top-2 left-2 rounded-full bg-card px-2 text-xs/6 font-medium">
                                            {t('Main')}
                                        </span>
                                    )}
                                </div>
                                <Label
                                    htmlFor={id}
                                    className="text-xs/4 font-normal text-muted-foreground"
                                >
                                    {t('Alternative text')}
                                </Label>
                                <Textarea
                                    id={id}
                                    rows={2}
                                    aria-invalid={error ? true : undefined}
                                    aria-describedby={
                                        error ? `${id}-error` : undefined
                                    }
                                    className="min-h-0 text-sm/5"
                                    value={picture.alt}
                                    onChange={({ target }) =>
                                        onChange(
                                            pictures.map((other) =>
                                                other === picture
                                                    ? {
                                                          ...other,
                                                          alt: target.value,
                                                      }
                                                    : other,
                                            ),
                                        )
                                    }
                                />
                                <InputError
                                    id={`${id}-error`}
                                    message={error}
                                />
                                <PictureProblems
                                    src={picture.src}
                                    problems={problems}
                                />
                                <div className="flex items-center justify-between">
                                    {index > 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="-ml-3"
                                            onClick={() =>
                                                onChange([
                                                    picture,
                                                    ...pictures.filter(
                                                        (other) =>
                                                            other !== picture,
                                                    ),
                                                ])
                                            }
                                            aria-label={t(
                                                'Make main: picture :number',
                                                { number: index + 1 },
                                            )}
                                        >
                                            {t('Make main')}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="ml-auto size-8"
                                        aria-label={t(
                                            'Remove picture :number',
                                            { number: index + 1 },
                                        )}
                                        onClick={() => {
                                            flushSync(() =>
                                                onChange(
                                                    pictures.filter(
                                                        (other) =>
                                                            other !== picture,
                                                    ),
                                                ),
                                            );
                                            add.current?.focus();
                                        }}
                                    >
                                        <X />
                                    </Button>
                                </div>
                            </AnimatedItem>
                        );
                    })}
                </AnimatedList>
            ) : (
                <p className="text-sm/6 text-muted-foreground">
                    {t(
                        'No picture yet. Choose them from the library, the main one first.',
                    )}
                </p>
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
            <p key={rule} className="text-xs/5 text-warning">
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

/** Some sales channels ask for it. */
function ByAi({
    id,
    what,
    own,
    onChange,
}: {
    id: string;
    what: 'title' | 'description';
    own: Pick<
        OwnTexts,
        'title' | 'description' | 'title_by_ai' | 'description_by_ai'
    >;
    onChange: (said: Partial<OwnTexts>) => void;
}) {
    return (
        own[what] !== '' && (
            <span className="flex items-center gap-1.5">
                <Checkbox
                    id={id}
                    aria-label={t(
                        what === 'title'
                            ? 'An AI wrote it: the title'
                            : 'An AI wrote it: the description',
                    )}
                    checked={own[`${what}_by_ai`]}
                    onCheckedChange={(checked) =>
                        onChange({ [`${what}_by_ai`]: checked === true })
                    }
                />
                <Label
                    htmlFor={id}
                    className="text-xs/4 font-normal text-muted-foreground"
                >
                    {t('An AI wrote it')}
                </Label>
            </span>
        )
    );
}

/** What a language misses, for the button that opens it. */
const Progress = ({ title, description }: OwnTexts) =>
    (!title || !description) && (
        <span className="text-xs font-normal text-muted-foreground max-sm:sr-only">
            {t(title ? 'no description' : 'not shown')}
        </span>
    );

function Translation({
    tag,
    main,
    original,
    words,
    own,
    errors,
    onChange,
}: {
    tag: string;
    main: string;
    /** The texts in the language of the site. */
    original: Pick<OwnTexts, 'title' | 'description' | 'warnings' | 'slug'>;
    words: string[];
    own: OwnTexts;
    errors: Record<string, string>;
    onChange: (own: OwnTexts) => void;
}) {
    const name = languageName(tag);
    const mainName = languageName(main);
    const row = (
        field: 'title' | 'description' | 'warnings' | 'slug',
        label: string,
        control: (props: {
            id: string;
            lang: string | undefined;
            value: string;
            onChange: (event: { target: { value: string } }) => void;
            'aria-invalid': true | undefined;
            'aria-describedby': string | undefined;
        }) => ReactNode,
    ) => {
        const id = `${tag}-${field}`;
        const error = errors[`translations.${tag}.${field}`];

        return (
            <div className="grid gap-2">
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <Label htmlFor={id}>{label}</Label>
                    {(field === 'title' || field === 'description') && (
                        <ByAi
                            id={`${id}-by-ai`}
                            what={field}
                            own={own}
                            onChange={(said) => onChange({ ...own, ...said })}
                        />
                    )}
                </div>
                <div className={cn(grid.two, 'items-stretch gap-y-2')}>
                    <p
                        lang={main}
                        className={cn(
                            'rounded-md bg-muted px-3 py-2 text-sm/6 wrap-anywhere whitespace-pre-line',
                            original[field] === '' && 'text-muted-foreground',
                        )}
                    >
                        {original[field] ||
                            t('None in :main_name', { main_name: mainName })}
                    </p>
                    <div className="grid gap-2 [&>:is(input,textarea)]:h-full">
                        {control({
                            lang: field === 'slug' ? undefined : tag,
                            value: own[field],
                            onChange: ({ target }) =>
                                onChange({
                                    ...own,
                                    ...rewritten(field, target.value),
                                }),
                            id,
                            'aria-invalid': error ? true : undefined,
                            'aria-describedby': error
                                ? `${id}-error`
                                : undefined,
                        })}
                        <InputError id={`${id}-error`} message={error} />
                    </div>
                </div>
            </div>
        );
    };

    return (
        <>
            <SectionCard
                icon={Languages}
                title={t('In :name', { name })}
                description={t(
                    'Codes, stock and prices are the same. With every text empty, the product is not shown in :name.',
                    { name },
                )}
            >
                <div className="space-y-5">
                    {row('title', t('Title'), (props) => (
                        <Input {...props} maxLength={150} />
                    ))}
                    {row('description', t('Description'), (props) => (
                        <Textarea {...props} rows={7} maxLength={5000} />
                    ))}
                    {row('warnings', t('Warnings', {}, 'product'), (props) => (
                        <Textarea {...props} rows={1} maxLength={5000} />
                    ))}
                    {row('slug', t('Name in the address'), (props) => (
                        <Input
                            {...props}
                            maxLength={150}
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder={t('Made from the title')}
                        />
                    ))}
                </div>
            </SectionCard>
            {words.length > 0 && (
                <SectionCard
                    id={`${tag}-words`}
                    icon={Languages}
                    title={t('Words of the choices')}
                    description={t('Leave one empty when it is the same.')}
                    flush
                >
                    <div className="md:[&_:is(th,td):first-child]:pl-6 md:[&_:is(th,td):last-child]:pr-6">
                        <DataTable
                            className="min-w-80"
                            columns={[
                                { title: mainName, width: '50%' },
                                { title: name, width: '50%' },
                            ]}
                        >
                            {words.map((word) => (
                                <AnimatedRow
                                    key={word}
                                    className="border-b last:border-0"
                                >
                                    <th
                                        scope="row"
                                        lang={main}
                                        className="px-4 py-2.5 text-left font-normal wrap-anywhere"
                                    >
                                        {word}
                                    </th>
                                    <td className="px-4 py-2.5">
                                        <Input
                                            id={`${tag}-word-${word}`}
                                            lang={tag}
                                            aria-label={t(':word in :name', {
                                                word,
                                                name,
                                            })}
                                            maxLength={100}
                                            value={own.words[word] ?? ''}
                                            onChange={({ target }) =>
                                                onChange({
                                                    ...own,
                                                    words: {
                                                        ...own.words,
                                                        [word]: target.value,
                                                    },
                                                })
                                            }
                                        />
                                    </td>
                                </AnimatedRow>
                            ))}
                        </DataTable>
                    </div>
                    <InputError
                        className="px-5 py-3 md:px-6"
                        message={errors[`translations.${tag}.words`]}
                    />
                </SectionCard>
            )}
        </>
    );
}

function Line({
    id,
    label,
    beside,
    hint,
    error,
    required,
    value,
    onChange,
    ...input
}: Omit<ComponentProps<typeof Input>, 'value' | 'onChange'> & {
    id: string;
    label: string;
    beside?: ReactNode;
    hint?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow
            id={id}
            label={label}
            beside={beside}
            hint={hint}
            error={error}
            required={required}
        >
            {(control) =>
                input.type === 'date' ? (
                    <DateField {...control} value={value} onChange={onChange} />
                ) : (
                    <Input
                        {...control}
                        {...input}
                        value={value}
                        onChange={({ target }) => onChange(target.value)}
                    />
                )
            }
        </FieldRow>
    );
}

function Area({
    id,
    label,
    beside,
    hint,
    error,
    value,
    onChange,
    ...textarea
}: Omit<ComponentProps<typeof Textarea>, 'value' | 'onChange'> & {
    id: string;
    label: string;
    beside?: ReactNode;
    hint?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow
            id={id}
            label={label}
            beside={beside}
            hint={hint}
            error={error}
        >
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

Product.layout = ({ head }: ProductProps) => ({
    breadcrumbs: productBreadcrumbs(head),
});
