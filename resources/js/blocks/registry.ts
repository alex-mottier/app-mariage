/**
 * Liste des définitions de blocs : lue par le générateur de JSON Schema et par l'éditeur (back-office). L'entrée invité
 * ne l'importe JAMAIS (elle tirerait Zod) : elle a son propre registre de composants (`views/index.tsx`). Ajouter un bloc :
 * une définition ici, sa vue et son entrée dans `views/index.tsx` et dans l'aperçu de `editor/config.tsx` (les types
 * l'imposent), puis `pnpm blocks:schemas`.
 */
import { accueil } from './definitions/accueil.ts';
import { histoire } from './definitions/histoire.ts';
import { infos } from './definitions/infos.ts';
import { programme } from './definitions/programme.ts';
import { repondre } from './definitions/repondre.ts';
import { texteImage } from './definitions/texte-image.ts';

export const blockDefinitions = [
    accueil,
    programme,
    infos,
    histoire,
    texteImage,
    repondre,
] as const;

export type AnyBlockDefinition = (typeof blockDefinitions)[number];
