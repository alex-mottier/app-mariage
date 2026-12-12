import { Head, usePage } from '@inertiajs/react';
import { t } from '@/team/t';

type TeamProps = { team: App.Domains.Access.Public.Data.TeamData };

/**
 * Écran « Équipe » (tâche 55b2b) : squelette serveur, la liste des membres seulement. Le menu de retrait et la mise en page
 * définitive viennent en 55b2c.
 */
export default function WeddingTeam() {
    const { team } = usePage<TeamProps>().props;

    return (
        <>
            <Head title={t('team.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <h1 className="text-xl font-semibold">{t('team.title')}</h1>
                <ul aria-label={t('team.list.label')}>
                    {team.members.map((member) => (
                        <li key={member.membershipId}>
                            <span>
                                {member.accountName ?? member.personName}
                            </span>{' '}
                            <span>{member.accountEmail}</span>{' '}
                            <span>
                                {t(
                                    `team.role.${member.role}` as 'team.role.couple',
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}
