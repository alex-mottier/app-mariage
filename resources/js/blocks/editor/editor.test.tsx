// @vitest-environment happy-dom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import demoFixture from '../../../../tests/Fixtures/blocks/demo-site.json?raw';
import SiteEditor from './editor.tsx';
import { parseDocument } from './locale.ts';
import { siteDocumentSchema, type SiteDocument } from '../site-document.ts';

/*
 * Tâche 17 : Puck charge la langue `fr` du document, l'utilisateur la modifie avec des interrupteurs et un panneau (sans
 * glisser-déposer), et l'enregistrement remet `fr` dans le document sans toucher aux autres langues. Joué dans un DOM simulé
 * (happy-dom) : il prouve la logique et l'API (`usePuck`, `Puck.Fields`), PAS le rendu visuel réel d'un navigateur.
 */

(
    globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }
).IS_REACT_ACT_ENVIRONMENT = true;

const original = parseDocument(demoFixture);
const withEnglish: SiteDocument = siteDocumentSchema().parse({
    ...original,
    en: { root: { props: {} }, content: [], zones: {} },
});

let container: HTMLDivElement;
let root: Root;

beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
    document.head.innerHTML = '';
});

async function mount(onSave: (document: SiteDocument) => void = () => {}) {
    await act(async () => {
        root.render(
            <SiteEditor document={withEnglish} locale="fr" onSave={onSave} />,
        );
    });
}

const switches = () => [
    ...container.querySelectorAll<HTMLInputElement>('input[role="switch"]'),
];
const button = (name: RegExp) =>
    [...container.querySelectorAll('button')].find((candidate) =>
        name.test(candidate.textContent ?? ''),
    );

describe('simple mode on Puck', () => {
    it('lists the fr sections with one switch each, reflecting `enabled`', async () => {
        await mount();

        expect(switches().map((toggle) => toggle.checked)).toEqual([
            true,
            true,
            false,
        ]);
        expect(container.textContent).toContain('Réservé à la famille');
        expect(container.textContent).toContain('Brouillon désactivé');
    });

    it('mounts no drag and drop surface (no canvas, no component drawer, no outline)', async () => {
        await mount();

        expect(
            container.querySelector(
                '[data-puck-preview], [data-puck-drawer], [data-puck-dnd]',
            ),
        ).toBeNull();
        expect(
            container.querySelectorAll(
                '[draggable="true"], [data-dnd-draggable]',
            ),
        ).toHaveLength(0);
    });

    it('turns a section off and saves it, keeping the other locale untouched', async () => {
        const onSave = vi.fn();
        await mount(onSave);

        await act(async () => switches()[0]?.click());
        expect(switches().map((toggle) => toggle.checked)).toEqual([
            false,
            true,
            false,
        ]);

        await act(async () => button(/Enregistrer/)?.click());

        const saved = onSave.mock.calls[0]?.[0] as SiteDocument;
        expect(saved.fr?.content.map((block) => block.props.enabled)).toEqual([
            false,
            true,
            false,
        ]);
        expect(saved.en).toEqual(withEnglish.en);
        // Le document enregistré passe la même validation que celle de PHP.
        expect(siteDocumentSchema().safeParse(saved).success).toBe(true);
    });

    it('edits a field in the side panel and saves it', async () => {
        const onSave = vi.fn();
        await mount(onSave);

        expect(container.textContent).toContain('Choisissez une section');

        await act(async () => button(/Modifier/)?.click());

        const title = [
            ...container.querySelectorAll<HTMLInputElement>(
                'input[type="text"]',
            ),
        ].find((input) => input.value === 'Programme');
        expect(title, 'the title field of the selected section').toBeDefined();

        await act(async () => {
            const setter = Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )?.set;
            setter?.call(title, 'Notre programme');
            title?.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => button(/Enregistrer/)?.click());

        const saved = onSave.mock.calls[0]?.[0] as SiteDocument;
        expect(saved.fr?.content[0]?.props).toMatchObject({
            id: 'programme-public',
            title: 'Notre programme',
        });
    });
});
