import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { destroy } from '@/actions/App/Http/Controllers/TeamMemberController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/team/t';

type Props = {
    slug: string;
    membershipId: string;
    name: string;
    onClose: () => void;
};

/**
 * Confirmation du retrait d'un membre (tâche 55b2c). Montée au clic sur « Retirer » seulement (la page, elle, est chargée à
 * la demande). Le serveur décide : `RemoveMember` refuse un retrait interdit, et la page montre
 * alors l'erreur de formulaire (`errors.membership`).
 */
export default function RemoveMemberDialog({
    slug,
    membershipId,
    name,
    onClose,
}: Props) {
    const cancelRef = useRef<HTMLButtonElement>(null);
    const [removing, setRemoving] = useState(false);

    return (
        <Dialog open onOpenChange={(open) => !open && !removing && onClose()}>
            <DialogContent
                onOpenAutoFocus={(e) => {
                    e.preventDefault();
                    cancelRef.current?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        {t('team.remove.title', { name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('team.remove.text')}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button ref={cancelRef} type="button" variant="outline">
                            {t('team.remove.cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={removing}
                        onClick={() =>
                            router.delete(
                                destroy.url({
                                    wedding: slug,
                                    membership: membershipId,
                                }),
                                {
                                    preserveScroll: true,
                                    onStart: () => setRemoving(true),
                                    onFinish: () => {
                                        setRemoving(false);
                                        onClose();
                                    },
                                },
                            )
                        }
                    >
                        {t('team.remove.confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
