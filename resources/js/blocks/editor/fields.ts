/**
 * Champs Puck DÉRIVÉS du schéma Zod d'un bloc : jamais écrits à la main, donc jamais en désaccord avec la validation.
 * Types gérés : chaîne (texte ou zone de texte selon `x-widget`), booléen (oui/non), énumération (liste), tableau d'objets
 * (Puck n'édite pas de tableau de valeurs nues, voir `audienceSchema`), objet. Un autre type lève une erreur : on ne
 * produit jamais un champ silencieusement faux.
 */
import type { Field } from '@puckeditor/core';
import type { z } from 'zod';
import { t } from '@/i18n';
import { app } from '@/i18n/fr/app';

const dictionary: Readonly<Record<string, string>> = app;

/** Libellé français d'une clé de traduction dynamique (`x-label`) ; la clé elle-même si elle manque (visible, donc vite corrigée). */
export function labelFor(key: string): string {
    return dictionary[key] ?? key;
}

type FieldMeta = { 'x-label'?: string; 'x-widget'?: string };

export function fieldFromSchema(name: string, schema: z.ZodType): Field {
    const meta = (schema.meta() ?? {}) as FieldMeta;
    const label = labelFor(meta['x-label'] ?? name);

    switch (schema.def.type) {
        case 'string':
            return {
                type: meta['x-widget'] === 'textarea' ? 'textarea' : 'text',
                label,
            };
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
                    label: labelFor(`blocks.${name}.${String(value)}`),
                    value: String(value),
                })),
            };
        case 'array': {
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
