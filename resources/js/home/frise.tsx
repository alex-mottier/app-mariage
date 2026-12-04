import { t } from '@/home/t';
import { cn } from '@/lib/utils';
import { formatMilestoneDate } from '@/home/labels';
import type { Milestone, MilestoneKey, Timeline } from '@/home/timeline';

const labelKeys = {
    start: 'home.timeline.start',
    today: 'home.timeline.today',
    lastMonth: 'home.timeline.lastMonth',
    wedding: 'home.timeline.wedding',
} as const satisfies Record<MilestoneKey, string>;

const stateKeys = {
    past: 'home.timeline.past',
    today: 'home.timeline.current',
    upcoming: 'home.timeline.upcoming',
} as const satisfies Record<Milestone['state'], string>;

/** Le texte lu par un lecteur d'écran : « Dernier mois, 14 mai (à venir) ». */
function spokenText(milestone: Milestone): string {
    const key =
        milestone.key === 'start'
            ? 'home.timeline.startLong'
            : labelKeys[milestone.key];

    return `${t(key)}, ${formatMilestoneDate(milestone.date, milestone.key !== 'lastMonth' && milestone.key !== 'today')} (${t(stateKeys[milestone.state])})`;
}

function Dot({ milestone }: { milestone: Milestone }) {
    const base = 'block shrink-0 rounded-full';

    if (milestone.key === 'today') {
        return (
            <span
                aria-hidden="true"
                className={cn(
                    base,
                    'size-[1.375rem] border-2 border-primary bg-primary ring-3 ring-background ring-inset',
                )}
            />
        );
    }

    if (milestone.key === 'wedding') {
        return (
            <span
                aria-hidden="true"
                className={cn(
                    base,
                    'size-4 border-2 border-primary',
                    milestone.state === 'upcoming' ? 'bg-card' : 'bg-primary',
                )}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            className={cn(
                base,
                milestone.state === 'past'
                    ? 'mt-0.5 size-2 bg-primary'
                    : 'size-3 border-2 border-input bg-card',
            )}
        />
    );
}

function Label({ milestone }: { milestone: Milestone }) {
    const withYear = milestone.key === 'start' || milestone.key === 'wedding';

    return (
        <span aria-hidden="true" className="flex flex-col whitespace-nowrap">
            <b className="text-xs leading-tight font-semibold">
                {t(labelKeys[milestone.key])}
            </b>
            {milestone.key !== 'today' && (
                <small className="text-xs text-muted-foreground tabular-nums">
                    {formatMilestoneDate(milestone.date, withYear)}
                </small>
            )}
        </span>
    );
}

/** « Aujourd'hui » collé à une extrémité : l'étiquette s'aligne sur le bord au lieu de sortir de la frise. */
function todayPlacement(position: number): string {
    if (position < 10) {
        return 'top-[1.25rem] -translate-x-[0.6875rem] items-start text-left';
    }

    return position > 90
        ? 'top-[1.25rem] translate-x-[calc(-100%+0.6875rem)] items-end text-right'
        : placement.today;
}

const placement: Record<MilestoneKey, string> = {
    start: 'top-[1.5625rem] -translate-x-1.5 items-start text-left',
    wedding:
        'top-[1.5625rem] translate-x-[calc(-100%+0.5rem)] items-end text-right',
    today: 'top-[1.25rem] -translate-x-1/2 items-center',
    lastMonth: 'top-[1.5625rem] -translate-x-1/2 items-center max-sm:hidden',
};

/**
 * Frise jusqu'au jour J (design.md §11.4) : une ligne du jour de création au jour J, la part faite en `--primary`,
 * les jalons réels en points. Le lecteur d'écran lit une liste ordonnée (« Début de la préparation, 4 décembre 2026
 * (passé) »…), pas les positions. Le remplissage s'anime au chargement ; en mouvement réduit `--shift` vaut 0 et il
 * apparaît tout fait. Les étiquettes du dernier mois qui ne tiennent pas sont omises (point seul si passé).
 */
export function Frise({ timeline }: { timeline: Timeline }) {
    return (
        <div
            role="group"
            aria-label={t('home.timeline.label', {
                progress: timeline.progress,
            })}
            className="relative mt-6 h-[5.25rem]"
        >
            <span
                aria-hidden="true"
                className="absolute inset-x-0 top-[1.9375rem] h-0.5 rounded-full bg-border"
            />
            <span
                aria-hidden="true"
                className="absolute top-[1.9375rem] left-0 h-0.5 origin-left animate-[frise-grow_700ms_var(--ease-out)_both] rounded-full bg-primary"
                style={{ width: `${timeline.progress}%` }}
            />
            <ol>
                {timeline.milestones.map((milestone) => {
                    const dotOnly =
                        milestone.key === 'lastMonth' && !milestone.showLabel;

                    if (dotOnly && milestone.state !== 'past') {
                        return null;
                    }

                    return (
                        <li
                            key={milestone.key}
                            aria-current={
                                milestone.key === 'today' ? 'date' : undefined
                            }
                            className={cn(
                                'absolute flex flex-col gap-1.5',
                                milestone.key === 'today'
                                    ? todayPlacement(milestone.position)
                                    : placement[milestone.key],
                            )}
                            style={{ left: `${milestone.position}%` }}
                        >
                            <span className="sr-only">
                                {spokenText(milestone)}
                            </span>
                            {milestone.key === 'today' ? (
                                <>
                                    <span className="absolute bottom-full mb-1">
                                        <Label milestone={milestone} />
                                    </span>
                                    <Dot milestone={milestone} />
                                </>
                            ) : milestone.key === 'lastMonth' ? (
                                <>
                                    {!dotOnly && (
                                        <span className="absolute bottom-full mb-1">
                                            <Label milestone={milestone} />
                                        </span>
                                    )}
                                    <Dot milestone={milestone} />
                                </>
                            ) : (
                                <>
                                    <Dot milestone={milestone} />
                                    <Label milestone={milestone} />
                                </>
                            )}
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
