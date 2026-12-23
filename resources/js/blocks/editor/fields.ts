/**
 * Champs Puck DÉRIVÉS du schéma Zod d'un bloc : jamais écrits à la main, donc jamais en désaccord avec la validation.
 * Types gérés : colonne (`slot`), chaîne (texte ou zone de texte selon `x-widget`), booléen (oui/non), énumération (liste), tableau d'objets
 * (Puck n'édite pas de tableau de valeurs nues, voir `audienceSchema`), objet. Un autre type lève une erreur : on ne
 * produit jamais un champ silencieusement faux.
 */
import type { Field } from '@puckeditor/core';
import { createElement } from 'react';
import type { z } from 'zod';
import { t } from '@/i18n';
import type { FieldMeta } from '../define-block.ts';
import { app } from '@/i18n/fr/app';
import { visibleLength } from '../decode-entities.ts';

const dictionary: Readonly<Record<string, string>> = app;

/** Libellé français d'une clé de traduction dynamique (`x-label`) ; la clé elle-même si elle manque (visible, donc vite corrigée). */
export function labelFor(key: string): string {
    return dictionary[key] ?? key;
}

/** Métadonnées d'un champ : celles de l'enveloppe `optional` priment sur celles du schéma enveloppé. */
function metaOf(schema: z.ZodType): Partial<FieldMeta> {
    const own = (schema.meta() ?? {}) as Partial<FieldMeta>;

    return schema.def.type === 'optional'
        ? { ...metaOf((schema as z.ZodOptional).unwrap() as z.ZodType), ...own }
        : own;
}

/**
 * Zone de texte d'un texte riche avec son compteur « n / max ». Le dépassement est dit en toutes lettres (« n caractères
 * en trop »), pas seulement par la couleur ; la région `aria-live` existe dès le rendu pour que le changement soit annoncé.
 */
function richTextField(label: string, max: number): Field {
    return {
        type: 'custom',
        label,
        render: ({ value, onChange, name, id, readOnly }) => {
            const text = typeof value === 'string' ? value : '';
            const used = visibleLength(text);
            const over = used - max;
            const countId = `${id ?? name}-count`;

            return createElement(
                'div',
                { className: 'flex flex-col gap-1' },
                createElement('textarea', {
                    id: id ?? name,
                    name,
                    value: text,
                    readOnly,
                    rows: 6,
                    className:
                        'border-input placeholder:text-muted-foreground w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base outline-none md:text-sm focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/25 aria-invalid:border-destructive',
                    'aria-invalid': over > 0,
                    'aria-describedby': countId,
                    onChange: (event: { currentTarget: { value: string } }) =>
                        onChange(event.currentTarget.value),
                }),
                createElement(
                    'p',
                    {
                        id: countId,
                        'aria-live': 'polite',
                        className:
                            over > 0
                                ? 'text-[13px] text-destructive-foreground'
                                : 'text-[13px] text-muted-foreground',
                    },
                    t('blocks.richtext.count', { used, max }),
                    over > 0 ? ` ${t('blocks.richtext.over', { over })}` : null,
                ),
            );
        },
    };
}

export function fieldFromSchema(name: string, schema: z.ZodType): Field {
    const meta = metaOf(schema);
    const label = labelFor(meta['x-label'] ?? name);

    switch (schema.def.type) {
        case 'optional': {
            // Absent du document = champ vide dans l'éditeur ; le schéma ne l'exige pas.
            const inner = fieldFromSchema(
                name,
                (schema as z.ZodOptional).unwrap() as z.ZodType,
            );

            return { ...inner, label };
        }
        case 'string': {
            const { maxLength } = schema as z.ZodString;

            // Texte riche borné : zone de texte avec compteur sur la longueur visible, comme le serveur (m398).
            if (meta['x-widget'] === 'richtext' && maxLength !== null) {
                return richTextField(label, maxLength);
            }

            return {
                type:
                    meta['x-widget'] === 'textarea' ||
                    meta['x-widget'] === 'richtext'
                        ? 'textarea'
                        : 'text',
                label,
            };
        }
        case 'number': {
            const { minValue, maxValue } = schema as z.ZodNumber;

            return {
                type: 'number',
                label,
                ...(Number.isFinite(minValue) && minValue !== null
                    ? { min: minValue }
                    : {}),
                ...(Number.isFinite(maxValue) && maxValue !== null
                    ? { max: maxValue }
                    : {}),
            };
        }
        case 'boolean':
            return {
                type: 'radio',
                label,
                options: [
                    { label: t('blocks.common.yes'), value: true },
                    { label: t('blocks.common.no'), value: false },
                ],
            };
        case 'enum':
            return {
                type: 'select',
                label,
                options: (schema as z.ZodEnum).options.map((value) => ({
                    label: labelFor(
                        `${meta['x-options'] ?? `blocks.${name}`}.${String(value)}`,
                    ),
                    value: String(value),
                })),
            };
        case 'array': {
            // Une colonne : un champ `slot` de Puck, qui n'accepte que les types de blocs listés (`x-allow`).
            if (meta['x-widget'] === 'slot') {
                return {
                    type: 'slot',
                    label,
                    allow: [...(meta['x-allow'] ?? [])],
                };
            }

            const element = (schema as z.ZodArray).element as z.ZodType;

            if (element.def.type !== 'object') {
                throw new Error(
                    `Field "${name}": Puck arrays hold objects, wrap the value in an object.`,
                );
            }

            return {
                type: 'array',
                label,
                arrayFields: fieldsFromShape((element as z.ZodObject).shape),
            };
        }
        case 'object':
            return {
                type: 'object',
                label,
                objectFields: fieldsFromShape((schema as z.ZodObject).shape),
            };
        default:
            throw new Error(
                `Field "${name}": unsupported Zod type "${schema.def.type}".`,
            );
    }
}

export function fieldsFromShape(
    shape: Readonly<Record<string, z.ZodType>>,
): Record<string, Field> {
    return Object.fromEntries(
        Object.entries(shape).map(([name, schema]) => [
            name,
            fieldFromSchema(name, schema),
        ]),
    );
}

/** Champs d'un bloc pour Puck : tous ceux du schéma sauf `id` (géré par Puck) et `enabled` (interrupteur du mode simple). */
export function puckFieldsFor(props: z.ZodObject): Record<string, Field> {
    const { id: _id, enabled: _enabled, ...shape } = props.shape;

    return fieldsFromShape(shape);
}
