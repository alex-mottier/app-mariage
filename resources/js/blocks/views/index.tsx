/**
 * Rendu des blocs côté invité (SSR et navigateur) : registre `type -> composant` et boucle. N'importe NI Zod NI Puck
 * (budget de poids, tâche 12 ; test d'architecture EntryIsolationTest) : les composants ne prennent que le TYPE des
 * définitions. Un type inconnu n'affiche rien (le serveur a déjà validé le document).
 */
import type { ComponentType } from 'react';
import type { AnyBlockDefinition } from '../registry.ts';
import { AccueilView } from './accueil.tsx';
import { HistoireView } from './histoire.tsx';
import { InfosView } from './infos.tsx';
import { ProgrammeView } from './programme.tsx';
import { RepondreView } from './repondre.tsx';
import { TexteImageView } from './texte-image.tsx';
import type { GuestBlock } from './types.ts';

export type View = ComponentType<{ id: string; props: never; data: never }>;

/**
 * Un composant par type de bloc : le type `Record` sur les types du registre (import de TYPE seulement, effacé) fait
 * échouer `tsc` si une définition n'a pas de vue, ou si une vue n'a plus de définition.
 */
export const views: Readonly<Record<AnyBlockDefinition['type'], View>> = {
    accueil: AccueilView as unknown as View,
    programme: ProgrammeView as unknown as View,
    infos: InfosView as unknown as View,
    histoire: HistoireView as unknown as View,
    'texte-image': TexteImageView as unknown as View,
    repondre: RepondreView as unknown as View,
};

export function BlocksRenderer({ blocks }: { blocks: readonly GuestBlock[] }) {
    return (
        <>
            {blocks.map((block) => {
                const View = Object.hasOwn(views, block.type)
                    ? views[block.type as AnyBlockDefinition['type']]
                    : undefined;

                return View === undefined ? null : (
                    <View
                        key={block.id}
                        id={block.id}
                        props={block.props as never}
                        data={block.data as never}
                    />
                );
            })}
        </>
    );
}
