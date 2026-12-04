/**
 * Liste des définitions de blocs : lue par le générateur de JSON Schema et par l'éditeur (back-office). L'entrée invité
 * ne l'importe JAMAIS (elle tirerait Zod) : elle a son propre registre de composants (`views/index.ts`).
 */
import { programme } from './definitions/programme.ts';

export const blockDefinitions = [programme] as const;

export type AnyBlockDefinition = (typeof blockDefinitions)[number];
