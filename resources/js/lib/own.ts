/**
 * The one way for a block to read an object with a name that is not written in the code: `own(sizes, size)` and not
 * `sizes[size]`, which for a name such as "constructor" reads what every object inherits. Such a name gives `undefined`.
 */
export function own<T extends object, K extends keyof T>(
    object: T,
    name: K,
): T[K] | undefined {
    // An object as the name could give one text to this check and another to the read.
    const key = String(name) as K;

    return Object.hasOwn(object, key) ? object[key] : undefined;
}
