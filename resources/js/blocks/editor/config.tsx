import type { ComponentConfig, Config } from '@puckeditor/core';
import { labelFor, puckFieldsFor } from './fields.ts';
import type { AnyBlockDefinition } from '../registry.ts';
import { blockDefinitions } from '../registry.ts';
import { ProgrammeView } from '../views/programme.tsx';
import type { BlockViewProps } from '../views/types.ts';
import type { programme } from '../definitions/programme.ts';

/** Props d'un composant Puck : celles du document, plus `id` ajouté par Puck. */
type Props = Record<string, unknown> & { id: string };

/**
 * Aperçu d'un bloc dans l'éditeur : le MÊME composant que le site invité, avec des données d'exemple (le fournisseur est
 * côté serveur et propre à un foyer, l'éditeur n'en a pas). Un seul rendu par type, donc jamais deux versions du bloc.
 */
const previews: Readonly<
    Record<AnyBlockDefinition['type'], (props: Props) => React.ReactNode>
> = {
    programme: (props) => (
        <ProgrammeView
            id={props.id}
            props={
                props as unknown as BlockViewProps<typeof programme>['props']
            }
            data={{ timezone: 'Europe/Zurich', events: [] }}
        />
    ),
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
            render: (props) => <>{previews[definition.type](props as Props)}</>,
        };
    }

    return { components };
}
