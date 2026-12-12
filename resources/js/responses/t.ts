import { createTranslator } from '@/i18n/translator';
import { responses } from '@/i18n/fr/responses';

/**
 * Traducteur de l'écran Réponses, à part du dictionnaire du back-office : ses textes ne servent qu'à cette page et au lien du
 * panneau d'un événement, chargés à la demande (budget de poids de l'entrée, comme `@/events/t`).
 */
export const t = createTranslator(responses);
