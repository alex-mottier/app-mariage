export const accept = (wedding: string) => ({
    url: `/w/${wedding}/guests/households/merge`,
});

export const acceptAll = (wedding: string) => ({
    url: `/w/${wedding}/guests/households/merge-all`,
});

export const move = ({
    wedding,
    person,
}: {
    wedding: string;
    person: string;
}) => ({ url: `/w/${wedding}/guests/people/${person}/move` });
