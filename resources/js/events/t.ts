import { createTranslator } from '@/i18n/translator';
import { events } from '@/i18n/fr/events';

/**
 * Traducteur de l'écran Événements, à part du dictionnaire du back-office : ses textes ne servent qu'à cette page et à son
 * panneau, chargés à la demande (budget de poids de l'entrée, comme `@/guests/t`).
 */
export const t = createTranslator(events);
