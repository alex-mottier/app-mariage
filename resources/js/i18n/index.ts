import { createTranslator } from './translator';
import { app } from './fr/app';

/** Traducteur du back-office. Les entrées invité et admin ont le leur (`@/guest/i18n`, `@/admin/i18n`). */
export const t = createTranslator(app);

export { createTranslator } from './translator';
export type { Translator } from './translator';
