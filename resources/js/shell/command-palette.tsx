import { router } from '@inertiajs/react';
import { Check, LayoutGrid, Search, X } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { index as weddingsIndex } from '@/routes/weddings';
import { home } from '@/routes/wedding';
import { usePages } from '@/shell/use-pages';
import {
    buildPaletteItems,
    type PaletteGroup,
    type PaletteItem,
} from '@/shell/palette';
import { useShell, type PaletteScope } from '@/shell/shell-context';
import {
    readPreviousWedding,
    useShellWeddings,
} from '@/shell/use-shell-weddings';
import { countdownLabel } from '@/shell/wedding-labels';
import { WeddingMonogram } from '@/shell/wedding-monogram';

/** `@` (premier caractère) : filtre sur les mariages, seulement pour un compte qui en a plusieurs. */
const SCOPE_PREFIX = '@';

/**
 * Palette ⌘K / Ctrl+K sur `Dialog` (design.md §11.7, pas de `cmdk`) : champ en `combobox`, résultats en `listbox` groupée,
 * option active par `aria-activedescendant`. `@` filtre sur les mariages (« Revenir à … » en premier) ; ⌫ sur un champ
 * vide retire le filtre ; Échap ferme et Radix rend le focus à l'élément d'où l'on venait. Le contenu n'est monté qu'à
 * l'ouverture : saisie, filtre et sélection repartent de zéro à chaque fois.
 */
