import { createTranslator } from '@/i18n/translator';
import { team } from '@/i18n/fr/team';

/** Traducteur de l'écran Équipe, à part du dictionnaire du back-office (budget de poids, comme `@/events/t`). */
export const t = createTranslator(team);
