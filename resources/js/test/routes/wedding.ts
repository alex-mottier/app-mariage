export const home = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}`,
    method: 'get' as const,
});

export const guests = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/guests`,
    method: 'get' as const,
});

export const events = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/events`,
    method: 'get' as const,
});

export const pin = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/pin`,
    method: 'post' as const,
});

export const unpin = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/unpin`,
    method: 'post' as const,
});

export const team = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/team`,
    method: 'get' as const,
});
