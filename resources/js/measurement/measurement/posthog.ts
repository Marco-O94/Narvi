import type {
    MeasuredEvent,
    MeasuredPage,
    MeasurementScript,
} from '@/lib/measure';
import { decimal, isSale, load, products, total } from '@/lib/measure-tool';

type Captured = {
    properties: Record<string, unknown>;
    $set?: object;
    $set_once?: object;
} | null;

/** What PostHog reads of the address and of the page before, such as "$pathname" and "$session_entry_url". */
const ofTheAddress = /url|path|referr|entry|initial|^\$set/i;

type PostHog = {
    init: (key: string, configuration: object) => void;
    capture: (name: string, properties: object) => void;
};

function translated(event: MeasuredEvent): [string, object] {
    if (event.name === 'page_view') {
        return ['$pageview', {}];
    }

    if (!isSale(event)) {
        return [event.name, event.fields];
    }

    const { name, fields } = event;
    const amount = (value: number) => decimal(value, fields.currency);

    return [
        name,
        {
            ...(name === 'purchase' && { order: fields.order }),
            items: products(event).map((item) => ({
                ...item,
                value: amount(item.value),
            })),
            value: amount(total(event)),
            currency: fields.currency,
        },
    ];
}

/** https://posthog.com/docs/libraries/js/config */
const start: MeasurementScript = async (settings) => {
    const region = String(settings.region);
    const hasCookies = settings.cookies === true;
    // A recording follows one visitor, which PostHog cannot do without cookies.
    const hasRecordings = hasCookies && settings.recordings === true;
    let current: MeasuredPage = { address: '', title: '', referrer: '' };
    let given: object = {};
    await load(`https://${region}-assets.i.posthog.com/static/array.js`, {
        crossorigin: 'anonymous',
    });
    const { posthog } = window as unknown as { posthog: PostHog };
    posthog.init(String(settings.projectKey), {
        api_host: `https://${region}.i.posthog.com`,
        ...(hasCookies
            ? { persistence: 'localStorage+cookie' }
            : { cookieless_mode: 'always' }),
        // The panel of PostHog could turn on each of these. Only the events of Narvi are sent.
        autocapture: false,
        rageclick: false,
        capture_pageview: false,
        capture_pageleave: false,
        capture_dead_clicks: false,
        capture_exceptions: false,
        capture_heatmaps: false,
        capture_performance: false,
        disable_surveys: true,
        disable_session_recording: !hasRecordings,
        // Recordings need both, and nothing else does.
        disable_external_dependency_loading: !hasRecordings,
        advanced_disable_flags: !hasRecordings,
        // PostHog adds what it reads in the browser. The parameters of the address, such as "utm_term" and "gclid", have no "$": of the
        // names without one, only ours and those that PostHog needs go out.
        before_send: (event: Captured) => {
            if (!event) {
                return event;
            }

            const { properties } = event;
            const isRecording = !('$current_url' in properties);
            delete event.$set;
            delete event.$set_once;

            for (const name of Object.keys(properties)) {
                if (
                    name.startsWith('$')
                        ? ofTheAddress.test(name)
                        : !['token', 'distinct_id'].includes(name) &&
                          !(name in given)
                ) {
                    delete properties[name];
                }
            }

            if (!isRecording && current.address) {
                const { pathname, searchParams } = new URL(current.address);
                Object.assign(properties, {
                    ...Object.fromEntries(searchParams),
                    $current_url: current.address,
                    $pathname: pathname,
                    $referrer: current.referrer || '$direct',
                    $referring_domain: current.referrer
                        ? new URL(current.referrer).hostname
                        : '$direct',
                    title: current.title,
                });
            }

            return event;
        },
    });

    return {
        send: (event, page) => {
            const [name, fields] = translated(event);
            current = page;
            given = fields;
            posthog.capture(name, fields);
        },
    };
};

export default start;
