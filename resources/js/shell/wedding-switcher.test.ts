import { describe, expect, it } from 'vite-plus/test';
import {
    currentWeddingSlug,
    shouldShowWeddingSwitcher,
} from './wedding-switcher';

describe('shouldShowWeddingSwitcher', () => {
    it('hides the switcher with zero or one wedding', () => {
        expect(shouldShowWeddingSwitcher([])).toBe(false);
        expect(shouldShowWeddingSwitcher([{ slug: 'alpha' }])).toBe(false);
    });

    it('shows it from two weddings', () => {
        expect(
            shouldShowWeddingSwitcher([{ slug: 'alpha' }, { slug: 'bravo' }]),
        ).toBe(true);
    });
});

describe('currentWeddingSlug', () => {
    it('reads the slug of the wedding in the URL', () => {
        expect(currentWeddingSlug('/w/alpha')).toBe('alpha');
        expect(currentWeddingSlug('/w/alpha/guests?panel=x')).toBe('alpha');
        expect(currentWeddingSlug('/w/alpha#top')).toBe('alpha');
    });

    it('is null outside a wedding', () => {
        expect(currentWeddingSlug('/dashboard')).toBeNull();
        expect(currentWeddingSlug('/w/')).toBeNull();
        expect(currentWeddingSlug('/x/w/alpha')).toBeNull();
    });
});
