type Args = { wedding: string; event: string; person: string };

const path = ({ wedding, event, person }: Args) =>
    `/w/${wedding}/events/${event}/people/${person}`;

export const except = { url: path };

export const clear = { url: path };
