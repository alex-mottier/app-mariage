type Args = { wedding: string; household: string };

const base = (wedding: string) => `/w/${wedding}/guests/households`;

export const store = {
    url: (wedding: string) => base(wedding),
};

export const update = {
    url: ({ wedding, household }: Args) => `${base(wedding)}/${household}`,
};

export const destroy = {
    url: ({ wedding, household }: Args) => `${base(wedding)}/${household}`,
};
