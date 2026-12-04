/** Remplaçants des routes Wayfinder pour Vitest (`@/routes`) : le CI de lint n'a pas de PHP, donc pas de fichiers générés. */
const route =
    (url: string, method: 'get' | 'post' = 'get') =>
    () => ({ url, method });

export const dashboard = route('/dashboard');
export const logout = route('/logout', 'post');
export const home = route('/');
