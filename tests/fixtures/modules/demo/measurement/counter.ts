import type { MeasurementScript } from '@/lib/measure';

/** Counts in the page itself, under the names that a real tool would want. */
const counter: MeasurementScript = (settings) => {
    const counted: unknown[] = [];
    let isStopped = false;
    Object.assign(window, { counted });

    return {
        send: ({ name, fields }) => {
            if (!isStopped) {
                counted.push(
                    name === 'cart_add'
                        ? {
                              property: settings.property,
                              add_to_cart: fields.sku,
                          }
                        : { property: settings.property, [name]: fields },
                );
            }
        },
        stop: () => {
            isStopped = true;
        },
    };
};

export default counter;
