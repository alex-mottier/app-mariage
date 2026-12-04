import { createTranslator } from '@/i18n/translator';
import { home } from '@/i18n/fr/home';

/**
 * Traducteur de l'Accueil, à part du dictionnaire du back-office : ses textes ne servent qu'à cette page, chargée à la
 * demande. Dans `app.ts` ils alourdiraient l'entrée de toutes les pages (budget de poids, tâche 18f).
 */
export const t = createTranslator(home);
