import { router, usePage } from '@inertiajs/react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { t } from '@/i18n';
import { home } from '@/routes/wedding';
import {
    currentWeddingSlug,
    shouldShowWeddingSwitcher,
} from '@/shell/wedding-switcher';

/**
 * Sélecteur de mariage du back-office : affiché seulement si le compte appartient à plus d'un mariage. La liste vient
 * des props partagées (slugs seulement, DTO) ; choisir un mariage ouvre son accueil.
 */
export function WeddingSwitcher() {
    const { weddings } = usePage<{
        weddings: App.Domains.Access.Public.Data.UserWeddingData[];
    }>().props;
    const { url } = usePage();

    if (!shouldShowWeddingSwitcher(weddings)) {
        return null;
    }

    return (
        <Select
            value={currentWeddingSlug(url) ?? undefined}
            onValueChange={(slug) => router.visit(home(slug))}
        >
            <SelectTrigger
                aria-label={t('shell.weddings.label')}
                className="w-44 max-w-[40vw]"
                data-test="wedding-switcher"
            >
                <SelectValue placeholder={t('shell.weddings.placeholder')} />
            </SelectTrigger>
            <SelectContent>
                {weddings.map((wedding) => (
                    <SelectItem key={wedding.slug} value={wedding.slug}>
                        {wedding.slug}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
