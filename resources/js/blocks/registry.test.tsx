import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { z } from 'zod';
import { blockDefinitions } from './registry.ts';
import {
    LOCALES,
    generateSiteDocumentJsonSchema,
    siteDocumentSchema,
} from './site-document.ts';
import { fieldFromSchema, labelFor, puckFieldsFor } from './editor/fields.ts';
import { BlocksRenderer } from './views/index.tsx';
import type { FieldMeta } from './define-block.ts';
import { richText } from './define-block.ts';

const TYPES = [
    'accueil',
    'programme',
    'infos',
    'histoire',
    'texte-image',
    'repondre',
];

describe('block registry (task 36)', () => {
    it('registers the six blocks of the site, in order', () => {
        expect(blockDefinitions.map((block) => block.type)).toEqual(TYPES);
    });

    it.each(TYPES)('%s: defaults are valid, with the common fields', (type) => {
        const definition = blockDefinitions.find(
            (block) => block.type === type,
        )!;
        const props = { ...definition.defaultProps, id: `${type}-1` };

        expect(definition.props.safeParse(props).success).toBe(true);
        expect(Object.keys(definition.props.shape).slice(0, 3)).toEqual([
            'id',
            'enabled',
            'audience',
        ]);
    });

    it.each(TYPES)('%s: every Puck field has a French label', (type) => {
        const definition = blockDefinitions.find(
            (block) => block.type === type,
        )!;
        const labels: string[] = [];
        const walk = (
            fields: Record<
                string,
                { label?: string; objectFields?: never; arrayFields?: never }
            >,
        ) => {
            for (const field of Object.values(fields)) {
                labels.push(String(field.label));
                const nested = field as {
                    objectFields?: never;
                    arrayFields?: never;
                };
                const inner = (nested.objectFields ?? nested.arrayFields) as
                    | typeof fields
                    | undefined;
                if (inner !== undefined) walk(inner);
            }
        };
        walk(puckFieldsFor(definition.props) as never);

        expect(labels.length).toBeGreaterThan(2);
        expect(labels.filter((label) => label.startsWith('blocks.'))).toEqual(
            [],
        );
        expect(labelFor(definition.labelKey)).not.toBe(definition.labelKey);
    });

    it('renders every default block on the guest side without markup injection', () => {
        const blocks = blockDefinitions.map((definition) => {
            const {
                enabled: _e,
                audience: _a,
                ...props
            } = { ...definition.defaultProps, id: definition.type };

            return {
                id: definition.type,
                type: definition.type,
                props: props as Record<string, unknown>,
                data:
                    definition.type === 'programme'
                        ? { timezone: 'Europe/Zurich', events: [] }
                        : null,
            };
        });
        const html = renderToStaticMarkup(<BlocksRenderer blocks={blocks} />);

        for (const type of TYPES) {
            expect(html, type).toContain(`id="${type}-title"`);
        }
    });

    it('escapes rich text paragraphs instead of injecting them (S4)', () => {
        const html = renderToStaticMarkup(
            <BlocksRenderer
                blocks={[
                    {
                        id: 'histoire',
                        type: 'histoire',
                        props: {
                            title: 'T',
                            body: '<img src=x onerror=alert(1)>\n\nDeux',
                        },
                        data: null,
                    },
                ]}
            />,
        );

        expect(html).not.toContain('<img');
        expect(html).toContain('&lt;img');
        expect(html.match(/<p/g)).toHaveLength(2);
    });
});

describe('closed list of locales (task 17 review)', () => {
    const base = { root: { props: {} }, content: [], zones: {} };

    it('accepts the listed locales and requires fr', () => {
        expect(LOCALES).toEqual(['fr', 'en', 'de', 'it']);
        expect(
            siteDocumentSchema().safeParse({ fr: base, en: base }).success,
        ).toBe(true);
        expect(siteDocumentSchema().safeParse({ en: base }).success).toBe(
            false,
        );
    });

    it('rejects an unknown locale and a __proto__ key', () => {
        expect(
            siteDocumentSchema().safeParse({ fr: base, zz: base }).success,
        ).toBe(false);
        expect(
            siteDocumentSchema().safeParse(
                JSON.parse(
                    `{"fr":${JSON.stringify(base)},"__proto__":${JSON.stringify(base)}}`,
                ),
            ).success,
        ).toBe(false);
    });

    it('states the closed list in the JSON Schema as well (propertyNames)', () => {
        const schema = generateSiteDocumentJsonSchema() as {
            propertyNames?: { enum?: string[] };
            required?: string[];
        };

        expect(schema.propertyNames?.enum).toEqual([...LOCALES]);
        expect(schema.required).toEqual(['fr']);
    });
});

describe('Puck fields: optional, number, rich text', () => {
    it('unwraps an optional field and keeps the label of the wrapper', () => {
        const field = fieldFromSchema(
            'x',
            z
                .uuid()
                .optional()
                .meta({ 'x-label': 'blocks.common.title' } satisfies FieldMeta),
        );

        expect(field).toMatchObject({ type: 'text', label: 'Titre' });
    });

    it('maps an integer to a number field with its bounds', () => {
        expect(
            fieldFromSchema('n', z.number().int().min(1).max(5)),
        ).toMatchObject({ type: 'number', min: 1, max: 5 });
    });

    it('maps rich text to a text area for now (HTML is task 37)', () => {
        expect(
            fieldFromSchema('r', richText(100, 'blocks.programme.intro')),
        ).toMatchObject({ type: 'textarea' });
    });
});
