import type { ALIGNS } from '../content-tokens.ts';

export const ALIGN_CLASS: Readonly<Record<(typeof ALIGNS)[number], string>> = {
    left: 'text-left',
    center: 'text-center',
    right: 'text-right',
};
