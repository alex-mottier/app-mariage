import { describe, expect, it, vi } from 'vite-plus/test';
import { groupRefusal, onGone } from './group-refusal';

describe('groupRefusal', () => {
    it('shows the group refusal, then the people refusal', () => {
        expect(groupRefusal({ group: 'Groupe refusé' })).toBe('Groupe refusé');
        expect(groupRefusal({ person_ids: 'Personne refusée' })).toBe(
            'Personne refusée',
        );
    });

    it('shows the refusal of one person (person_ids.0), which used to stay silent', () => {
        expect(groupRefusal({ 'person_ids.0': 'Personne introuvable' })).toBe(
            'Personne introuvable',
        );
    });

    it('shows nothing without a refusal, and leaves the name to its own field', () => {
        expect(groupRefusal({})).toBeUndefined();
        expect(groupRefusal({ name: 'Nom invalide' })).toBeUndefined();
    });
});

describe('onGone', () => {
    it('says the group or the person is gone on a 404 and keeps the page', () => {
        const show = vi.fn();

        expect(onGone(show)({ status: 404 })).toBe(false);
        expect(show).toHaveBeenCalledWith({
            person_ids: 'Ce groupe ou cette personne n’existe plus.',
        });
    });

    it('leaves any other status to the default handling', () => {
        const show = vi.fn();

        expect(onGone(show)({ status: 500 })).toBeUndefined();
        expect(show).not.toHaveBeenCalled();
    });
});
