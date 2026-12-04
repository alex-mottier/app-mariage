import { describe, expect, it } from 'vite-plus/test';
import { wrapGeneratedUrls } from '@/build/wayfinder-current-port';
import { withCurrentPort } from '@/lib/host-port';

describe('withCurrentPort', () => {
    it('adds the current port to a protocol-relative URL', () => {
        expect(
            withCurrentPort('//app.mariage.localhost/dashboard', '8443'),
        ).toBe('//app.mariage.localhost:8443/dashboard');
    });

    it('keeps the port for another stack host and for query and fragment', () => {
        expect(withCurrentPort('//admin.mariage.localhost?a=1', '8443')).toBe(
            '//admin.mariage.localhost:8443?a=1',
        );
        expect(withCurrentPort('//x.invites.localhost/#top', '8443')).toBe(
            '//x.invites.localhost:8443/#top',
        );
    });

    it('leaves the URL untouched without a port (production)', () => {
        expect(withCurrentPort('//app.exemple.ch/dashboard', '')).toBe(
            '//app.exemple.ch/dashboard',
        );
        expect(withCurrentPort('//app.exemple.ch/dashboard', null)).toBe(
            '//app.exemple.ch/dashboard',
        );
    });

    it('never touches an explicit port, a relative path or an absolute URL', () => {
        expect(withCurrentPort('//h:9000/x', '8443')).toBe('//h:9000/x');
        expect(withCurrentPort('/dashboard', '8443')).toBe('/dashboard');
        expect(withCurrentPort('https://autre.test/x', '8443')).toBe(
            'https://autre.test/x',
        );
    });
});

describe('wrapGeneratedUrls', () => {
    const code = "x.definition = {\n    url: '//localhost/w/{wedding}',\n}";

    it('wraps the generated definition URLs', () => {
        const out = wrapGeneratedUrls(
            code,
            '/repo/resources/js/routes/index.ts',
        );

        expect(out).toContain(
            "url: withCurrentPort('//localhost/w/{wedding}')",
        );
        expect(out).toContain(
            "import { withCurrentPort } from '@/lib/host-port';",
        );
    });

    it('ignores other files', () => {
        expect(
            wrapGeneratedUrls(code, '/repo/resources/js/pages/a.tsx'),
        ).toBeNull();
    });
});
