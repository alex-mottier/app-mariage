import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';
import { z } from 'zod';
import {
    PUBLIC_AUDIENCE,
    SCHEMA_VERSION,
    defineBlock,
    safeUrl,
} from './define-block.ts';
import { programme } from './definitions/programme.ts';
import { puckFieldsFor } from './editor/fields.ts';
import { loadLocale, parseDocument, saveLocale } from './editor/locale.ts';
import { renderSiteDocumentSchema } from './schema-file.ts';
import {
    generateSiteDocumentJsonSchema,
    siteDocumentSchema,
} from './site-document.ts';

const fixture = () =>
    readFileSync('resources/blocks/fixtures/demo-site.json', 'utf8');

describe('generated JSON Schema', () => {
    it('is exactly the committed file (CI: run "pnpm blocks:schemas" when this fails)', () => {
        expect(
            readFileSync('resources/blocks/site-document.schema.json', 'utf8'),
        ).toBe(renderSiteDocumentSchema());
    });

    it('is deterministic and carries the schema version and the block metadata PHP reads', () => {
        const schema = generateSiteDocumentJsonSchema();

        expect(JSON.stringify(generateSiteDocumentJsonSchema())).toBe(
            JSON.stringify(schema),
        );
        expect(schema['x-schemaVersion']).toBe(SCHEMA_VERSION);
        expect(JSON.stringify(schema)).toContain(
            '"x-block":{"type":"programme","version":1,"dataProvider":"household_events"}',
        );
    });

    it('turns the safe URL rule into a pattern, so PHP replays the same rule', () => {
        expect(JSON.stringify(generateSiteDocumentJsonSchema())).toContain(
            String.raw`"pattern":"^(https:\\/\\/\\S+|mailto:\\S+)?$"`,
        );
    });
});

describe('defineBlock', () => {
    it('adds the common fields (id, enabled, audience) to every block', () => {
        expect(Object.keys(programme.props.shape).slice(0, 3)).toEqual([
            'id',
            'enabled',
            'audience',
        ]);
        expect(programme.defaultProps).toMatchObject({
            enabled: true,
            audience: PUBLIC_AUDIENCE,
        });
    });

    it('refuses a block that redeclares a common field, or a provider without data shape', () => {
        expect(() =>
            defineBlock({
                type: 'x',
                version: 1,
                labelKey: 'x',
                shape: { audience: z.string() },
                defaults: { audience: '' },
            }),
        ).toThrow(/common field/);
        expect(() =>
            defineBlock({
                type: 'x',
                version: 1,
                labelKey: 'x',
                shape: {},
                defaults: {},
                dataProvider: 'p',
            }),
        ).toThrow(/go together/);
    });

    it('rejects extra fields, unknown audience kinds and unsafe URLs', () => {
        const valid = { ...programme.defaultProps, id: 'a' };

        expect(programme.props.safeParse(valid).success).toBe(true);
        expect(
            programme.props.safeParse({ ...valid, onclick: 'x' }).success,
        ).toBe(false);
        expect(
            programme.props.safeParse({
                ...valid,
                audience: { kind: 'all', groups: [] },
            }).success,
        ).toBe(false);
        expect(
            programme.props.safeParse({
                ...valid,
                mapUrl: 'javascript:alert(1)',
            }).success,
        ).toBe(false);
        expect(
            programme.props.safeParse({
                ...valid,
                mapUrl: 'https://example.org',
            }).success,
        ).toBe(true);
    });

    it('safeUrl accepts https, mailto and empty only', () => {
        const url = safeUrl();

        for (const ok of ['', 'https://a.b/c', 'mailto:a@b.c']) {
            expect(url.safeParse(ok).success, ok).toBe(true);
        }

        for (const bad of [
            'http://a.b',
            'javascript:1',
            'data:text/html,x',
            '//a.b',
            'https://a b',
            'https://a.b\n',
        ]) {
            expect(url.safeParse(bad).success, bad).toBe(false);
        }
    });
});

describe('Puck fields derived from the Zod schema', () => {
    const fields = puckFieldsFor(programme.props);

    it('exposes every stored field except id and enabled, with French labels', () => {
        expect(Object.keys(fields)).toEqual([
            'audience',
            'title',
            'intro',
            'showVenues',
            'mapUrl',
        ]);
        expect(fields.title).toMatchObject({ type: 'text', label: 'Titre' });
        expect(fields.intro).toMatchObject({
            type: 'textarea',
            label: 'Introduction',
        });
        expect(fields.showVenues).toMatchObject({ type: 'radio' });
    });

    it('maps the audience to an object with a select and an array of objects', () => {
        expect(fields.audience).toMatchObject({
            type: 'object',
            objectFields: {
                kind: {
                    type: 'select',
                    options: [
                        { label: 'Tout le monde', value: 'public' },
                        { value: 'guests' },
                        { value: 'groups' },
                    ],
                },
                groups: {
                    type: 'array',
                    arrayFields: { groupId: { type: 'text' } },
                },
            },
        });
    });

    it('refuses what it cannot derive instead of producing a wrong field', () => {
        expect(() => puckFieldsFor(z.strictObject({ n: z.number() }))).toThrow(
            /unsupported/,
        );
        expect(() =>
            puckFieldsFor(z.strictObject({ ids: z.array(z.string()) })),
        ).toThrow(/arrays hold objects/);
    });
});

describe('one locale at a time', () => {
    it('parses the demo document and hands Puck the fr locale', () => {
        const document = parseDocument(fixture());

        expect(
            loadLocale(document, 'fr').content.map((block) => block.props.id),
        ).toEqual([
            'programme-public',
            'programme-famille',
            'programme-brouillon',
        ]);
    });

    it('saves fr back without touching another locale', () => {
        const document = parseDocument(fixture());
        const withEnglish = siteDocumentSchema().parse({
            ...document,
            en: { ...document.fr, content: [] },
        });
        const edited = {
            ...loadLocale(withEnglish, 'fr'),
            content: loadLocale(withEnglish, 'fr').content.slice(0, 1),
        };
        const saved = saveLocale(withEnglish, 'fr', edited);

        expect(saved.fr?.content).toHaveLength(1);
        expect(saved.en).toEqual(withEnglish.en);
    });

    it('refuses to save invalid data and requires fr in the document', () => {
        const document = parseDocument(fixture());
        const broken = {
            ...loadLocale(document, 'fr'),
            content: [{ type: 'programme', props: { id: 'x' } }],
        };

        expect(() => saveLocale(document, 'fr', broken as never)).toThrow();
        expect(() => siteDocumentSchema().parse({ en: document.fr })).toThrow();
    });

    it('starts an unknown non-default locale empty', () => {
        expect(loadLocale(parseDocument(fixture()), 'en').content).toEqual([]);
    });
});
