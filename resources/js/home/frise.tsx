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

function Dot({
    milestone,
    filled = false,
}: {
    milestone: Milestone;
    /** Jour J déjà atteint ou « Aujourd'hui » fusionné avec lui : point plein. */
    filled?: boolean;
}) {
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
                    filled || milestone.state !== 'upcoming'
                        ? 'bg-primary'
                        : 'bg-card',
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
                    ? 'size-2 bg-primary'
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
        return 'top-[1.3125rem] -translate-x-[0.6875rem] items-start text-left';
    }

    return position > 90
        ? 'top-[1.3125rem] translate-x-[calc(-100%+0.6875rem)] items-end text-right'
        : placement.today;
}

const placement: Record<MilestoneKey, string> = {
    start: 'top-[1.5rem] -translate-x-1.5 items-start text-left',
    wedding:
        'top-[1.5rem] translate-x-[calc(-100%+0.5rem)] items-end text-right',
    today: 'top-[1.3125rem] -translate-x-1/2 items-center',
    lastMonth: 'top-[1.5rem] -translate-x-1/2 items-center',
};

/**
 * Frise jusqu'au jour J (design.md §11.4) : une ligne du jour de création au jour J, la part faite en `--primary`,
 * les jalons réels en points. Le lecteur d'écran lit une liste ordonnée (« Début de la préparation, 4 décembre 2026
 * (passé) »…), pas les positions. Le remplissage s'anime au chargement ; en mouvement réduit `--shift` vaut 0 et il
 * apparaît tout fait. Le dernier mois est toujours un point (et dans la liste lue) ; son étiquette n'est visible que si elle tient. Tout près du jour J, « Aujourd'hui » n'est plus qu'une étiquette et le point du jour J se remplit.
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
                    const { key } = milestone;
                    const mergedToday = key === 'today' && milestone.merged;
                    const weddingFilled = timeline.milestones.some(
                        (m) => m.merged,
                    );
                    const current =
                        key === 'today' ||
                        (key === 'wedding' && milestone.state === 'today');

                    return (
                        <li
                            key={key}
                            aria-current={current ? 'date' : undefined}
                            className={cn(
                                'absolute flex flex-col gap-1.5',
                                mergedToday
                                    ? 'top-[1.5rem] right-0'
                                    : key === 'today'
                                      ? todayPlacement(milestone.position)
                                      : placement[key],
                            )}
                            style={
                                mergedToday
                                    ? undefined
                                    : {
                                          // Le dernier mois, tout près du jour J, reste un point visible à côté de lui.
                                          left:
                                              key === 'lastMonth'
                                                  ? `min(${milestone.position}%, calc(100% - 1.5rem))`
                                                  : `${milestone.position}%`,
                                      }
                            }
                        >
                            <span className="sr-only">
                                {spokenText(milestone)}
                            </span>
                            {key === 'today' && (
                                <span
                                    className={cn(
                                        'absolute bottom-full mb-1',
                                        mergedToday && 'right-0',
                                    )}
                                >
                                    <Label milestone={milestone} />
                                </span>
                            )}
                            {key === 'today' && !mergedToday && (
                                <Dot milestone={milestone} />
                            )}
                            {key === 'lastMonth' && (
                                <>
                                    {milestone.showLabel && (
                                        <span className="absolute bottom-full mb-1 max-sm:hidden">
                                            <Label milestone={milestone} />
                                        </span>
                                    )}
                                    <span
                                        className="flex h-4 items-center"
                                        title={`${t(labelKeys.lastMonth)}, ${formatMilestoneDate(milestone.date, false)}`}
                                    >
                                        <Dot milestone={milestone} />
                                    </span>
                                </>
                            )}
                            {(key === 'start' || key === 'wedding') && (
                                <>
                                    <span className="flex h-4 items-center">
                                        <Dot
                                            milestone={milestone}
                                            filled={
                                                key === 'wedding' &&
                                                weddingFilled
                                            }
                                        />
                                    </span>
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
