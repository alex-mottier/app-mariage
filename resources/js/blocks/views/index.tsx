/**
 * Rendu des blocs côté invité (SSR et navigateur) : registre `type -> composant` et boucle. N'importe NI Zod NI Puck
 * (budget de poids, tâche 12 ; test d'architecture EntryIsolationTest) : les composants ne prennent que le TYPE des
 * définitions. Un type inconnu n'affiche rien (le serveur a déjà validé le document).
 */
import type { ComponentType } from 'react';
import { ProgrammeView } from './programme.tsx';
import type { GuestBlock } from './types.ts';

type View = ComponentType<{ id: string; props: never; data: never }>;

const views: Readonly<Record<string, View | undefined>> = {
    programme: ProgrammeView as unknown as View,
};

export function BlocksRenderer({ blocks }: { blocks: readonly GuestBlock[] }) {
    return (
        <>
            {blocks.map((block) => {
                const View = Object.hasOwn(views, block.type)
                    ? views[block.type]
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
