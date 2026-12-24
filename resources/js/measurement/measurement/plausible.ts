import type {
    MeasuredEvent,
    MeasuredPage,
    MeasurementScript,
} from '@/lib/measure';
import { decimal, load, total } from '@/lib/measure-tool';

type Plausible = {
    (name: string, options?: object): void;
    /** What the script starts with once it is there. */
    o?: object;
};

/** The goals that Plausible has for these, and our names for the others. https://plausible.io/docs/custom-event-goals */
function translated(event: MeasuredEvent): [string, object?] {
    const { name, fields } = event;

    switch (name) {
        case 'page_view':
            return ['pageview'];
        case 'contact_click':
            return [name, { props: { kind: fields.kind } }];
        case 'outbound_click':
            return [
                'Outbound Link: Click',
                { props: { url: `https://${fields.host}` } },
            ];
        case 'file_download':
            return ['File Download', { props: { url: fields.file } }];
        case 'form_sent':
            return ['Form: Submission', { props: { path: fields.form } }];
        default:
            return [
                name,
                {
                    ...('sku' in fields && { props: { sku: fields.sku } }),
                    // Only what was paid: Plausible adds up every amount of a goal.
                    ...(name === 'purchase' && {
                        revenue: {
                            currency: fields.currency,
                            amount: decimal(total(event), fields.currency),
                        },
                    }),
                },
            ];
    }
}

const start: MeasurementScript = async (settings) => {
    const scope = window as unknown as { plausible: Plausible };
    let current: MeasuredPage;
    scope.plausible = Object.assign(() => {}, {
        o: {
            autoCapturePageviews: false,
            // Narvi says these, and the panel of Plausible could turn them on.
            outboundLinks: false,
            fileDownloads: false,
            formSubmissions: false,
            transformRequest: (request: object) => ({
                ...request,
                u: current.address,
                r: current.referrer || null,
            }),
        },
    });
    await load(
        `${String(settings.address).replace(/\/$/, '')}/js/${String(settings.script)}.js`,
    );

    return {
        send: (event, page) => {
            current = page;
            scope.plausible(...translated(event));
        },
    };
};

export default start;
