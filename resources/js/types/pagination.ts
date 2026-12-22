/** One page of a list, as App\Listing sends it. */
export type Paginated<T> = {
    data: T[];
    /** The previous page, the numbers around the current one and the next page. */
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
    search: string;
};
