import type { ComponentConfig, Config } from '@puckeditor/core';
import { labelFor, puckFieldsFor } from './fields.ts';
import type { AnyBlockDefinition } from '../registry.ts';
import { blockDefinitions } from '../registry.ts';
import { views } from '../views/index.tsx';

/** Props d'un composant Puck : celles du document, plus `id` ajouté par Puck. */
type Props = Record<string, unknown> & { id: string };

/**
 * Aperçu d'un bloc dans l'éditeur : le MÊME composant que le site invité (`views`), avec des données d'exemple quand le
 * bloc a un fournisseur (il est côté serveur et propre à un foyer, l'éditeur n'en a pas). Un seul rendu par type.
 */
const sampleData: Readonly<
    Partial<Record<AnyBlockDefinition['type'], unknown>>
> = {
    programme: { timezone: 'Europe/Zurich', events: [] },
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
            render: (props) => {
                const View = views[definition.type];
                const { id, ...rest } = props as Props;

                return (
                    <View
                        id={id}
                        props={rest as never}
                        data={sampleData[definition.type] as never}
                    />
                );
            },
        };
    }

    return { components };
}
