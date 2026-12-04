import { describe, expect, it } from 'vite-plus/test';
import { alertVariants } from './alert';

/**
 * Pas de mise en page dans un test JS (aucun navigateur) : on fige les classes qui la décident. Alex valide le rendu
 * sur /design. Règles : le contenu reste groupé et centré même si un parent étire l'Alert (`content-center`), l'icône
 * se centre sur sa ou ses lignes (`self-center`), et la 2e ligne et l'espacement n'existent que avec titre ET description.
 */
describe('alertVariants', () => {
    const classes = alertVariants().split(' ');

    it('centers its content when the box is taller than the content', () => {
        expect(classes).toContain('content-center');
        expect(classes).toContain('items-start');
    });

    it('centers the icon on its own line or lines', () => {
        expect(classes).toContain('[&>svg]:self-center');
    });

    it('spans two rows and adds a row gap only with a title and a description', () => {
        const both = 'has-[>[data-slot=alert-title]]:has-[>[data-slot=alert-description]]:';

        expect(classes).toContain(`${both}[&>svg]:row-span-2`);
        expect(classes).toContain(`${both}gap-y-0.5`);
        expect(classes).not.toContain('[&>svg]:row-span-2');
        expect(classes).not.toContain('gap-y-0.5');
    });
});
