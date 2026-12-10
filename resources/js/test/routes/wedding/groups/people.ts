type Args = { wedding: string; group: string };

export const add = {
    url: ({ wedding, group }: Args) =>
        `/w/${wedding}/guests/groups/${group}/people`,
};

export const remove = {
    url: ({ wedding, group, person }: Args & { person: string }) =>
        `/w/${wedding}/guests/groups/${group}/people/${person}`,
};
