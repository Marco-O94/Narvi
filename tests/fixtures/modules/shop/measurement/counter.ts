import type { MeasurementScript } from '@/lib/measure';

/** Counts in the page itself, under the names that a real tool would want. */
const counter: MeasurementScript = (settings) => {
    const counted: unknown[] = [];
    Object.assign(window, { counted });

    return ({ name, fields }) =>
        counted.push(
            name === 'cart_add'
                ? { property: settings.property, add_to_cart: fields.sku }
                : { property: settings.property, [name]: fields },
        );
};

export default counter;
