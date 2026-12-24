import { scripts } from '@/lib/measure-scripts';

/** Gives the value as it may leave the page, or undefined when it is not what the event says. */
type Clean<T> = (value: unknown) => T | undefined;

type Cleaned<T> = { [K in keyof T]: T[K] extends Clean<infer V> ? V : never };

const text =
    (pattern: RegExp): Clean<string> =>
    (value) =>
        typeof value === 'string' && pattern.test(value) ? value : undefined;

const oneOf =
    <T extends string>(...values: T[]): Clean<T> =>
    (value) =>
        values.find((allowed) => allowed === value);

const whole =
    (minimum: number): Clean<number> =>
    (value) =>
        Number.isSafeInteger(value) && (value as number) >= minimum
            ? (value as number)
            : undefined;

/** Only the fields that are listed, and all of them. */
const only =
    <T extends Record<string, Clean<unknown>>>(fields: T): Clean<Cleaned<T>> =>
    (value) => {
        const given = Object(value) as Record<string, unknown>;
        const clean = Object.entries(fields).map(
            ([name, field]) => [name, field(given[name])] as const,
        );

        return clean.some(([, field]) => field === undefined)
            ? undefined
            : (Object.fromEntries(clean) as Cleaned<T>);
    };

const many =
    <T>(item: Clean<T>): Clean<T[]> =>
    (value) => {
        const clean = Array.isArray(value) ? value.map(item) : [undefined];

        return clean.includes(undefined) ? undefined : (clean as T[]);
    };

// None of them takes a space, "+" or "@", also as the browser writes them in an address: a sentence, an international number or an email address does not get through.
const path = text(/^\/(?!.*%(?:20|2b|40))[^\s@+?#]{0,500}$/i);
const code = text(/^[\w./-]{1,100}$/);
const quantity = whole(1);
const money = {
    /** In the smallest unit of the currency, such as cents. */
    value: whole(0),
    currency: text(/^[A-Z]{3}$/),
};
const items = many(only({ sku: code, quantity, value: money.value }));

/** Everything that a page of the public site can say. What is not here never leaves it. */
const events = {
    page_view: only({ path }),
    contact_click: only({ kind: oneOf('telephone', 'email', 'message') }),
    /** The route that accepted the form. */
    form_sent: only({ form: path }),
    product_view: only({ sku: code, ...money }),
    cart_add: only({ sku: code, quantity, ...money }),
    checkout_start: only({ items, ...money }),
    purchase: only({ order: code, items, ...money }),
};

type Events = {
    [N in keyof typeof events]: NonNullable<ReturnType<(typeof events)[N]>>;
};

/** One event, with its name: a check of the name tells which fields there are. */
export type MeasuredEvent = {
    [N in keyof Events]: { name: N; fields: Events[N] };
}[keyof Events];

/**
 * The default export of the script of an adapter. It loads the tool with the settings that the adapter gives to every
 * visitor, and returns what translates an event for it.
 */
export type MeasurementScript = (
    settings: Record<string, unknown>,
) => Send | Promise<Send>;

type Send = (event: MeasuredEvent) => void;

type Purpose = 'necessary' | 'statistics' | 'marketing';

/** What App\PublicPage sends for each adapter that is connected. */
type Adapter = {
    script: string;
    purpose: Purpose;
    settings: Record<string, unknown>;
};

/** What the pages need from the page of Inertia. */
type MeasuredPage = {
    url: string;
    props: Record<string, unknown>;
    flash?: Record<string, unknown>;
};

/**
 * Consent goes here: a visitor who agrees adds a purpose, and connect() then loads the scripts that waited for it. Until
 * then nothing of them is downloaded, and what happens is not kept for later.
 */
const allowed = new Set<Purpose>(['necessary']);

/** What the current page is measured by. Empty in the panel, where nothing is. */
let adapters: Adapter[] = [];
/** By script, once each. Null when it could not start. */
const senders = new Map<string, Promise<Send | null>>();
let measuredPath: string | undefined;
let isListening = false;

/** Say that something happened, to every tool that the site connects. With none it does nothing. */
export function measure<N extends keyof Events>(name: N, fields: Events[N]) {
    if (adapters.length === 0 || !Object.hasOwn(events, name)) {
        return;
    }

    const clean = events[name](fields);

    if (clean === undefined) {
        console.warn(`The event "${name}" is not measured: see measure.ts.`);

        return;
    }

    for (const sender of connect()) {
        void sender.then((send) => {
            try {
                // A copy: a tool that changes it does not change what the others get.
                send?.(structuredClone({ name, fields: clean } as never));
            } catch (error) {
                console.error(error);
            }
        });
    }
}

/** For app.tsx, with each page that is about to be shown. */
export function measurePage({ url, props, flash }: MeasuredPage) {
    // In a frame of the panel, which shows a public page next to its proposed version, nobody visits it.
    adapters = window.frameElement
        ? []
        : ((props.measurement as Adapter[] | undefined) ?? []);

    if (adapters.length === 0) {
        measuredPath = undefined;

        return;
    }

    const path = url.replace(/[?#].*$/, '');

    // The same page again: only its props are new, as after a form.
    if (path !== measuredPath) {
        measuredPath = path;
        measure('page_view', { path });
    }

    if (!isListening) {
        isListening = true;
        // Before the block hears of it, which could stop the event.
        document.addEventListener('click', measureContact, true);

        // The browser sent this form by itself, before the scripts were there.
        if (typeof flash?.sent === 'string') {
            measure('form_sent', { form: flash.sent });
        }
    }
}

/** The adapters whose purpose is allowed, each started the first time. */
const connect = () =>
    adapters
        .filter(({ purpose }) => allowed.has(purpose))
        .map((adapter) => {
            const sender = senders.get(adapter.script) ?? start(adapter);
            senders.set(adapter.script, sender);

            return sender;
        });

async function start({ script, settings }: Adapter): Promise<Send | null> {
    try {
        // After the page, so that it never delays the first image.
        if (document.readyState !== 'complete') {
            await new Promise((done) =>
                window.addEventListener('load', done, { once: true }),
            );
        }

        const { default: begin } =
            await scripts[`../measurement/${script}.ts`]();

        return await begin(settings);
    } catch (error) {
        console.error(error);

        return null;
    }
}

const contacts = [
    ['telephone', /^\s*tel:/i],
    ['email', /^\s*mailto:/i],
    [
        'message',
        /^\s*((sms|whatsapp|tg):|(https?:)?\/\/(wa\.me|(api|web)\.whatsapp\.com|t\.me|m\.me|signal\.me)([/?#]|$))/i,
    ],
] as const;

/** Links are recognized by their address, so no block does anything for it. */
function measureContact({ target }: MouseEvent) {
    const address =
        target instanceof Element
            ? target.closest('a[href]')?.getAttribute('href')
            : null;
    const contact = contacts.find(([, pattern]) => pattern.test(address ?? ''));

    if (contact) {
        measure('contact_click', { kind: contact[0] });
    }
}
