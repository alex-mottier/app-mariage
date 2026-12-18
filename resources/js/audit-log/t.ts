import { createTranslator } from '@/i18n/translator';
import { auditLog } from '@/i18n/fr/audit-log';

/** Traducteur de l'écran Journal d'audit, à part du dictionnaire du back-office (budget de poids, comme `@/team/t`). */
export const t = createTranslator(auditLog);
