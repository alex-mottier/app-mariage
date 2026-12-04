export const home = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}`,
    method: 'get' as const,
});
