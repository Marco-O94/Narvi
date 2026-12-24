import { scripts } from '@/lib/measure-scripts';
import events from '../../../schemas/events.json';

/** The part of JSON Schema that schemas/events.json uses. PHP reads the same file. */
type Schema = {
    type: string;
    pattern?: string;
    enum?: string[];
    minimum?: number;
    maxItems?: number;
    items?: Schema;
    properties?: Record<string, Schema>;
};

/** Everything that a page of the public site can say, with its fields. What is not in the list never leaves it. */
type Events = { [N in keyof typeof events]: (typeof events)[N]['example'] };

/** One event, with its name: a check of the name tells which fields there are. */
export type MeasuredEvent = {
    [N in keyof Events]: {
        name: N;
        fields: Events[N];
        /** Only when the server may say the same event: give it to a tool that then counts both as one. */
        id?: string;
    };
}[keyof Events];

/**
 * The default export of the script of an adapter. It loads the tool with the settings that the adapter gives to every
 * visitor. It is called once, and only after the visitor agreed.
 */
export type MeasurementScript = (
    settings: Record<string, unknown>,
) => MeasurementTool | Promise<MeasurementTool>;

export type MeasurementTool = {
    /** Translates an event and gives it to the tool. The page may close at once: send with "keepalive" or a beacon. */
    send: (event: MeasuredEvent, page: MeasuredPage) => void;
    /** The visitor withdrew, or the next page is measured by nothing: send nothing more, not even while the page closes. It is loaded again right after. */
    stop?: () => void;
};

/** Where it happened. Give this to a tool in place of the address in the browser, which can hold a code or an email. */
export type MeasuredPage = {
    /** With "utm_" parameters when they brought the visitor here, and with no other. */
    address: string;
    title: string;
    /** The page before this one. On the first, only the site that the visitor came from. Empty when there is none. */
    referrer: string;
};

/** "necessary" is a tool that the owner of the site exempted. */
export type Purpose = 'necessary' | 'statistics' | 'marketing';

/** What App\Measurement sends. */
export type Measurement = {
    /** The version of the question, or null when nobody can ask it: then only what is necessary is loaded. */
    consent: string | null;
    tools: {
        /** "<module>/<script>". */
        name: string;
        title: string;
        purpose: Purpose;
        settings: Record<string, unknown>;
        /** Other settings are another version. */
        version: string;
        /** How the names start of what it leaves in the browser. */
        leaves: string[];
    }[];
};

type Tool = Measurement['tools'][number];

/** What the visitor chose, in the cookie "narvi_consent" as JSON. */
export type Choice = {
    version: string;
    date: string;
    /** Those that the visitor agreed to. */
    purposes: Purpose[];
    /** Those that the visitor was asked about, as "<name>@<version>": a new one, or other settings, ask again. */
    tools: string[];
    /** Whether the browser already said no when the visitor chose. */
    signal: boolean;
};

const named = ({ name, version }: Tool) => `${name}@${version}`;

/** What the pages need from the page of Inertia. */
type InertiaPage = {
    url: string;
    props: Record<string, unknown>;
    flash?: Record<string, unknown>;
};

/** What the current page is measured by. Empty in the panel, where nothing is. */
const nothing: Measurement = { consent: null, tools: [] };
let current = nothing;
/** By name, once each. Null when it could not start. */
const started = new Map<string, Promise<MeasurementTool | null>>();
let measuredPath: string | undefined;
let measured: MeasuredPage = { address: '', title: '', referrer: '' };
/** The product that this page showed last, for who agrees while looking at it. */
let viewed: Events['product_view'] | undefined;
/** Resolved once the browser shows the address of the page. */
let isShown: Promise<unknown> = Promise.resolve();
let isListening = false;

/**
 * What the server says that a form did, in its flash "measured": an event in place of "form_sent", or null when it counts as
 * nothing.
 */
export function measureForm(
    action: string,
    flash: Record<string, unknown> | undefined,
) {
    if (flash?.measured !== undefined) {
        const event = flash.measured as MeasuredEvent | null;

        if (event) {
            measure(event.name, event.fields, event.id);
        }

        return;
    }

    // The server says it too, with the same one.
    measure(
        'form_sent',
        { form: action },
        flash?.sent_id as string | undefined,
    );
}

