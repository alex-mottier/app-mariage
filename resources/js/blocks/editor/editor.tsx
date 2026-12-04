import { Puck, type Data } from '@puckeditor/core';
import '@puckeditor/core/no-external.css';
import { useMemo } from 'react';
import { buildPuckConfig } from './config.tsx';
import { loadLocale, saveLocale } from './locale.ts';
import { SimpleMode } from './simple-mode.tsx';
import type { SiteDocument } from '../site-document.ts';

/**
 * Éditeur de site en mode simple (essai). Importer `no-external.css` est ce qui empêche Puck d'injecter à l'exécution une
 * feuille de style chargée depuis un CDN tiers (`cdn.puck.run`) : Puck détecte `--_puck-styles-loaded` et saute l'injection.
 * Test : EditorCss (vitest) et BundleTest.
 */
export default function SiteEditor({
    document,
    locale,
    onSave,
}: {
    document: SiteDocument;
    locale: string;
    onSave: (document: SiteDocument) => void;
}) {
    const config = useMemo(() => buildPuckConfig(), []);
    const data = useMemo(
        () => loadLocale(document, locale),
        [document, locale],
    );

    return (
        <Puck config={config} data={data}>
            <SimpleMode
                locale={locale}
                onSave={(next: Data) =>
                    onSave(saveLocale(document, locale, next))
                }
            />
        </Puck>
    );
}
