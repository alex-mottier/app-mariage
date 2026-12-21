/**
 * Source unique d'un bloc du site (ADR 005) : `defineBlock` reçoit le schéma Zod 4 de ses champs et en dérive tout le
 * reste : champs Puck, JSON Schema versionné (validation PHP), type TypeScript des props pour le composant.
 *
 * Ce fichier et les définitions (`definitions/`) n'importent que Zod : jamais React, jamais Puck. Le composant d'un bloc
 * vit à part (`views/`) et ne prend que le TYPE des props : l'entrée invité n'embarque donc ni Zod ni Puck.
 */
import { z } from 'zod';
import { REVEALS } from './layout-tokens.ts';
import { SAFE_URL_PATTERN } from './safe-url.ts';

/** Version du format du document de site (JSON Schema généré, `schema_version` côté PHP). À incrémenter à toute rupture. */
export const SCHEMA_VERSION = 1;

/** Clés de métadonnées (`.meta()`), préfixées `x-` pour traverser le JSON Schema sans entrer en conflit avec ses mots-clés. */
export type FieldMeta = {
    /** Clé de traduction du libellé dans l'éditeur (back-office, français). */
    'x-label': string;
    /** Widget de l'éditeur ; `text` par défaut pour une chaîne. `richtext` : texte à paragraphes (voir `richText`). */
    'x-widget'?: 'text' | 'textarea' | 'richtext' | 'slot';
    /** Préfixe des clés de libellé des options d'une énumération (`<préfixe>.<valeur>`) ; par défaut `blocks.<champ>`. */
    'x-options'?: string;
    /** Types de blocs acceptés dans un champ `slot` (colonne) : liste fermée, aussi vérifiée par le schéma. */
    'x-allow'?: readonly string[];
};

/**
 * URL autorisée (S4) : `https:` ou `mailto:` seulement, ou vide. Une expression régulière, donc un `pattern` JSON Schema
 * que PHP rejoue à l'identique ; `javascript:`, `data:` et `http:` sont refusés.
 */
export const safeUrl = (): z.ZodString =>
    z.string().max(500).regex(SAFE_URL_PATTERN);

/**
 * Texte riche d'un bloc : du TEXTE, des paragraphes séparés par une ligne vide, jamais de balisage (S4 : aucun HTML dans le
 * document, donc rien à injecter ; le rendu crée un `<p>` par paragraphe). Le serveur assainit ces champs à
 * l'enregistrement (tâche 37a : liste blanche de balises, `RichTextSanitizer`) ; le rendu reste du texte, jamais du HTML. L'éditeur le montre comme une zone de texte.
 */
export const richText = (max: number, label: string): z.ZodString =>
    z
        .string()
        .max(max)
        .meta({ 'x-label': label, 'x-widget': 'richtext' } satisfies FieldMeta);

/** Audience commune à tous les blocs : qui voit le bloc. Le filtre est côté serveur, avant les props (S8). */
export const audienceSchema = z
    .strictObject({
        kind: z
            .enum(['public', 'guests', 'groups'])
            .meta({ 'x-label': 'blocks.audience.kind' }),
        // Puck n'édite que des tableaux d'objets : un identifiant nu doit être enveloppé.
        groups: z
            .array(
                z.strictObject({
                    groupId: z
                        .uuid()
                        .meta({ 'x-label': 'blocks.audience.groupId' }),
                }),
            )
            .max(50)
            .meta({ 'x-label': 'blocks.audience.groups' }),
    })
    .meta({ 'x-label': 'blocks.audience.label' });

export type Audience = z.output<typeof audienceSchema>;

export const PUBLIC_AUDIENCE: Audience = { kind: 'public', groups: [] };

/** Champs communs à tous les blocs, ajoutés par `defineBlock` : le bloc n'a pas à les redéclarer. */
const commonShape = {
    id: z.string().min(1).max(64),
    /** Interrupteur du mode simple : un bloc désactivé reste dans le document mais n'est jamais rendu. */
    enabled: z.boolean().meta({ 'x-label': 'blocks.enabled.label' }),
    audience: audienceSchema,
    /** Effet d'apparition CSS du bloc (aucun, fondu, glissement, zoom). */
    reveal: z.enum(REVEALS).meta({
        'x-label': 'blocks.reveal.label',
        'x-options': 'blocks.reveal',
    }),
} satisfies z.ZodRawShape;