export function CommandPalette() {
    const { paletteOpen, setPaletteOpen, restorePaletteFocus } = useShell();

    return (
        <Dialog open={paletteOpen} onOpenChange={setPaletteOpen}>
            <DialogContent
                className="top-[12%] block max-h-[80svh] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
                onOpenAutoFocus={(event) => event.preventDefault()}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    restorePaletteFocus();
                }}
            >
                <DialogTitle className="sr-only">
                    {t('shell.search.title')}
                </DialogTitle>
                <DialogDescription className="sr-only">
                    {t('shell.search.description')}
                </DialogDescription>
                <PaletteBody close={() => setPaletteOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function PaletteBody({ close }: { close: () => void }) {
    const id = useId();
    const listId = `${id}-list`;
    const { paletteScope } = useShell();
    const { weddings, currentSlug, multi, today } = useShellWeddings();
    const pages = usePages(currentSlug, weddings.length);
    const [previousSlug] = useState(() =>
        readPreviousWedding(
            weddings.map((wedding) => wedding.slug),
            currentSlug,
        ),
    );
    const [query, setQuery] = useState('');
    const [scope, setScope] = useState<PaletteScope>(
        multi ? paletteScope : null,
    );
    const [active, setActive] = useState(0);
    const items = buildPaletteItems({
        query,
        scope,
        nav: pages,
        weddings,
        currentSlug,
        previousSlug,
        weddingsHref: weddingsIndex().url,
        weddingHref: (slug) => home(slug).url,
        countdown: (wedding) => countdownLabel(wedding, today) ?? '',
        today,
        weddingsIcon: LayoutGrid,
    });
    const activeIndex = Math.min(active, Math.max(items.length - 1, 0));
    const activeItem = items.at(activeIndex);
    const optionId = (index: number) => `${id}-option-${index}`;

    useEffect(() => {
        document
            .getElementById(optionId(activeIndex))
            ?.scrollIntoView?.({ block: 'nearest' });
    });

    const run = (item: PaletteItem | undefined) => {
        if (item === undefined) {
            return;
        }

        close();
        router.visit(item.href);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive(Math.min(items.length - 1, activeIndex + 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(Math.max(0, activeIndex - 1));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            run(activeItem);
        } else if (
            event.key === 'Backspace' &&
            query === '' &&
            scope !== null
        ) {
            event.preventDefault();
            setScope(null);
            setActive(0);
        }
    };

    const groups: {
        group: PaletteGroup;
        entries: { item: PaletteItem; index: number }[];
    }[] = [];

    items.forEach((item, index) => {
        const last = groups.at(-1);

        if (last !== undefined && last.group === item.group) {
            last.entries.push({ item, index });
        } else {
            groups.push({ group: item.group, entries: [{ item, index }] });
        }
    });

    return (
        <>
            <div className="flex items-center gap-2 border-b border-border px-4 pr-12">
                <Search
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                {scope !== null && (
                    <span className="flex shrink-0 items-center gap-1 rounded-md bg-accent px-2 py-1 text-xs font-semibold text-accent-foreground">
                        {t('shell.search.scope')}
                        <button
                            type="button"
                            aria-label={t('shell.search.scopeRemove')}
                            onClick={() => {
                                setScope(null);
                                setActive(0);
                            }}
                            className="rounded-sm p-0.5 hover:bg-background/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <X className="size-3" aria-hidden="true" />
                        </button>
                    </span>
                )}
                <input
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        activeItem === undefined
                            ? undefined
                            : optionId(activeIndex)
                    }
                    aria-label={t('shell.search.title')}
                    placeholder={
                        scope !== null
                            ? t('shell.search.placeholderWeddings')
                            : multi
                              ? t('shell.search.placeholderMulti')
                              : t('shell.search.placeholder')
                    }
                    autoComplete="off"
                    autoFocus
                    value={query}
                    onChange={(event) => {
                        const value = event.target.value;

                        if (
                            scope === null &&
                            multi &&
                            value.startsWith(SCOPE_PREFIX)
                        ) {
                            setScope('weddings');
                            setQuery(value.slice(SCOPE_PREFIX.length));
                        } else {
                            setQuery(value);
                        }

                        setActive(0);
                    }}
                    onKeyDown={onKeyDown}
                    className="h-12 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                />
            </div>
            <div
                id={listId}
                role="listbox"
                aria-label={t('shell.search.results')}
                className="max-h-[50svh] overflow-y-auto p-2"
            >
                {groups.map(({ group, entries }) => (
                    <div
                        key={group}
                        role="group"
                        aria-label={t(`shell.search.group.${group}`)}
                    >
                        <p
                            aria-hidden="true"
                            className="px-2 pt-2 pb-1 label-caps"
                        >
                            {t(`shell.search.group.${group}`)}
                        </p>
                        {entries.map(({ item, index }) => {
                            const Icon = item.icon;

                            return (
                                <div
                                    key={item.id}
                                    id={optionId(index)}
                                    role="option"
                                    aria-selected={index === activeIndex}
                                    onClick={() => run(item)}
                                    onMouseMove={() =>
                                        index === activeIndex
                                            ? undefined
                                            : setActive(index)
                                    }
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 text-sm',
                                        index === activeIndex &&
                                            'bg-accent text-accent-foreground',
                                    )}
                                >
                                    {item.wedding !== undefined ? (
                                        <WeddingMonogram
                                            wedding={item.wedding}
                                            size="xs"
                                        />
                                    ) : (
                                        Icon !== undefined && (
                                            <Icon
                                                className="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                        )
                                    )}
                                    <span className="min-w-0 flex-1 truncate">
                                        {item.label}
                                    </span>
                                    {item.shortcut !== undefined && (
                                        <span
                                            className="flex shrink-0 gap-1"
                                            aria-hidden="true"
                                        >
                                            <kbd className={kbdClass}>
                                                {'G'}
                                            </kbd>
                                            <kbd className={kbdClass}>
                                                {item.shortcut.toUpperCase()}
                                            </kbd>
                                        </span>
                                    )}
                                    {item.current === true && (
                                        <Check
                                            className="size-4 shrink-0 text-primary"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {item.hint !== undefined && (
                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                            {item.hint}
                                        </span>
                                    )}
                                    {item.srHint !== undefined && (
                                        <span className="sr-only">
                                            {item.srHint}
                                        </span>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                ))}
                {items.length === 0 && (
                    <p
                        role="status"
                        className="px-3 py-8 text-center text-sm text-muted-foreground"
                    >
                        {t('shell.search.empty', { query })}
                        <br />
                        {t('shell.search.emptyHint', {
                            hint: multi ? t('shell.search.emptyHintMulti') : '',
                        })}
                    </p>
                )}
            </div>
            <div
                aria-hidden="true"
                className="hidden items-center gap-4 border-t border-border px-4 py-2 text-xs text-muted-foreground md:flex"
            >
                <span className="flex items-center gap-1">
                    <kbd className={kbdClass}>{'↑'}</kbd>
                    <kbd className={kbdClass}>{'↓'}</kbd>
                    {t('shell.search.hint.navigate')}
                </span>
                <span className="flex items-center gap-1">
                    <kbd className={kbdClass}>{'↵'}</kbd>
                    {t('shell.search.hint.open')}
                </span>
                {multi && (
                    <span className="flex items-center gap-1">
                        <kbd className={kbdClass}>{'@'}</kbd>
                        {t('shell.search.hint.weddings')}
                    </span>
                )}
            </div>
        </>
    );
}

const kbdClass =
    'inline-grid h-5 min-w-5 place-items-center rounded border border-border border-b-2 bg-background px-1 text-[11px] font-semibold text-muted-foreground';
