import type {
    BlockDefinition,
    DataOf,
    PublicPropsOf,
} from '../define-block.ts';

/** Ce que reçoit le composant d'un bloc : props publiques, plus les données du fournisseur s'il y en a un. */
export type BlockViewProps<D extends BlockDefinition> = {
    id: string;
    props: PublicPropsOf<D>;
    data: DataOf<D>;
};

/** Un bloc tel que le serveur l'envoie dans les props Inertia (déjà filtré par audience, données du foyer incluses). */
export type GuestBlock = {
    id: string;
    type: string;
    props: Record<string, unknown>;
    data: Record<string, unknown> | null;
    /** Conteneurs seulement (section, sous-section) : le contenu de chaque colonne utilisée, déjà filtré. */
    columns?: GuestBlock[][] | null;
};
