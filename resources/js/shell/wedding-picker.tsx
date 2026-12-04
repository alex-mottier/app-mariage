import { Check, Pin, Search } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { togglePin } from '@/shell/pin-wedding';
import { countdownLabel } from '@/shell/wedding-labels';
import { WeddingMonogram } from '@/shell/wedding-monogram';
import {
    filterWeddings,
    formatWeddingDate,
    groupWeddings,
    weddingNames,
    type ShellWedding,
} from '@/shell/weddings';

type Props = {
    weddings: readonly ShellWedding[];
    currentSlug: string | null;
    today: Date;
    onPick: (wedding: ShellWedding) => void;
};

/**
 * Liste de choix d'un mariage (popover sur ordinateur, feuille du bas sur mobile) : recherche en `combobox`, mariages en
 * `listbox` groupée (À venir, Célébrés), option active par `aria-activedescendant` (le focus reste dans le champ).
 * Flèches, Début, Fin, Entrée ; Échap est géré par le conteneur (Radix), qui rend le focus au bouton.
 */
export function WeddingPicker({ weddings, currentSlug, today, onPick }: Props) {
    const id = useId();
    const listId = `${id}-list`;
    const [query, setQuery] = useState('');
    // L'option active est suivie par son slug : épingler déplace un mariage d'un groupe à l'autre, l'option reste la sienne.
    const [activeSlug, setActiveSlug] = useState<string | null>(null);
    const groups = groupWeddings(filterWeddings(weddings, query), today);
    const flat = groups.flatMap((group) => group.items);
    const activeIndex = Math.max(
        flat.findIndex((wedding) => wedding.slug === activeSlug),
        0,
    );
    const setActive = (index: number) =>
        setActiveSlug(flat.at(index)?.slug ?? null);
    const optionId = (wedding: ShellWedding) => `${id}-${wedding.slug}`;
    const activeWedding = flat.at(activeIndex);

    useEffect(() => {
        if (activeWedding !== undefined) {
            document
                .getElementById(optionId(activeWedding))
                ?.scrollIntoView?.({ block: 'nearest' });
        }
    });

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive(Math.min(flat.length - 1, activeIndex + 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(Math.max(0, activeIndex - 1));
        } else if (event.key === 'Home' && query === '') {
            event.preventDefault();
            setActive(0);
        } else if (event.key === 'End' && query === '') {
            event.preventDefault();
            setActive(flat.length - 1);
        } else if (event.key === 'Enter' && activeWedding !== undefined) {
            event.preventDefault();

            if (event.shiftKey) {
                togglePin(activeWedding);
            } else {
                onPick(activeWedding);
            }
        }
    };

    return (
        <div className="flex min-h-0 flex-col">
            <div className="flex items-center gap-2 border-b border-border px-3">
                <Search
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        activeWedding === undefined
                            ? undefined
                            : optionId(activeWedding)
                    }
                    aria-label={t('shell.weddings.search')}
                    placeholder={t('shell.weddings.searchPlaceholder')}
                    autoComplete="off"
                    autoFocus
                    value={query}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                    }}
                    onKeyDown={onKeyDown}
                    className="h-11 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                />
            </div>
            <div
                id={listId}
                role="listbox"
                aria-label={t('shell.weddings.listLabel')}
                className="max-h-80 min-h-0 overflow-y-auto p-1"
            >
                {groups.map((group) => (
                    <div
                        key={group.key}
                        role="group"
                        aria-label={t(`shell.weddings.group.${group.key}`)}
                    >
                        <p
                            aria-hidden="true"
                            className="px-2 pt-2 pb-1 label-caps"
                        >
                            {t(`shell.weddings.group.${group.key}`)}
                        </p>
                        {group.items.map((wedding) => {
                            const isActive = wedding === activeWedding;
                            const isCurrent = wedding.slug === currentSlug;
                            const date = formatWeddingDate(wedding.date);

                            return (
                                <div
                                    key={wedding.slug}
                                    id={optionId(wedding)}
                                    role="option"
                                    aria-selected={isActive}
                                    onClick={() => onPick(wedding)}
                                    onMouseMove={() =>
                                        isActive
                                            ? undefined
                                            : setActiveSlug(wedding.slug)
                                    }
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-2 py-1.5',
                                        isActive &&
                                            'bg-accent text-accent-foreground',
                                    )}
                                >
                                    <WeddingMonogram
                                        wedding={wedding}
                                        size="sm"
                                    />
                                    <span className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate text-sm font-semibold">
                                            {weddingNames(wedding)}
                                        </span>
                                        {date !== null && (
                                            <span className="truncate text-xs text-muted-foreground tabular-nums">
                                                {date}
                                            </span>
                                        )}
                                    </span>
                                    {wedding.pinRank !== null && (
                                        <>
                                            <Pin
                                                className="size-3.5 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <span className="sr-only">
                                                {t('shell.weddings.pinned')}
                                            </span>
                                        </>
                                    )}
                                    {isCurrent ? (
                                        <>
                                            <Check
                                                className="size-4 shrink-0 text-primary"
                                                aria-hidden="true"
                                            />
                                            <span className="sr-only">
                                                {t('shell.weddings.current')}
                                            </span>
                                        </>
                                    ) : (
                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                            {countdownLabel(wedding, today)}
                                        </span>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                ))}
                {flat.length === 0 && (
                    <p
                        role="status"
                        className="px-3 py-6 text-center text-sm text-muted-foreground"
                    >
                        {t('shell.weddings.empty', { query })}
                        <br />
                        {t('shell.weddings.emptyHint')}
                    </p>
                )}
            </div>
            {flat.length > 0 && (
                <p className="border-t border-border px-3 py-2 text-xs text-muted-foreground">
                    {t('shell.weddings.pinHint')}
                </p>
            )}
        </div>
    );
}
