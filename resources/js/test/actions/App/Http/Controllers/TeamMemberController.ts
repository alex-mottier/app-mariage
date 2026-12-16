type Args = { wedding: string; membership: string };

export const destroy = {
    url: ({ wedding, membership }: Args) => `/w/${wedding}/team/${membership}`,
};
