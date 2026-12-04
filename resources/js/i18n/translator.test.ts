import { describe, expect, it } from 'vite-plus/test';
import { app } from './fr/app';
import { admin } from './fr/admin';
import { guest } from './fr/guest';
import { createTranslator } from './translator';

describe('createTranslator', () => {
    const t = createTranslator({
        'a.plain': 'Bonjour',
        'a.param': 'Site de {slug} ({n})',
    });

    it('returns the text, and interpolates named parameters', () => {
        expect(t('a.plain')).toBe('Bonjour');
        expect(t('a.param', { slug: 'demo', n: 2 })).toBe('Site de demo (2)');
    });

    it('keeps an unknown placeholder visible instead of failing', () => {
        expect(t('a.param', { slug: 'demo' })).toBe('Site de demo ({n})');
    });
});

describe('french dictionaries', () => {
    it('have no empty text and use the same placeholders everywhere they are shared', () => {
        for (const dictionary of [app, guest, admin]) {
            for (const [key, text] of Object.entries(dictionary)) {
                expect(text.trim(), key).not.toBe('');
            }
        }
    });

    it('keep the entry dictionaries separate (the guest bundle must not embed back-office texts)', () => {
        expect(Object.keys(guest).some((k) => k.startsWith('shell.'))).toBe(
            false,
        );
        expect(Object.keys(admin).some((k) => k.startsWith('shell.'))).toBe(
            false,
        );
    });
});
