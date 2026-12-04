import { describe, expect, it } from 'vite-plus/test';
import {
    deferAction,
    pickNextAction,
    readDeferred,
    resetDeferred,
} from './next-action';

type Key = App.Domains.Home.Public.Data.NextActionKey;

const all: Key[] = ['partnerNames', 'weddingDate', 'inviteCoOrganizer'];

class MemoryStorage {
    private data = new Map<string, string>();
    getItem(key: string) {
        return this.data.get(key) ?? null;
    }
    setItem(key: string, value: string) {
        this.data.set(key, value);
    }
    removeItem(key: string) {
        this.data.delete(key);
    }
}

const storage = () => new MemoryStorage() as unknown as Storage;
const monday = new Date(2026, 11, 7);
const tuesday = new Date(2026, 11, 8);

describe('pickNextAction', () => {
    it('shows the first action with its rank among all of them', () => {
        expect(pickNextAction(all, [])).toEqual({
            kind: 'action',
            key: 'partnerNames',
            rank: 1,
            total: 3,
        });
    });

    it('moves to the next one when the first is deferred, keeping the total', () => {
        expect(pickNextAction(all, ['partnerNames'])).toEqual({
            kind: 'action',
            key: 'weddingDate',
            rank: 2,
            total: 3,
        });
    });

    it('says everything is deferred when all remaining actions are', () => {
        expect(pickNextAction(all, all)).toEqual({
            kind: 'deferred',
            total: 3,
        });
    });

    it('is calm when there is nothing to do', () => {
        expect(pickNextAction([], [])).toEqual({ kind: 'calm' });
    });

    it('ignores deferred keys that are no longer proposed', () => {
        expect(pickNextAction(['weddingDate'], ['partnerNames'])).toEqual({
            kind: 'action',
            key: 'weddingDate',
            rank: 1,
            total: 1,
        });
    });
});

describe('deferred actions', () => {
    it('remembers an action for the rest of the day, per wedding', () => {
        const store = storage();

        deferAction(store, 'lea-marc', 'partnerNames', monday);
        deferAction(store, 'lea-marc', 'weddingDate', monday);

        expect(readDeferred(store, 'lea-marc', monday)).toEqual([
            'partnerNames',
            'weddingDate',
        ]);
        expect(readDeferred(store, 'sofia-nathan', monday)).toEqual([]);
    });

    it('does not repeat a key', () => {
        const store = storage();

        deferAction(store, 'lea-marc', 'partnerNames', monday);
        deferAction(store, 'lea-marc', 'partnerNames', monday);

        expect(readDeferred(store, 'lea-marc', monday)).toEqual([
            'partnerNames',
        ]);
    });

    it('forgets everything the next day', () => {
        const store = storage();

        deferAction(store, 'lea-marc', 'partnerNames', monday);

        expect(readDeferred(store, 'lea-marc', tuesday)).toEqual([]);
    });

    it('can be reset', () => {
        const store = storage();

        deferAction(store, 'lea-marc', 'partnerNames', monday);
        resetDeferred(store, 'lea-marc');

        expect(readDeferred(store, 'lea-marc', monday)).toEqual([]);
    });

    it('survives corrupt or unknown stored data, and a missing storage', () => {
        const store = storage();
        store.setItem('home.deferred.lea-marc', '{not json');
        expect(readDeferred(store, 'lea-marc', monday)).toEqual([]);

        store.setItem(
            'home.deferred.lea-marc',
            JSON.stringify({
                day: '2026-12-07',
                keys: ['partnerNames', 'nope', 3],
            }),
        );
        expect(readDeferred(store, 'lea-marc', monday)).toEqual([
            'partnerNames',
        ]);

        expect(readDeferred(null, 'lea-marc', monday)).toEqual([]);
        expect(() =>
            deferAction(null, 'lea-marc', 'partnerNames', monday),
        ).not.toThrow();
    });
});