/** Say that something happened, to every tool that the visitor agreed to. With none it does nothing, and answers false. */
export function measure<N extends keyof Events>(
    name: N,
    fields: Events[N],
    id?: string,
): boolean {
    if (current.tools.length > 0) {
        if (name === 'product_view') {
            viewed = fields as Events['product_view'];
        }

        deliver(name, fields, current.tools, id);
    }

    return current.tools.some(isAllowed);
}

function deliver(
    name: keyof Events,
    fields: unknown,
    tools: Tool[],
    id?: string,
) {
    if (!Object.hasOwn(events, name)) {
        report(`"${name}" is not an event`);

        return;
    }

    const clean = cleaned(fields, events[name].fields, name);

    if (clean === undefined) {
        report(`The event "${name}" has a wrong value and is not sent`);

        return;
    }

    const page = measured;

    for (const tool of tools.filter(isAllowed)) {
        void isShown
            .then(() => connect(tool))
            .then((connected) => {
                try {
                    // A copy: a tool that changes it does not change what the others get.
                    connected?.send(
                        structuredClone({
                            name,
                            fields: clean,
                            ...(id && { id }),
                        }) as MeasuredEvent,
                        { ...page },
                    );
                } catch (error) {
                    console.error(error);
                }
            });
    }
}

/** For who writes a block. Never the value, which could be what must not leave the page. */
function report(problem: string) {
    if (import.meta.env.DEV) {
        console.warn(`${problem}: see schemas/events.json.`);
    }
}

/** The value with only the fields of the schema, and all of them, or undefined. */
function cleaned(value: unknown, schema: Schema, at: string): unknown {
    if (schema.properties) {
        const given = Object(value) as Record<string, unknown>;
        const known = schema.properties;
        const fields = Object.entries(known).map(
            ([name, field]) => [name, cleaned(given[name], field, at)] as const,
        );

        for (const name of Object.keys(given)) {
            if (!Object.hasOwn(known, name)) {
                report(`"${name}" is not a field of "${at}" and is left out`);
            }
        }

        return fields.some(([, field]) => field === undefined)
            ? undefined
            : Object.fromEntries(fields);
    }

    if (schema.items) {
        const { items, maxItems = 0 } = schema;
        const list =
            Array.isArray(value) && value.length <= maxItems
                ? value.map((item) => cleaned(item, items, at))
                : [undefined];

        return list.includes(undefined) ? undefined : list;
    }

    const isValid =
        schema.type === 'integer'
            ? Number.isSafeInteger(value) &&
              (value as number) >= (schema.minimum ?? 0)
            : typeof value === 'string' &&
              (schema.enum?.includes(value) ??
                  new RegExp(schema.pattern ?? '', 'u').test(value));

    return isValid ? value : undefined;
}

/** What a site writes in the address of its campaigns. A value that could be an email is left out. */
const campaign = /^utm_(source|medium|campaign|term|content|id)$/;
const campaignValue = /^[\p{L}\p{N} _.~|:-]{1,100}$/u;

function describe(url: string, path: string, title: unknown): MeasuredPage {
    // A path that is not measured does not go out with what happens on its page either.
    const address = new URL(
        cleaned(path, events.page_view.fields.properties.path, 'page_view')
            ? path
            : '/',
        window.location.href,
    );

    for (const [name, value] of new URL(url, address).searchParams) {
        if (campaign.test(name) && campaignValue.test(value)) {
            address.searchParams.set(name, value);
        }
    }

    return {
        address: address.href,
        title: typeof title === 'string' ? title : '',
        referrer:
            measuredPath !== undefined
                ? measured.address.replace(/\?.*$/, '')
                : URL.canParse(document.referrer)
                  ? new URL('/', document.referrer).href
                  : '',
    };
}

/**
 * For app.tsx, with each page that is about to be shown. Nothing is sent before "shown": some tools read the address of the
 * browser by themselves.
 */
