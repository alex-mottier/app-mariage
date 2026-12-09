type Args = { wedding: string; import: string };

const base = (wedding: string) => `/w/${wedding}/guests/import`;

export const stage = (wedding: string) => ({
    url: base(wedding),
    method: 'post' as const,
});

export const start = ({ wedding, import: id }: Args) => ({
    url: `${base(wedding)}/${id}`,
    method: 'post' as const,
});

export const discard = ({ wedding, import: id }: Args) => ({
    url: `${base(wedding)}/${id}`,
    method: 'delete' as const,
});
