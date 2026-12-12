type Args = { wedding: string; event: string };

export const show = {
    url: (
        { wedding, event }: Args,
        options?: { query?: Record<string, string> },
    ) => {
        const query = new URLSearchParams(options?.query ?? {}).toString();

        return `/w/${wedding}/events/${event}/responses${query === '' ? '' : `?${query}`}`;
    },
};
