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

    it('omits an upcoming last month that does not fit, keeps it as a dot once past', () => {
        const near = render('2026-12-04', '2027-06-13', new Date(2027, 4, 10));
        expect(
            near.milestones.find((m) => m.key === 'lastMonth')?.showLabel,
        ).toBe(false);
        expect(document.body.textContent).not.toContain('Dernier mois');
        unmountNow();

        render('2026-12-04', '2027-06-13', new Date(2027, 4, 25));
        expect(document.body.textContent).toContain(
            'Dernier mois, 14 mai (passé)',
        );
    });
});
