import { Link, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { show } from '@/actions/App/Http/Controllers/EventResponsesController';
import { buttonVariants } from '@/components/ui/button';
import { formatSentAt } from '@/responses/format';
import { t } from '@/responses/t';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Log = App.Domains.Guests.Public.Data.HouseholdResponseLogData;
type Submission = App.Domains.Guests.Public.Data.HouseholdSubmissionData;

/**
 * Historique des envois d'un foyer (tâche 35a, lu dans `rsvp_submissions`) : la date, l'envoi par le lien d'invitation, chaque
 * réponse et les changements d'accompagnant (m174). Une personne retirée depuis n'a plus de nom : on le dit, sans le nom. Aucune
 * donnée de santé n'est lue (S12).
 */
export function HouseholdHistory({
    log,
    eventId,
}: {
    log: Log;
    eventId: string;
}) {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const close = show.url({ wedding: slug, event: eventId });

    return (
        <section
            aria-labelledby="household-history-title"
            className="mt-8 rounded-md border border-border p-4 md:p-6"
        >
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2
                    id="household-history-title"
                    className="text-lg font-semibold"
                >
                    {t('responses.history.title', {
                        household: log.householdName,
                    })}
                </h2>
                <Link
                    href={close}
                    preserveScroll
                    preserveState
                    only={['history']}
                    className={buttonVariants({
                        variant: 'outline',
                        size: 'sm',
                    })}
                >
                    <X aria-hidden="true" />
                    {t('responses.history.close')}
                </Link>
            </header>
            {log.submissions.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('responses.history.empty')}
                </p>
            ) : (
                <ol className="space-y-4">
                    {log.submissions.map((submission) => (
                        <SubmissionItem
                            key={submission.id}
                            submission={submission}
                        />
                    ))}
                </ol>
            )}
        </section>
    );
}

function SubmissionItem({ submission }: { submission: Submission }) {
    return (
        <li className="border-b border-border pb-4 last:border-b-0 last:pb-0">
            <p className="text-sm font-medium">
                <time dateTime={submission.sentAt}>
                    {formatSentAt(submission.sentAt)}
                </time>
            </p>
            <p className="mb-2 text-xs text-muted-foreground">
                {t('responses.history.via')}
            </p>
            <ul className="space-y-1 text-sm">
                {submission.answers.map((answer, index) => (
                    <li key={`a${index}`}>
                        {t('responses.history.answer', {
                            person:
                                answer.personName ??
                                t('responses.history.removedPerson'),
                            event:
                                answer.eventName ??
                                t('responses.history.removedEvent'),
                            status: t(`responses.status.${answer.status}`),
                        })}
                    </li>
                ))}
                {submission.companions.map((companion, index) => (
                    <li key={`c${index}`} className="text-muted-foreground">
                        {t(`responses.history.companion.${companion.kind}`)}
                        {companion.personName === null
                            ? ''
                            : ` : ${companion.personName}`}
                    </li>
                ))}
            </ul>
        </li>
    );
}
