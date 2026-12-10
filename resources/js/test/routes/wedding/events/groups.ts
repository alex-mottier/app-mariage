type Args = { wedding: string; event: string; group: string };

const path = ({ wedding, event, group }: Args) =>
    `/w/${wedding}/events/${event}/groups/${group}`;

export const invite = { url: path };

export const uninvite = { url: path };
