type Args = { wedding: string; person: string };

const base = (wedding: string) => `/w/${wedding}/guests/people`;

export const store = {
    url: (wedding: string) => base(wedding),
};

export const update = {
    url: ({ wedding, person }: Args) => `${base(wedding)}/${person}`,
};