export function measurePage(
    { url, props, flash }: InertiaPage,
    shown?: Promise<unknown>,
) {
    // In a frame of the panel, which shows a public page next to its proposed version, nobody visits it.
    current =
        (window.frameElement
            ? undefined
            : (props.measurement as Measurement | undefined)) ?? nothing;

    if (current.tools.length === 0) {
        measuredPath = undefined;

        if (started.size > 0) {
            // A tool of the page before still runs, and this one may show what no tool shall see, such as an order. It is opened again without them.
            end([...started.values()]);
            void (shown ?? Promise.resolve()).then(() =>
                window.location.reload(),
            );
        }

        return;
    }

    const path = url.replace(/[?#].*$/, '');

    // The same page again: only its props are new, as after a form.
    if (path !== measuredPath) {
        measured = describe(url, path, props.title);
        isShown = shown ?? Promise.resolve();
        measuredPath = path;
        viewed = undefined;
        measure('page_view', { path });
    }

    if (!isListening) {
        isListening = true;

        if (refuses()) {
            // Also what is left of a yes from before the signal.
            forget(askedAbout(current).filter((tool) => !isAllowed(tool)));
        }

        // Before the block hears of it, which could stop the event.
        // shortcut: not the middle button, which opens a tab. Listen to "auxclick" too when somebody misses those.
        document.addEventListener('click', measureLink, true);

        // The browser sent this form by itself, before the scripts were there.
        if (typeof flash?.sent === 'string') {
            measureForm(flash.sent, flash);
        }
    }
}

/** Start a tool the first time. */
function connect(tool: Tool) {
    const connected = started.get(tool.name) ?? start(tool);
    started.set(tool.name, connected);

    return connected;
}

async function start({
    name,
    settings,
}: Tool): Promise<MeasurementTool | null> {
    try {
        // After the page, so that it never delays the first image.
        if (document.readyState !== 'complete') {
            await new Promise((done) =>
                window.addEventListener('load', done, { once: true }),
            );
        }

        const { default: begin } = await scripts[`../measurement/${name}.ts`]();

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

const files =
    /\.(7z|apk|csv|dmg|docx?|epub|exe|gz|mp3|mp4|msi|od[pst]|pdf|pkg|pptx?|rar|rtf|txt|xlsx?|zip)$/i;

/** Links are recognized by their address, so no block does anything for them. */
function measureLink({ target }: MouseEvent) {
    const link = target instanceof Element ? target.closest('a[href]') : null;
    const address = link?.getAttribute('href') ?? '';
    const contact = contacts.find(([, pattern]) => pattern.test(address));

    if (contact) {
        measure('contact_click', { kind: contact[0] });

        return;
    }

    if (!link || !URL.canParse(address, window.location.href)) {
        return;
    }

    const { protocol, host, hostname, pathname } = new URL(
        address,
        window.location.href,
    );

    if (!/^https?:$/.test(protocol)) {
        return;
    }

    if (link.hasAttribute('download') || files.test(pathname)) {
        measure('file_download', { file: pathname });
    } else if (host !== window.location.host) {
        measure('outbound_click', { host: hostname });
    }
}

const COOKIE = 'narvi_consent';
/** After that the question comes again: the Italian Garante asks for six months at least, also after a refusal. */
const REMEMBERED = 180 * 24 * 60 * 60;

/** Read each time, so that a choice made in another tab counts here too. */
export function choice(): Choice | null {
    try {
        const stored = JSON.parse(
            decodeURIComponent(
                document.cookie.match(`(?:^|; )${COOKIE}=([^;]*)`)?.[1] ?? '',
            ),
        ) as Partial<Choice> | null;

        return typeof stored?.version === 'string' &&
            stored.version === current.consent &&
            Array.isArray(stored.purposes) &&
            Array.isArray(stored.tools) &&
            // Turned on after a yes, the signal takes it back.
            (!refuses() || stored.signal === true)
            ? (stored as Choice)
            : null;
    } catch {
        return null;
    }
}

/** The browser says no for its visitor, with Global Privacy Control or Do Not Track. */
const refuses = () =>
    (navigator as { globalPrivacyControl?: boolean }).globalPrivacyControl ===
        true || navigator.doNotTrack === '1';

/** The gate. Until it opens nothing of a tool is downloaded, and what happens is not kept for later. */
export function isAllowed(tool: Tool): boolean {
    const { purpose } = tool;
    const chosen = purpose === 'necessary' ? null : choice();

    return (
        purpose === 'necessary' ||
        (chosen !== null &&
            chosen.purposes.includes(purpose) &&
            chosen.tools.includes(named(tool)))
    );
}

/** The tools that a visitor is asked about. */
export const askedAbout = ({ consent, tools }: Measurement) =>
    consent === null
        ? []
        : tools.filter(({ purpose }) => purpose !== 'necessary');

/**
 * Whether the question must come by itself. Not for a browser that already says no: that is a refusal until the visitor opens
 * the question and agrees.
 */
export function mustAsk(): boolean {
    const answered = choice()?.tools ?? [];

    return (
        !refuses() &&
        askedAbout(current).some((tool) => !answered.includes(named(tool)))
    );
}

/** The visitor answered the question. Only the purposes in the list are agreed to. */
export function choose(purposes: Purpose[]) {
    const asked = askedAbout(current);
    const before = asked.filter(isAllowed);
    const value: Choice = {
        version: current.consent ?? '',
        date: new Date().toISOString(),
        purposes,
        tools: asked.map(named),
        signal: refuses(),
    };
    const secure = window.location.protocol === 'https:' ? '; secure' : '';
    document.cookie = `${COOKIE}=${encodeURIComponent(JSON.stringify(value))}; path=/; max-age=${REMEMBERED}; samesite=lax${secure}`;

    const refused = asked.filter((tool) => !isAllowed(tool));
    const running = refused.flatMap(({ name }) => started.get(name) ?? []);
    forget(refused);

    if (running.length > 0) {
        end(running);

        // Only a new page is sure to be without the script. After the lines above, which run before any timer.
        setTimeout(() => {
            forget(refused);
            window.location.reload();
        });

        return;
    }

    // This page is what the visitor sees while agreeing.
    if (measuredPath !== undefined) {
        const agreed = asked.filter((tool) => !before.includes(tool));
        deliver('page_view', { path: measuredPath }, agreed);

        if (viewed) {
            deliver('product_view', viewed, agreed);
        }
    }
}

/** Stop tools that run. The page must be loaded again right after: only a new one is sure to be without their scripts. */
function end(running: Promise<MeasurementTool | null>[]) {
    for (const tool of running) {
        void tool.then((connected) => connected?.stop?.()).catch(console.error);
    }

    // Many tools send what they still have, or how long the visit was, when the page closes.
    for (const closing of [
        'blur',
        'visibilitychange',
        'pagehide',
        'beforeunload',
        'unload',
    ]) {
        window.addEventListener(
            closing,
            (event) => event.stopImmediatePropagation(),
            true,
        );
    }
}

/** Delete what the tools left, as far as a page can: not a cookie of another site, or one that only the server reads. */
function forget(tools: Tool[]) {
    const starts = tools.flatMap(({ leaves }) => leaves);
    // Two tools of one company can share a name, and the one that goes on keeps it. Of "_ga" and "_gac_" the longer one says whose it is.
    const kept = current.tools
        .filter(isAllowed)
        .flatMap(({ leaves }) => leaves);
    const longest = (list: string[], name: string) =>
        Math.max(
            0,
            ...list
                .filter((start) => name.startsWith(start))
                .map(({ length }) => length),
        );
    const isTheirs = (name: string) =>
        longest(starts, name) > longest(kept, name);
    const labels = window.location.hostname.split('.');
    // A tool often sets a cookie for the whole domain, and only the same domain deletes it.
    const domains = labels.map(
        (_, index) => `; domain=${labels.slice(index).join('.')}`,
    );

    for (const cookie of document.cookie.split('; ')) {
        const [name] = cookie.split('=');

        if (isTheirs(name)) {
            for (const domain of ['', ...domains]) {
                document.cookie = `${name}=; path=/; max-age=0${domain}`;
            }
        }
    }

    try {
        for (const storage of [window.localStorage, window.sessionStorage]) {
            Object.keys(storage)
                .filter(isTheirs)
                .forEach((name) => storage.removeItem(name));
        }
    } catch {
        // The browser gives this page no storage, so there is nothing in it.
    }
}
