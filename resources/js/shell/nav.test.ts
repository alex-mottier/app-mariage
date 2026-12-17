import { Check, UsersRound } from 'lucide-react';
import { describe, expect, it } from 'vite-plus/test';
import { pagesFor, shellNavFor } from './nav';

const everything = () => true;
const nothing = () => false;
const only =
    (...allowed: string[]) =>
    (permission: string) =>
        allowed.includes(permission);

describe('shellNavFor', () => {
    it('lists only the entries whose page exists (hidden, not greyed out)', () => {
        const keys = shellNavFor('lea-marc', everything).map(
            (item) => item.key,
        );

        expect(keys).toEqual(['home', 'guests', 'events', 'team']);
    });

    it('gives the team entry a distinct group-of-people icon', () => {
        const items = shellNavFor('lea-marc', everything);
        const icon = items.find((item) => item.key === 'team')?.icon;

        expect(icon).toBe(UsersRound);
        expect(icon).not.toBe(Check);
        expect(icon).not.toBe(
            items.find((item) => item.key === 'guests')?.icon,
        );
    });

    it('points home at the wedding when one is open, at the dashboard otherwise', () => {
        expect(
            new URL(
                shellNavFor('lea-marc', everything)[0].href,
                'https://x.invalid',
            ).pathname,
        ).toBe('/w/lea-marc');
        expect(
            new URL(shellNavFor(null, everything)[0].href, 'https://x.invalid')
                .pathname,
        ).toBe('/dashboard');
    });

    it('gives each entry its own go-to letter', () => {
        const letters = shellNavFor('x', everything).map(
            (item) => item.shortcut,
        );

        expect(new Set(letters).size).toBe(letters.length);
    });

    it('shows the wedding pages when a wedding is open, the account home for an account without wedding, nothing otherwise', () => {
        expect(
            pagesFor('lea-marc', 2, everything).map((item) => item.key),
        ).toEqual(['home', 'guests', 'events', 'team']);
        expect(pagesFor(null, 0, everything).map((item) => item.key)).toEqual([
            'home',
        ]);
        expect(pagesFor(null, 2, everything)).toEqual([]);
    });
});

describe('menu permissions (m36)', () => {
    it('hides the guests entry without guests.view, and shows it with it', () => {
        expect(
            shellNavFor('lea-marc', nothing).map((item) => item.key),
        ).toEqual(['home']);
        expect(
            shellNavFor('lea-marc', only('budget.view')).map(
                (item) => item.key,
            ),
        ).toEqual(['home']);
        expect(
            shellNavFor('lea-marc', only('guests.view')).map(
                (item) => item.key,
            ),
        ).toEqual(['home', 'guests']);
    });

    it('hides the events entry without events.manage, and shows it with it', () => {
        expect(
            shellNavFor('lea-marc', only('guests.view')).map(
                (item) => item.key,
            ),
        ).not.toContain('events');
        expect(
            shellNavFor('lea-marc', only('events.manage')).map(
                (item) => item.key,
            ),
        ).toEqual(['home', 'events']);
    });

    it('hides the team entry without team.manage, and shows it with it (m36)', () => {
        expect(
            shellNavFor('lea-marc', only('guests.view', 'events.manage')).map(
                (item) => item.key,
            ),
        ).not.toContain('team');

        const team = shellNavFor('lea-marc', only('team.manage')).find(
            (item) => item.key === 'team',
        );

        expect(team?.permission).toBe('team.manage');
        expect(team?.href).toBe('/w/lea-marc/team');
    });

    it('never shows a guests entry outside a wedding, whatever the permissions', () => {
        expect(shellNavFor(null, everything).map((item) => item.key)).toEqual([
            'home',
        ]);
    });

    it('makes every entry that has a page declare its permission, except the wedding home', () => {
        // Une tâche qui donne un `href` à une entrée doit choisir sa permission (la route porte `can:<permission>`) :
        // ce test échoue tant qu'elle ne l'a pas fait (S9, m36).
        const withoutPermission = shellNavFor('lea-marc', everything)
            .filter((item) => item.permission === null)
            .map((item) => item.key);

        expect(withoutPermission).toEqual(['home']);
    });

    it('declares guests.view on the guests entry', () => {
        const guests = shellNavFor('lea-marc', everything).find(
            (item) => item.key === 'guests',
        );

        expect(guests?.permission).toBe('guests.view');
        expect(guests?.href).toBe('/w/lea-marc/guests');
    });
});
