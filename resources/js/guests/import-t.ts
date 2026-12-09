import { createTranslator } from '@/i18n/translator';
import { guests } from '@/i18n/fr/guests';
import { guestsImport } from '@/i18n/fr/guests-import';

/**
 * Traducteur de la page d'import : ses textes et ceux de la liste des invités (libellés des champs), à part du dictionnaire
 * de la liste pour que celle-ci ne charge pas les textes de l'import (budget de poids).
 */
export const t = createTranslator({ ...guests, ...guestsImport });
