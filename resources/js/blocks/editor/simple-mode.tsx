/**
 * Mode simple (UX, tâche 58 : « interrupteurs on/off + panneau, sans glisser-déposer ») construit avec l'API de Puck, sans
 * son canevas : `<Puck>` fournit l'état et les champs, on ne monte NI `Puck.Preview`, NI `Puck.Components`, NI `Puck.Outline`
 * (les seuls composants glisser-déposer). `usePuck()` donne la liste des sections (le contenu des colonnes se modifie sur le canevas, tâche 58) ; un interrupteur remplace la section avec
 * `enabled` inversé (`dispatch({ type: 'replace' })`) ; `Puck.Fields` affiche le panneau de la section choisie.
 */
import { Puck, usePuck, type Data } from '@puckeditor/core';
import { t } from '@/i18n';
import { labelFor } from './fields.ts';

const ROOT_ZONE = 'root:default-zone';

export function SimpleMode({
    onSave,
    locale,
}: {
    onSave: (data: Data) => void;
    locale: string;
}) {
    const { appState, dispatch } = usePuck();
    const sections = appState.data.content;
    const selected = appState.ui.itemSelector;

    return (
        <div className="flex flex-col gap-4 p-4 md:flex-row">
            <section aria-labelledby="sections-title" className="md:w-1/3">
                <h2 id="sections-title" className="text-lg font-semibold">
                    {t('blocks.editor.sections')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('blocks.editor.locale', { locale })}
                </p>
                <ul className="mt-3 space-y-2">
                    {sections.map((section, index) => {
                        const props = section.props as {
                            id: string;
                            enabled: boolean;
                            name?: string;
                        };
                        const name =
                            props.name === undefined || props.name === ''
                                ? labelFor(`blocks.${section.type}.label`)
                                : props.name;

                        return (
                            <li
                                key={props.id}
                                className="flex items-center justify-between gap-2 rounded border p-2"
                            >
                                <label className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        role="switch"
                                        checked={props.enabled}
                                        aria-label={t('blocks.editor.toggle', {
                                            name,
                                        })}
                                        onChange={() =>
                                            dispatch({
                                                type: 'replace',
                                                destinationIndex: index,
                                                destinationZone: ROOT_ZONE,
                                                data: {
                                                    ...section,
                                                    props: {
                                                        ...props,
                                                        enabled: !props.enabled,
                                                    },
                                                },
                                            })
                                        }
                                    />
                                    <span>{name}</span>
                                </label>
                                <button
                                    type="button"
                                    className="text-sm underline"
                                    aria-pressed={selected?.index === index}
                                    onClick={() =>
                                        dispatch({
                                            type: 'setUi',
                                            ui: {
                                                itemSelector: {
                                                    index,
                                                    zone: ROOT_ZONE,
                                                },
                                            },
                                        })
                                    }
                                >
                                    {t('blocks.editor.edit')}
                                </button>
                            </li>
                        );
                    })}
                </ul>
                <button
                    type="button"
                    className="mt-4 rounded border px-3 py-1"
                    onClick={() => onSave(appState.data)}
                >
                    {t('blocks.editor.save')}
                </button>
            </section>
            <section aria-label={t('blocks.editor.panel')} className="flex-1">
                {selected === null ? (
                    <p className="text-sm text-muted-foreground">
                        {t('blocks.editor.empty')}
                    </p>
                ) : (
                    <Puck.Fields />
                )}
            </section>
        </div>
    );
}
