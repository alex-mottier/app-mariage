// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { mount, unmountNow } from '@/shell/test-support';
import { HomeSections } from './home-sections';

afterEach(unmountNow);

const text = () => document.body.textContent ?? '';

describe('HomeSections', () => {
    it('keeps the four places of the mockup, each with a true empty state and no figure', () => {
        mount(<HomeSections upcoming={[]} />);

        expect(
            [...document.querySelectorAll('h2')].map((h) => h.textContent),
        ).toEqual([
            'Réponses',
            'À venir',
            'Reste à payer',
            'Depuis votre dernière visite',
        ]);
        expect(text()).toContain('Aucun invité pour l’instant.');
        expect(text()).toContain('Rien de prévu pour l’instant.');
        expect(text()).toContain('Aucun montant saisi pour l’instant.');
        expect(text()).not.toMatch(/\d/);
        expect(
            document.querySelectorAll('section[aria-labelledby]'),
        ).toHaveLength(4);
    });

    it('lists only the real upcoming milestones with their dates', () => {
        mount(
            <HomeSections
                upcoming={[
                    {
                        key: 'lastMonth',
                        date: '2027-05-14',
                        position: 84,
                        state: 'upcoming',
                        showLabel: false,
                    },
                    {
                        key: 'wedding',
                        date: '2027-06-13',
                        position: 100,
                        state: 'upcoming',
                        showLabel: true,
                    },
                ]}
            />,
        );

        const rows = [...document.querySelectorAll('li')].map(
            (li) => li.textContent,
        );

        expect(rows).toEqual([
            '14 maiLe dernier mois commence',
            '13 juinLe jour J',
        ]);
        expect(text()).not.toContain('Rien de prévu');
    });
});
