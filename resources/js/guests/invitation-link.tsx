import { router, useHttp, usePage } from '@inertiajs/react';
import { Copy, Link2, RefreshCw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { t } from '@/guests/t';
import {
    issue,
    regenerate,
    reveal,
    revoke,
} from '@/routes/wedding/invitation-link';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type LinkProps = {
    invitationLink: App.Domains.Access.Public.Data.InvitationLinkData | null;
};

/** Date d'un lien, en français, sans l'heure (le lien lui-même n'est jamais affiché, S2). */
export function linkDate(iso: string | null): string {
    return iso === null
        ? ''
        : new Date(iso).toLocaleDateString('fr-CH', { dateStyle: 'long' });
}

function useLinkRoutes(householdId: string) {
    const { url } = usePage();
    const args = {
        wedding: currentWeddingSlug(url) ?? '',
        household: householdId,
    };

    return { args };
}

/**
 * Lien d'invitation du foyer dans le panneau (tâche 28a, S2) : créer, remplacer, révoquer. L'état vient de la prop
 * `invitationLink` (jamais le jeton) ; `null` sans le droit `guests.edit`, où rien n'est affiché. Remplacer et révoquer
 * demandent une confirmation : l'ancien lien cesse de fonctionner aussitôt.
 */
export function InvitationLinkSection({
    householdId,
}: {
    householdId: string;
}) {
    const { invitationLink } = usePage<LinkProps>().props;
    const { args } = useLinkRoutes(householdId);
    const [busy, setBusy] = useState(false);

    if (invitationLink === null || invitationLink === undefined) {
        return null;
    }

    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const send = (url: string) => router.post(url, {}, options);
    const remove = (url: string) => router.delete(url, options);

    return (
        <section className="space-y-2" aria-labelledby="household-link">
            <h3 id="household-link" className="text-sm font-semibold">
                {t('guests.link.title')}
            </h3>
            {invitationLink.active ? (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('guests.link.active', {
                            date: linkDate(invitationLink.createdAt),
                        })}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <ConfirmLinkAction
                            icon={<RefreshCw aria-hidden="true" />}
                            open={t('guests.link.regenerate.open')}
                            title={t('guests.link.regenerate.title')}
                            text={t('guests.link.regenerate.text')}
                            confirm={t('guests.link.regenerate.confirm')}
                            busy={busy}
                            onConfirm={() => send(regenerate.url(args))}
                        />
                        <ConfirmLinkAction
                            icon={<Trash2 aria-hidden="true" />}
                            open={t('guests.link.revoke.open')}
                            title={t('guests.link.revoke.title')}
                            text={t('guests.link.revoke.text')}
                            confirm={t('guests.link.revoke.confirm')}
                            destructive
                            busy={busy}
                            onConfirm={() => remove(revoke.url(args))}
                        />
                    </div>
                </>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('guests.link.none')}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={busy}
                        onClick={() => send(issue.url(args))}
                    >
                        <Link2 aria-hidden="true" />
                        {t('guests.link.create')}
                    </Button>
                </>
            )}
        </section>
    );
}

function ConfirmLinkAction({
    icon,
    open,
    title,
    text,
    confirm,
    destructive = false,
    busy,
    onConfirm,
}: {
    icon: React.ReactNode;
    open: string;
    title: string;
    text: string;
    confirm: string;
    destructive?: boolean;
    busy: boolean;
    onConfirm: () => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);
    const [opened, setOpened] = useState(false);

    return (
        <Dialog open={opened} onOpenChange={setOpened}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    {icon}
                    {open}
                </Button>
            </DialogTrigger>
            <DialogContent
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button ref={cancelRef} type="button" variant="outline">
                            {t('guests.link.cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={busy}
                        onClick={() => {
                            setOpened(false);
                            onConfirm();
                        }}
                    >
                        {confirm}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * « Copier le lien » du pied du panneau (maquette Carnet) : lit le lien par un POST (réponse `no-store`, jamais dans les
 * props, S2/S8), le place dans le presse-papiers, puis l'annonce. N'existe que si le foyer a un lien actif.
 */
export function CopyInvitationLinkButton({
    householdId,
}: {
    householdId: string;
}) {
    const { invitationLink } = usePage<LinkProps>().props;
    const { args } = useLinkRoutes(householdId);
    const http = useHttp({});

    if (!invitationLink?.active) {
        return null;
    }

    const copy = async () => {
        try {
            const { url } = (await http.post(reveal.url(args))) as {
                url: string;
            };

            await navigator.clipboard.writeText(url);
            toast.success(t('guests.link.copied'));
        } catch {
            toast.error(t('guests.link.copyFailed'));
        }
    };

    return (
        <Button
            type="button"
            variant="outline"
            disabled={http.processing}
            onClick={copy}
        >
            <Copy aria-hidden="true" />
            {t('guests.link.copy')}
        </Button>
    );
}
