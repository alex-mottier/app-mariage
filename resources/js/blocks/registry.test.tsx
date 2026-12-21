import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { z } from 'zod';
import {
    blockDefinitions,
    dataBlocks,
    freeBlocks,
    leafDefinitions,
    section,
    sousSection,
} from './registry.ts';
import { blockInstanceSchema } from './define-block.ts';
import { foldColumns } from './layout-tokens.ts';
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
    'titre',
    'texte',
    'image',
    'bouton',
    'espace',
    'sous-section',
    'section',
];
const LEAVES = TYPES.slice(0, 11);

describe('block registry (task 36)', () => {
    it('registers the six blocks of the site, the free blocks and the two containers', () => {
        expect(
            [...dataBlocks, ...freeBlocks].map((block) => block.type).sort(),
        ).toEqual([...LEAVES].sort());
        expect(leafDefinitions).toHaveLength(11);
        expect(blockDefinitions.map((block) => block.type).sort()).toEqual(
            [...TYPES].sort(),
        );
    });

    it('gives every block a reveal effect, none by default', () => {
        for (const definition of blockDefinitions) {
            expect(definition.defaultProps.reveal).toBe('none');
            expect(
                definition.props.safeParse({
                    ...definition.defaultProps,
                    id: 'a',
                    reveal: 'spin',
                }).success,
            ).toBe(false);
        }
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
        const blocks = leafDefinitions.map((definition) => {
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
                        : definition.type === 'repondre'
                          ? { deadline: null, open: true }
                          : null,
            };
        });
        const html = renderToStaticMarkup(<BlocksRenderer blocks={blocks} />);

        for (const type of TYPES.slice(0, 6)) {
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

    it('maps rich text to a text area with a visible-length counter (m398)', () => {
        expect(
            fieldFromSchema('r', richText(100, 'blocks.programme.intro')),
        ).toMatchObject({ type: 'custom' });
    });

    it('shows the visible length against the ceiling, escaped characters counting once (m398)', () => {
        const field = fieldFromSchema(
            'r',
            richText(100, 'blocks.programme.intro'),
        );
        const html = renderToStaticMarkup(
            (
                field as unknown as {
                    render: (props: Record<string, unknown>) => never;
                }
            ).render({ value: 'A &amp; B', onChange: () => {}, name: 'r' }),
        );

        expect(html).toContain('5 / 100 caractères');
    });

    it('flags an overflow in words, with aria-invalid, and keeps the live region from the first render (m398)', () => {
        const field = fieldFromSchema(
            'r',
            richText(100, 'blocks.programme.intro'),
        ) as unknown as {
            render: (props: Record<string, unknown>) => never;
        };
        const render = (value: string) =>
            renderToStaticMarkup(
                field.render({ value, onChange: () => {}, name: 'r' }),
            );
        const normal = render('abc');
        const over = render('a'.repeat(104));

        expect(normal).toContain('aria-live="polite"');
        expect(normal).toContain('aria-invalid="false"');
        expect(over).toContain('aria-live="polite"');
        expect(over).toContain('aria-invalid="true"');
        expect(over).toContain('104 / 100 caractères (4 en trop)');
        expect(over).not.toContain('role="alert"');

        for (const html of [normal, over]) {
            expect(html).not.toContain('style=');
            expect(html).not.toMatch(/#[0-9a-f]{3,6}/i);
        }
    });
});

describe('layout: sections, columns, sub-sections (task 36)', () => {
    const block = (
        type: string,
        id: string,
    ): { type: string; props: Record<string, unknown> } => ({
        type,
        props: {
            ...(leafDefinitions.find((d) => d.type === type)!
                .defaultProps as Record<string, unknown>),
            id,
        },
    });
    const container = (
        definition: typeof section | typeof sousSection,
        id: string,
        columns: Record<string, unknown[]> = {},
        extra: Record<string, unknown> = {},
    ) => ({
        type: definition.type,
        props: { ...definition.defaultProps, id, ...columns, ...extra },
    });
    const page = (...content: unknown[]) => ({
        root: { props: {} },
        content,
        zones: {},
    });
    const ok = (data: unknown) =>
        siteDocumentSchema().safeParse({ fr: data }).success;

    it('accepts section > column > sub-section > column > blocks', () => {
        const sub = container(sousSection, 'sub', {
            column1: [block('titre', 't1')],
        });

        expect(ok(page(container(section, 's', { column1: [sub] })))).toBe(
            true,
        );
    });

    it('refuses a fourth level, a leaf at the root and a section in a column', () => {
        const inner = container(sousSection, 'inner', {
            column1: [block('titre', 't1')],
        });
        const outer = container(sousSection, 'outer', { column1: [inner] });

        expect(ok(page(container(section, 's', { column1: [outer] })))).toBe(
            false,
        );
        expect(ok(page(block('titre', 't')))).toBe(false);
        expect(
            ok(
                page(
                    container(section, 's', {
                        column1: [container(section, 'x')],
                    }),
                ),
            ),
        ).toBe(false);
        // Une sous-section ne se pose pas à la racine non plus.
        expect(ok(page(container(sousSection, 'sub')))).toBe(false);
    });

    it('takes every setting from a closed list of tokens (no free pixels)', () => {
        for (const [key, value] of [
            ['layout', '1-3'],
            ['gap', '13px'],
            ['spaceBefore', '40px'],
            ['spaceAfter', '2rem'],
            ['background', '#ff0000'],
            ['width', '1200px'],
            ['mobileOrder', 'random'],
        ] as const) {
            expect(
                ok(page(container(section, 's', {}, { [key]: value }))),
                key,
            ).toBe(false);
        }
    });

    it('refuses an unsafe URL in a free button, inside a column', () => {
        const button = (url: string) =>
            container(section, 's', {
                column1: [
                    {
                        ...block('bouton', 'b'),
                        props: {
                            ...block('bouton', 'b').props,
                            url,
                        },
                    },
                ],
            });

        expect(ok(page(button('https://example.org')))).toBe(true);
        expect(ok(page(button('javascript:alert(1)')))).toBe(false);
    });

    it('maps columns to Puck slot fields restricted to the allowed block types', () => {
        const fields = puckFieldsFor(section.props);
        const sub = puckFieldsFor(sousSection.props);

        expect(fields.column1).toMatchObject({
            type: 'slot',
            label: 'Colonne 1',
        });
        expect((fields.column1 as { allow: string[] }).allow).toContain(
            'sous-section',
        );
        // Une sous-section n'accepte aucun conteneur : pas de troisième niveau possible dans l'éditeur.
        expect((sub.column1 as { allow: string[] }).allow).not.toContain(
            'sous-section',
        );
        expect((sub.column1 as { allow: string[] }).allow).not.toContain(
            'section',
        );
        expect(fields.layout).toMatchObject({ type: 'select' });
        expect(
            (fields.layout as { options: { label: string }[] }).options.map(
                (option) => option.label,
            ),
        ).toContain('Un tiers, deux tiers');
    });

    it('stores one JSON Schema copy per block (refs), and one x-block per type', () => {
        const json = JSON.stringify(generateSiteDocumentJsonSchema());

        expect(json).toContain('"$ref"');
        expect(json.match(/"x-block"/g)).toHaveLength(13);
    });

    it('reuses the same instance schema for a definition', () => {
        expect(blockInstanceSchema(section)).toBe(blockInstanceSchema(section));
    });

    it('folds the columns the layout no longer uses into the last kept column', () => {
        const props = {
            layout: '1-1',
            column1: ['a'],
            column2: ['b'],
            column3: ['c'],
            column4: ['d'],
        };

        expect(foldColumns(props)).toEqual({
            layout: '1-1',
            column1: ['a'],
            column2: ['b', 'c', 'd'],
            column3: [],
            column4: [],
        });
        const same = { ...props, layout: '1-1-1-1' };
        expect(foldColumns(same)).toBe(same);
    });

    it('renders the tree: columns, the reveal wrapper, and nothing for an unknown type', () => {
        const html = renderToStaticMarkup(
            <BlocksRenderer
                blocks={[
                    {
                        id: 's',
                        type: 'section',
                        props: {
                            layout: '1-2',
                            gap: 'md',
                            spaceBefore: 'md',
                            spaceAfter: 'md',
                            background: 'muted',
                            width: 'full',
                            mobileOrder: 'reverse',
                            reveal: 'slide',
                        },
                        data: null,
                        columns: [
                            [
                                {
                                    id: 't',
                                    type: 'titre',
                                    props: {
                                        text: 'Bonjour',
                                        level: 'h3',
                                        align: 'center',
                                        reveal: 'fade',
                                    },
                                    data: null,
                                },
                            ],
                            [
                                {
                                    id: 'x',
                                    type: 'carousel',
                                    props: {},
                                    data: null,
                                },
                            ],
                        ],
                    },
                ]}
            />,
        );

        expect(html).toContain('data-reveal="slide"');
        expect(html).toContain('data-reveal="fade"');
        expect(html).toContain('data-layout="1-2"');
        expect(html).toContain('<h3');
        expect(html).toContain('Bonjour');
        expect(html).toContain('md:grid-cols-[1fr_2fr]');
        expect(html).toContain('flex-col-reverse');
        expect(html).not.toContain('carousel');
    });

    it('draws only the columns the layout uses', () => {
        const html = renderToStaticMarkup(
            <BlocksRenderer
                blocks={[
                    {
                        id: 's',
                        type: 'section',
                        props: {
                            layout: '1',
                            gap: 'none',
                            spaceBefore: 'none',
                            spaceAfter: 'none',
                            background: 'none',
                            width: 'centered',
                            mobileOrder: 'normal',
                            reveal: 'none',
                        },
                        data: null,
                        columns: [[], []],
                    },
                ]}
            />,
        );

        expect(html.match(/min-w-0/g)).toHaveLength(1);
        expect(html).not.toContain('data-reveal');
    });

    it('draws no button for an unsafe or empty URL, even if one slipped through', () => {
        for (const url of ['', 'javascript:alert(1)']) {
            const html = renderToStaticMarkup(
                <BlocksRenderer
                    blocks={[
                        {
                            id: 'b',
                            type: 'bouton',
                            props: { label: 'Aller', url, variant: 'solid' },
                            data: null,
                        },
                    ]}
                />,
            );

            expect(html).not.toContain('<a');
        }
    });
});
