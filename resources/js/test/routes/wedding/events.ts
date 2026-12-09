type Args = { wedding: string; event: string };

const base = (wedding: string) => `/w/${wedding}/events`;

export const store = {
    url: (wedding: string) => base(wedding),
};

export const storeMany = {
    url: (wedding: string) => `${base(wedding)}/batch`,
};

export const update = {
    url: ({ wedding, event }: Args) => `${base(wedding)}/${event}`,
};

export const destroy = {
    url: ({ wedding, event }: Args) => `${base(wedding)}/${event}`,
};
