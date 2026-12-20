import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/team/invite-section';
import { t } from '@/team/t';

type Links = App.Domains.Access.Public.Data.PendingAccessLinksData;

/**
 * Liens d'invitation en attente (tâche 55c2a) : les plus récents seulement (le serveur borne la liste), avec leur état lu
 * côté serveur (`AccountInvitation::state()`, m328). Jamais le lien lui-même : il n'a été affiché qu'à sa création (S1).
 */
export default function PendingLinks({ invitations }: { invitations: Links }) {
    const hidden = invitations.total - invitations.links.length;

    return (
        <section aria-labelledby="team-pending-title" className="mb-8">
            <h2 id="team-pending-title" className="text-lg font-semibold">
                {t('team.pending.title')}
            </h2>
            {invitations.links.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('team.pending.none')}
                </p>
            ) : (
                <ul
                    aria-label={t('team.pending.label')}
                    data-test="team-pending-links"
                    className="mt-2"
                >
                    {invitations.links.map((link) => (
                        <li
                            key={link.id}
                            className="flex min-h-12 flex-wrap items-center gap-x-4 gap-y-1 border-b border-border py-2 first:border-t"
                        >
                            <div className="min-w-0 basis-full sm:flex-1 sm:basis-56">
                                <p className="font-medium">
                                    {t(
                                        `team.role.${link.preset}` as 'team.role.co_organizer',
                                    )}
                                </p>
                                <p className="text-[0.8125rem] text-muted-foreground">
                                    {t('team.pending.created', {
                                        date: formatDate(link.createdAt),
                                    })}
                                    {', '}
                                    {t('team.pending.expires', {
                                        date: formatDate(link.expiresAt),
                                    })}
                                </p>
                            </div>
                            <Badge
                                variant={
                                    link.state === 'pending'
                                        ? 'outline'
                                        : 'secondary'
                                }
                            >
                                {t(
                                    `team.pending.state.${link.state}` as 'team.pending.state.pending',
                                )}
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
            {hidden > 0 && (
                <p className="mt-2 text-[0.8125rem] text-muted-foreground">
                    {t('team.pending.more', { count: String(hidden) })}
                </p>
            )}
        </section>
    );
}
