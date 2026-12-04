/**
 * Liste des définitions de blocs : lue par le générateur de JSON Schema et par l'éditeur (back-office). L'entrée invité
 * ne l'importe JAMAIS (elle tirerait Zod) : elle a son propre registre de composants (`views/index.tsx`).
 *
 * Deux familles de blocs « feuilles » : les blocs de DONNÉES (accueil, programme, infos, répondre : alimentés par un
 * fournisseur ou par le back-office) et les blocs LIBRES (titre, texte, image, bouton, espace, plus histoire et texte+image).
 * Les conteneurs sont la section (racine) et la sous-section (dans une colonne de section) ; voir ADR 005.
 *
 * Ajouter une feuille : sa définition ici (dans `leafDefinitions`), sa vue et son entrée dans `views/index.tsx` et dans
 * l'aperçu de `editor/config.tsx` (les types l'imposent), puis `pnpm blocks:schemas`.
 */
import { accueil } from './definitions/accueil.ts';
import { bouton } from './definitions/bouton.ts';
import { espace } from './definitions/espace.ts';
import { histoire } from './definitions/histoire.ts';
import { image } from './definitions/image.ts';
import { infos } from './definitions/infos.ts';
import { programme } from './definitions/programme.ts';
import { repondre } from './definitions/repondre.ts';
import { defineSection } from './definitions/section.ts';
import { defineSousSection } from './definitions/sous-section.ts';
import { texte } from './definitions/texte.ts';
import { texteImage } from './definitions/texte-image.ts';
import { titre } from './definitions/titre.ts';

/** Blocs de données. */
export const dataBlocks = [accueil, programme, infos, repondre] as const;

/** Blocs libres. */
export const freeBlocks = [
    titre,
    texte,
    image,
    bouton,
    espace,
    histoire,
    texteImage,
] as const;

export const leafDefinitions = [...dataBlocks, ...freeBlocks] as const;

export const sousSection = defineSousSection(leafDefinitions);
export const section = defineSection(leafDefinitions, sousSection);

export const blockDefinitions = [
    ...leafDefinitions,
    sousSection,
    section,
] as const;

export type LeafDefinition = (typeof leafDefinitions)[number];
export type AnyBlockDefinition = (typeof blockDefinitions)[number];
