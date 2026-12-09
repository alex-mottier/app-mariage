type Args = { wedding: string; household: string };

const base = ({ wedding, household }: Args) =>
    `/w/${wedding}/guests/households/${household}/invitation-link`;

export const issue = { url: (args: Args) => base(args) };

export const regenerate = { url: (args: Args) => `${base(args)}/regenerate` };

export const revoke = { url: (args: Args) => base(args) };

export const reveal = { url: (args: Args) => `${base(args)}/reveal` };
