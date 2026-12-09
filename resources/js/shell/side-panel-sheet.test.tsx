// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { SidePanel } from './side-panel';
import { lea, mount, setPage, unmount } from './test-support';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);
vi.mock('@/shell/panels', () => ({ panels: {} }));

afterEach(unmount);

describe('SidePanel as a bottom sheet (mobile)', () => {
    it('puts a scrim behind the sheet that closes it like the close button, out of the keyboard and screen reader flow', () => {
        setPage('/w/lea-marc/guests?page=2&panel=foyer:rochat', [lea]);
        mount(<SidePanel />);

        const scrim = document.querySelector<HTMLAnchorElement>(
            '[data-test="side-panel-scrim"]',
        )!;

        expect(scrim.getAttribute('href')).toBe('/w/lea-marc/guests?page=2');
        expect(scrim.getAttribute('aria-hidden')).toBe('true');
        expect(scrim.tabIndex).toBe(-1);
        expect(scrim.className).toContain('md:hidden');
    });

    it('anchors the sheet to the bottom on a phone and returns to a column from md', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);

        const classes = document.querySelector('aside')!.className;

        expect(classes).toContain('bottom-0');
        expect(classes).toContain('max-h-[85svh]');
        expect(classes).toContain('md:static');
        expect(classes).toContain('md:w-[25rem]');
    });
});
