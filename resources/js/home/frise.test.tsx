// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { mount, unmountNow } from '@/shell/test-support';
import { Frise } from './frise';
import { buildTimeline } from './timeline';

afterEach(unmountNow);

function render(created: string, date: string, today: Date) {
    const timeline = buildTimeline(created, date, today)!;
    mount(<Frise timeline={timeline} />);

    return timeline;
}

describe('Frise', () => {
    it('is a named group whose label gives the progress', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 2, 10));

        const group = document.querySelector('[role="group"]')!;

        expect(group.getAttribute('aria-label')).toBe(
            'Frise de la préparation, 50 % du chemin parcouru',
        );
    });

    it('reads as an ordered list of dated milestones with their state', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 2, 10));

        const items = [...document.querySelectorAll('ol > li')].map(
            (li) => li.querySelector('.sr-only')?.textContent,
        );

        expect(items[0]).toBe(
            'Début de la préparation, 4 décembre 2026 (passé)',
        );
        expect(items.at(-1)).toBe('Le jour J, 13 juin 2027 (à venir)');
        expect(items).toContain('Aujourd’hui, 10 mars (aujourd’hui)');
        expect(document.querySelector('[aria-current="date"]')).not.toBeNull();
    });

    it('hides the decorative parts from assistive technology', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 2, 10));

        expect(
            [...document.querySelectorAll('ol > li')].every((li) =>
                [...li.children].every(
                    (child) =>
                        child.classList.contains('sr-only') ||
                        child.getAttribute('aria-hidden') === 'true' ||
                        child.querySelector('[aria-hidden="true"]') !== null,
                ),
            ),
        ).toBe(true);
    });

    it('always lists the last month, with or without room for its label', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 4, 10));
        expect(document.body.textContent).toContain(
            'Dernier mois, 14 mai (à venir)',
        );
        expect(
            document.querySelectorAll('ol > li.max-sm\\:hidden'),
        ).toHaveLength(0);
        unmountNow();

        render('2026-01-01', '2027-06-13', new Date(2026, 11, 4));
        expect(document.body.textContent).toContain(
            'Dernier mois, 14 mai (à venir)',
        );
        unmountNow();

        render('2026-12-04', '2027-06-13', new Date(2027, 4, 25));
        expect(document.body.textContent).toContain(
            'Dernier mois, 14 mai (passé)',
        );
    });

    it('reads the same list at every width: nothing hides a list item', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 2, 10));

        for (const li of document.querySelectorAll('ol > li')) {
            expect(li.className).not.toMatch(/\bhidden\b|max-sm:hidden/);
        }
    });

    it('merges today into the wedding day the day before: one dot, a filled one, both still read', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 5, 12));

        const texts = [...document.querySelectorAll('ol > li .sr-only')].map(
            (n) => n.textContent,
        );

        expect(texts).toContain('Aujourd’hui, 12 juin (aujourd’hui)');
        expect(texts).toContain('Le jour J, 13 juin 2027 (à venir)');
        expect(
            document.querySelectorAll('ol > li span.size-\\[1\\.375rem\\]'),
        ).toHaveLength(0);
        expect(
            document.querySelectorAll('ol > li span.size-4.bg-primary'),
        ).toHaveLength(1);
    });

    it('marks the wedding day itself as the current date', () => {
        render('2026-12-04', '2027-06-13', new Date(2027, 5, 13));

        const current = document.querySelector('[aria-current="date"]');

        expect(current?.textContent).toContain('Le jour J');
    });
});
