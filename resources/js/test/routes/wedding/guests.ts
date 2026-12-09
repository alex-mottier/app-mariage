export const importMethod = (wedding: string | { wedding: string }) => ({
    url: `/w/${typeof wedding === 'string' ? wedding : wedding.wedding}/guests/import`,
    method: 'get' as const,
});
