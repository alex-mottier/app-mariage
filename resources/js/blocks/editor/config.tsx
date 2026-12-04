import type { ComponentConfig, Config } from '@puckeditor/core';
import type { ComponentType } from 'react';
import { labelFor, puckFieldsFor } from './fields.ts';
import {
    COLUMN_KEYS,
    columnCount,
    foldColumns,
    type Layout,
    type LayoutProps,
} from '../layout-tokens.ts';
import type { AnyBlockDefinition, LeafDefinition } from '../registry.ts';
import { blockDefinitions } from '../registry.ts';
import { SectionFrame } from '../views/section.tsx';
import { views } from '../views/index.tsx';

/** Props d'un composant Puck : celles du document, plus `id` ajouté par Puck. */
type Props = Record<string, unknown> & { id: string };

/**
 * Aperçu d'un bloc dans l'éditeur : le MÊME composant que le site invité (`views`), avec des données d'exemple quand le
 * bloc a un fournisseur (il est côté serveur et propre à un foyer, l'éditeur n'en a pas). Un seul rendu par type.
 */
const sampleData: Readonly<Partial<Record<LeafDefinition['type'], unknown>>> = {
    programme: { timezone: 'Europe/Zurich', events: [] },
};

const isContainer = (type: string): boolean =>
    type === 'section' || type === 'sous-section';

type SlotRender = ComponentType<Record<string, unknown>>;

/** Aperçu d'une section ou sous-section : le cadre du site invité, une zone de dépôt (`slot`) par colonne utilisée. */
function Container({ props, nested }: { props: Props; nested: boolean }) {
    const layout = props.layout as Layout;
    const columns = COLUMN_KEYS.slice(0, columnCount(layout)).map((key) => {
        const Slot = props[key] as SlotRender;

        return <Slot key={key} />;
    });

    return (
        <SectionFrame
            props={props as unknown as LayoutProps}
            columns={columns}
            nested={nested}
        />
    );
}

/** Une colonne en trop (répartition réduite) n'a plus de champ, et son contenu passe dans la dernière colonne gardée. */
const containerHooks: Pick<ComponentConfig, 'resolveData' | 'resolveFields'> = {
    resolveData: ({ props }) => ({
        props: foldColumns(props as Props) as never,
    }),
    resolveFields: ({ props }, { fields }) => {
        const used = columnCount((props as Props).layout as Layout);

        return Object.fromEntries(
            Object.entries(fields).filter(([name]) => {
                const index = (COLUMN_KEYS as readonly string[]).indexOf(name);

                return index === -1 || index < used;
            }),
        );
    },
};

/** Configuration Puck dérivée des définitions : champs, valeurs par défaut, libellé, aperçu. */
export function buildPuckConfig(
    definitions: readonly AnyBlockDefinition[] = blockDefinitions,
): Config {
    const components: Record<string, ComponentConfig> = {};

    for (const definition of definitions) {
        components[definition.type] = {
            label: labelFor(definition.labelKey),
            fields: puckFieldsFor(definition.props),
            defaultProps: definition.defaultProps as Record<string, unknown>,
            ...(isContainer(definition.type) ? containerHooks : {}),
            render: (props) => {
                if (isContainer(definition.type)) {
                    return (
                        <Container
                            props={props as Props}
                            nested={definition.type === 'sous-section'}
                        />
                    );
                }

                const View = views[definition.type as LeafDefinition['type']];
                const { id, ...rest } = props as Props;

                return (
                    <View
                        id={id}
                        props={rest as never}
                        data={
                            sampleData[
                                definition.type as LeafDefinition['type']
                            ] as never
                        }
                    />
                );
            },
        };
    }

    return { components };
}
