export const store = {
    url: (wedding: string) => `/w/${wedding}/guests/qr-pdf`,
};

export const download = {
    url: ({ wedding, export: id }: { wedding: string; export: string }) =>
        `/w/${wedding}/guests/qr-pdf/${id}`,
};
