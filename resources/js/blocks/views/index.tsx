/**
 * Rendu des blocs côté invité (SSR et navigateur) : registre `type -> composant` et boucle. N'importe NI Zod NI Puck
 * (budget de poids, tâche 12 ; test d'architecture EntryIsolationTest) : les composants ne prennent que le TYPE des
 * définitions. Un type inconnu n'affiche rien (le serveur a déjà validé le document).
 */
import type { ComponentType, ReactNode } from 'react';
import type { LeafDefinition } from '../registry.ts';
import { isReveal } from '../layout-tokens.ts';
import { AccueilView } from './accueil.tsx';
import { BoutonView } from './bouton.tsx';
import { EspaceView } from './espace.tsx';
import { HistoireView } from './histoire.tsx';
import { ImageView } from './image.tsx';
import { InfosView } from './infos.tsx';
import { ProgrammeView } from './programme.tsx';
import { RepondreView } from './repondre.tsx';
import { SectionFrame } from './section.tsx';
import { TexteView } from './texte.tsx';
import { TexteImageView } from './texte-image.tsx';
import { TitreView } from './titre.tsx';
import type { GuestBlock } from './types.ts';

export type View = ComponentType<{ id: string; props: never; data: never }>;

/**
 * Un composant par type de bloc : le type `Record` sur les types du registre (import de TYPE seulement, effacé) fait
 * échouer `tsc` si une définition n'a pas de vue, ou si une vue n'a plus de définition.
 */
export const views: Readonly<Record<LeafDefinition['type'], View>> = {
    accueil: AccueilView as unknown as View,
    programme: ProgrammeView as unknown as View,
    infos: InfosView as unknown as View,
    histoire: HistoireView as unknown as View,
    'texte-image': TexteImageView as unknown as View,
    repondre: RepondreView as unknown as View,
    titre: TitreView as unknown as View,
    texte: TexteView as unknown as View,
    image: ImageView as unknown as View,
    bouton: BoutonView as unknown as View,
    espace: EspaceView as unknown as View,
};

const CONTAINERS = ['section', 'sous-section'];

/** Un bloc, ou un conteneur et, récursivement, le contenu de ses colonnes ; l'effet d'apparition enveloppe le tout. */
function BlockNode({ block }: { block: GuestBlock }) {
    let content: ReactNode = null;

    if (CONTAINERS.includes(block.type)) {
        content = (
            <SectionFrame
                nested={block.type === 'sous-section'}
                props={block.props as never}
                columns={(block.columns ?? []).map((column, index) => (
                    <BlocksRenderer key={index} blocks={column} />
                ))}
            />
        );
    } else if (Object.hasOwn(views, block.type)) {
        const View = views[block.type as LeafDefinition['type']];
        content = (
            <View
                id={block.id}
                props={block.props as never}
                data={block.data as never}
            />
        );
    }

    const reveal = block.props.reveal;

    return content === null || !isReveal(reveal) || reveal === 'none' ? (
        content
    ) : (
        <div data-reveal={reveal}>{content}</div>
    );
}

export function BlocksRenderer({ blocks }: { blocks: readonly GuestBlock[] }) {
    return (
        <>
            {blocks.map((block) => (
                <BlockNode key={block.id} block={block} />
            ))}
        </>
    );
}