export type BlockOptions<
    TType extends string,
    TShape extends z.ZodRawShape,
    TData extends z.ZodType | undefined,
> = {
    type: TType;
    /** Version du bloc ; à incrémenter avec une migration de contenu quand ses champs cassent. */
    version: number;
    /** Clé de traduction du nom du bloc dans l'éditeur. */
    labelKey: string;
    /** Champs propres au bloc (sans `id`, `enabled`, `audience`). */
    shape: TShape;
    /** Valeurs d'un bloc neuf. */
    defaults: z.output<z.ZodObject<TShape>>;
    /** Fournisseur de données (clé PHP, `DataProviderInterface::key()`) : données du foyer ajoutées côté serveur. */
    dataProvider?: string;
    /** Forme des données du fournisseur (typage du composant ; pas stockée dans le document). */
    data?: TData;
};

export type BlockDefinition<
    TType extends string = string,
    TShape extends z.ZodRawShape = z.ZodRawShape,
    TData extends z.ZodType | undefined = z.ZodType | undefined,
> = {
    readonly type: TType;
    readonly version: number;
    readonly labelKey: string;
    readonly dataProvider: string | undefined;
    /** Schéma complet des props stockées (communs + propres). */
    readonly props: z.ZodObject<typeof commonShape & TShape>;
    readonly data: TData;
    readonly defaultProps: z.output<z.ZodObject<TShape>> & {
        enabled: true;
        audience: Audience;
        reveal: 'none';
    };
};

/** Props stockées d'un bloc, déduites de sa définition. */
export type PropsOf<D extends BlockDefinition> = z.output<D['props']>;

/** Props envoyées au navigateur : sans `enabled` ni `audience`, que le serveur a déjà appliqués (S8 : on ne révèle pas qui d'autre voit le bloc). */
export type PublicPropsOf<D extends BlockDefinition> = Omit<
    PropsOf<D>,
    'enabled' | 'audience'
>;

/** Données du fournisseur, déduites de la définition (`undefined` sans fournisseur). */
export type DataOf<D extends BlockDefinition> = D['data'] extends z.ZodType
    ? z.output<D['data']>
    : undefined;

export function defineBlock<
    const TType extends string,
    TShape extends z.ZodRawShape,
    TData extends z.ZodType | undefined = undefined,
>(
    options: BlockOptions<TType, TShape, TData>,
): BlockDefinition<TType, TShape, TData> {
    if ((options.dataProvider === undefined) !== (options.data === undefined)) {
        throw new Error(
            `Block "${options.type}": dataProvider and data go together.`,
        );
    }

    for (const reserved of Object.keys(commonShape)) {
        if (reserved in options.shape) {
            throw new Error(
                `Block "${options.type}": "${reserved}" is a common field.`,
            );
        }
    }

    return {
        type: options.type,
        version: options.version,
        labelKey: options.labelKey,
        dataProvider: options.dataProvider,
        props: z.strictObject({ ...commonShape, ...options.shape }),
        data: options.data as TData,
        defaultProps: {
            ...options.defaults,
            enabled: true,
            audience: PUBLIC_AUDIENCE,
            reveal: 'none',
        },
    };
}

/** Un bloc stocké (et donc un élément de colonne Puck) : le type exact des props dépend de la définition. */
export type StoredBlock = {
    type: string;
    props: Record<string, unknown> & { id: string; enabled: boolean };
};

const instances = new WeakMap<BlockDefinition, z.ZodType<StoredBlock>>();

/**
 * Un bloc tel qu'il est stocké dans le document : `{ type, props }`. Mémorisé par définition : le MÊME objet est réutilisé
 * dans chaque colonne qui l'accepte, ce qui le fait référencer (`$ref`) plutôt que recopier dans le JSON Schema généré.
 * `x-block` porte ce que PHP lit : type, version et fournisseur de données.
 */
export function blockInstanceSchema(
    definition: BlockDefinition,
): z.ZodType<StoredBlock> {
    const known = instances.get(definition);

    if (known !== undefined) {
        return known;
    }

    const schema = z
        .strictObject({
            type: z.literal(definition.type),
            props: definition.props,
        })
        .meta({
            'x-block': {
                type: definition.type,
                version: definition.version,
                ...(definition.dataProvider === undefined
                    ? {}
                    : { dataProvider: definition.dataProvider }),
            },
        }) as unknown as z.ZodType<StoredBlock>;

    instances.set(definition, schema);

    return schema;
}
