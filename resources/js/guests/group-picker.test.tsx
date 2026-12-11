// @vitest-environment happy-dom
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import GroupPicker, { type GroupSelection } from './group-picker';
import { click, lea, mount, setPage, unmount } from '@/shell/test-support';

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return support.inertiaMock;
});

afterEach(async () => {
    changes.length = 0;
    await unmount();
});

const changes: GroupSelection[] = [];

function Harness({ initial }: { initial: GroupSelection }) {
    const [value, setValue] = useState(initial);

    return (
        <GroupPicker
            idPrefix="p"
            value={value}
            onChange={(next) => {
                changes.push(next);
                setValue(next);
            }}
        />
    );
}

const labelled = (label: string) =>
    document.querySelector<HTMLElement>(`[aria-label="${label}"]`);

function show(initial: GroupSelection) {
    setPage('/w/lea-marc/guests?panel=person', [lea], {
        guests: {
            groupOptions: [
                { id: 'g1', name: 'Amis Tom' },
                { id: 'g2', name: 'Famille' },
            ],
        },
    });
    mount(<Harness initial={initial} />);
}

describe('GroupPicker (new person, task 24f)', () => {
    it('shows the same control as the sheet: choose list, add button, chosen groups with a remove button', () => {
        show({ group_ids: [], new_groups: [] });

        expect(document.querySelector('#p-groups-choice')).not.toBeNull();
        expect(document.body.textContent).toContain('Choisir un groupe');
        expect(document.body.textContent).toContain('Ajouter');
        expect(document.body.textContent).toContain('Aucun groupe');
        expect(document.body.textContent).toContain(
            'Appliqués avec la personne',
        );
    });

    it('lists the chosen existing groups and the new group names, and removes each', () => {
        show({ group_ids: ['g1', 'g2'], new_groups: ['Cousins'] });

        expect(document.body.textContent).toContain('Amis Tom');
        expect(document.body.textContent).toContain('Cousins');

        click(labelled('Retirer le groupe Cousins')!);
        expect(changes.at(-1)?.new_groups).toEqual([]);

        click(labelled('Retirer le groupe Amis Tom')!);
        expect(changes.at(-1)?.group_ids).toEqual(['g2']);
    });

    it('only uses non-submit buttons, so the form is never sent from the control', () => {
        show({ group_ids: ['g1'], new_groups: ['Cousins'] });

        for (const button of document.querySelectorAll('button')) {
            expect(button.getAttribute('type')).toBe('button');
        }
    });
});
