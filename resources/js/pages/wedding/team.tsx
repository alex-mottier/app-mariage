import { Head, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import InviteSection from '@/team/invite-section';
import PendingLinks from '@/team/pending-links';
import RemoveMemberDialog from '@/team/remove-dialog';
import { t } from '@/team/t';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type MemberData = App.Domains.Access.Public.Data.TeamMemberData;
type TeamProps = {
    team: App.Domains.Access.Public.Data.TeamData;
    invitations: App.Domains.Access.Public.Data.PendingAccessLinksData;
    errors?: Record<string, string>;
};

const displayName = (member: MemberData): string =>
    member.accountName ?? member.personName ?? t('team.row.noName');

/**
 * Écran « Équipe » (tâche 55b2c) : les personnes qui ont accès au mariage (nom, e-mail, rôle) et, sur chaque ligne que le
 * serveur dit retirable (`removable`, m200), un bouton « Retirer » avec confirmation. Le serveur décide : une ligne non
 * retirable n'a pas de bouton (jamais grisée, sauf le dernier compte des mariés qui l'explique).
 */
export default function WeddingTeam() {
    const { team, invitations, errors } = usePage<TeamProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [target, setTarget] = useState<MemberData | null>(null);
    const alertRef = useRef<HTMLDivElement>(null);
    const refusal = errors?.membership;
    // The removal keeps the scroll position: on a phone the refusal would stay above the visible part of the page.
    useEffect(() => {
        if (refusal !== undefined) {
            alertRef.current?.scrollIntoView?.({ block: 'start' });
        }
    }, [refusal]);
    const coupleCount = team.members.filter((m) => m.role === 'couple').length;

    return (
        <>
            <Head title={t('team.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <header className="mb-6">
                    <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                        {t('team.title')}
                    </h1>
                    <p className="mt-2 max-w-[60ch] text-[0.9375rem] leading-relaxed text-muted-foreground">
                        {t('team.intro')}
                    </p>
                </header>
                {errors?.membership !== undefined && (
                    <Alert
                        ref={alertRef}
                        variant="destructive"
                        className="mb-4 scroll-mt-4"
                    >
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>{t('team.error.title')}</AlertTitle>
                        <AlertDescription>{errors.membership}</AlertDescription>
                    </Alert>
                )}
                <InviteSection />
                <PendingLinks invitations={invitations} />
                <h2 className="mb-2 text-lg font-semibold">
                    {t('team.list.title')}
                </h2>
                <ul aria-label={t('team.list.label')}>
                    {team.members.map((member) => (
                        <li
                            key={member.membershipId}
                            className="flex min-h-14 flex-wrap items-center gap-x-4 gap-y-2 border-b border-border py-3 first:border-t"
                        >
                            <div className="min-w-0 basis-full sm:flex-1 sm:basis-56">
                                <p className="truncate font-medium">
                                    {displayName(member)}
                                </p>
                                {member.accountEmail !== null && (
                                    <p className="truncate text-[0.8125rem] text-muted-foreground">
                                        {member.accountEmail}
                                    </p>
                                )}
                            </div>
                            <Badge variant="outline">
                                {t(
                                    `team.role.${member.role}` as 'team.role.couple',
                                )}
                            </Badge>
                            {member.removable ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-label={t('team.remove.openLabel', {
                                        name: displayName(member),
                                    })}
                                    onClick={() => setTarget(member)}
                                >
                                    {t('team.remove.open')}
                                </Button>
                            ) : (
                                member.role === 'couple' &&
                                coupleCount === 1 && (
                                    <span className="text-[0.8125rem] text-muted-foreground">
                                        {t('team.row.lastCouple')}
                                    </span>
                                )
                            )}
                        </li>
                    ))}
                </ul>
            </div>
            {target !== null && (
                <RemoveMemberDialog
                    slug={slug}
                    membershipId={target.membershipId}
                    name={displayName(target)}
                    onClose={() => setTarget(null)}
                />
            )}
        </>
    );
}
