import { createTranslator } from '@/i18n/translator';
import { guests } from '@/i18n/fr/guests';

/**
 * Traducteur de la liste des invités, à part du dictionnaire du back-office : ses textes ne servent qu'à cette page,
 * chargée à la demande (budget de poids de l'entrée, comme `@/home/t`).
 */
export const t = createTranslator(guests);
