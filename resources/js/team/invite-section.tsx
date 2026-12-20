import { router, useHttp, usePage } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import { store } from '@/actions/App/Http/Controllers/TeamInvitationController';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { currentWeddingSlug } from '@/shell/wedding-switcher';
import { t } from '@/team/t';

type IssuedLink = { url: string; expiresAt: string };

const dateFormat = new Intl.DateTimeFormat('fr-CH', { dateStyle: 'long' });

export const formatDate = (iso: string): string =>
    dateFormat.format(new Date(iso));

/**
 * Invitation d'un co-organisateur (tâche 55c2a, S1, S9) : la case « accès au budget » choisit le préréglage, le serveur
 * décide (il refuse ce que l'invitant ne détient pas). Le lien n'existe que dans la réponse JSON du POST (`no-store`), gardé
 * dans l'état local de ce composant : jamais dans les props, ni dans une redirection, et il disparaît au rechargement.
 */
export default function InviteSection() {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const http = useHttp({ budget: false });
    const [link, setLink] = useState<IssuedLink | null>(null);
    const [failed, setFailed] = useState(false);
    const [copied, setCopied] = useState<boolean | null>(null);

    const create = async () => {
        setFailed(false);
        setCopied(null);

        try {
            const issued = (await http.post(
                store.url({ wedding: slug }),
            )) as IssuedLink;

            setLink({ url: issued.url, expiresAt: issued.expiresAt });
            router.reload({ only: ['invitations'] });
        } catch {
            setLink(null);
            setFailed(true);
        }
    };

    const copy = () => {
        if (link === null) {
            return;
        }

        void navigator.clipboard
            ?.writeText(link.url)
            .then(() => setCopied(true))
            .catch(() => setCopied(false));
    };

    return (
        <section
            aria-labelledby="team-invite-title"
            className="mb-8 rounded-lg border border-border p-4 md:p-5"
        >
            <h2 id="team-invite-title" className="text-lg font-semibold">
                {t('team.invite.title')}
            </h2>
            <p className="mt-1 max-w-[60ch] text-[0.875rem] text-muted-foreground">
                {t('team.invite.intro')}
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-x-6 gap-y-3">
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="team-invite-budget"
                        data-test="team-invite-budget"
                        checked={http.data.budget}
                        onCheckedChange={(checked) =>
                            http.setData('budget', checked === true)
                        }
                    />
                    <Label htmlFor="team-invite-budget">
                        {t('team.invite.budget')}
                    </Label>
                </div>
                <Button
                    type="button"
                    data-test="team-invite-create"
                    disabled={http.processing}
                    onClick={create}
                >
                    <Link2 aria-hidden="true" />
                    {http.processing
                        ? t('team.invite.processing')
                        : t('team.invite.create')}
                </Button>
            </div>
            {failed && (
                <p
                    role="alert"
                    data-test="team-invite-failed"
                    className="mt-3 text-sm text-destructive"
                >
                    {t('team.invite.failed')}
                </p>
            )}
            {link !== null && (
                <div
                    role="status"
                    data-test="team-invite-link"
                    className="mt-4 rounded-md border border-border bg-accent p-3 text-accent-foreground"
                >
                    <p className="text-sm font-medium">
                        {t('team.invite.once')}
                    </p>
                    <div className="mt-2 flex flex-wrap items-end gap-2">
                        <div className="min-w-0 flex-1 basis-56">
                            <Label
                                htmlFor="team-invite-url"
                                className="mb-1 block text-sm"
                            >
                                {t('team.invite.linkLabel')}
                            </Label>
                            <Input
                                id="team-invite-url"
                                readOnly
                                value={link.url}
                                data-test="team-invite-url"
                                className="font-mono text-sm"
                                onFocus={(event) =>
                                    event.currentTarget.select()
                                }
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            data-test="team-invite-copy"
                            onClick={copy}
                        >
                            {t('team.invite.copy')}
                        </Button>
                    </div>
                    <p aria-live="polite" className="mt-2 text-sm">
                        {copied === true && t('team.invite.copied')}
                        {copied === false && t('team.invite.copyFailed')}
                    </p>
                    <p className="mt-1 text-sm">
                        {t('team.invite.expires', {
                            date: formatDate(link.expiresAt),
                        })}
                    </p>
                </div>
            )}
        </section>
    );
}
