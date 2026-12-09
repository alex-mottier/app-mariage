import { t } from '@/i18n';

type EventData = App.Domains.Core.Public.Data.EventData;

/**
 * Module à part du panneau (comme `household-title.ts`) : le registre des panneaux est chargé avec le back-office entier,
 * alors que le panneau l'est à la demande. Le titre est le seul morceau importé tout de suite.
 */
export function eventPanelTitle(
    id: string | null,
    props: Readonly<Record<string, unknown>> | undefined,
): string {
    if (id === null) {
        return t('shell.panel.event.new');
    }

    const event = props?.event as EventData | null | undefined;

    return event?.id === id ? event.name : t('shell.panel.event.title');
}
