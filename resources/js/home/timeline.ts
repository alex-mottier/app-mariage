/**
 * Frise de l'Accueil (tâche 18f, design.md §11.4) : du jour de création du mariage au jour J, calculée seulement
 * depuis ces deux dates et la date du jour. Aucun jalon inventé : le début, « Aujourd'hui », le dernier mois (J−30,
 * le moment « Dernier mois » de ux.md) et le jour J. Les jalons des modules (dégustation, réponses attendues) s'ajouteront
 * avec eux. Logique pure : les jours sont comptés en UTC pour que l'heure d'été ne décale rien.
 */
export type MilestoneKey = 'start' | 'today' | 'lastMonth' | 'wedding';

export type MilestoneState = 'past' | 'today' | 'upcoming';

export type Milestone = {
    key: MilestoneKey;
    /** `Y-m-d`. */
    date: string;
    /** 0 à 100, de la création au jour J. */
    position: number;
    state: MilestoneState;
    /** Faux quand l'étiquette gênerait celle d'un voisin, ou que le jalon est passé : la vue le dessine alors en simple point, ou pas du tout. */
    showLabel: boolean;
    /**
     * Seulement pour « Aujourd'hui » : trop près du jour J pour avoir son propre point (les deux se recouvriraient) ;
     * la vue n'en garde que l'étiquette et colore le point du jour J.
     */
    merged?: boolean;
};

export type Timeline = {
    /** Dans l'ordre chronologique. */
    milestones: Milestone[];
    /** Part du chemin faite, entière arrondie à l'inférieur : 100 seulement le jour J. */
    progress: number;
};

const LAST_MONTH_DAYS = 30;

/** Écart minimal (en % de la frise) entre l'étiquette du dernier mois et « Aujourd'hui », qui sont toutes deux au-dessus. */
const LABEL_GAP = 14;

/** Écart minimal entre cette étiquette et les extrémités, pour qu'elle reste dans la frise. */
const EDGE_GAP = 8;

/** Part de la frise (en %) sous laquelle les points « Aujourd'hui » (22 px) et jour J (16 px) se recouvriraient sur 358 px (mobile). */
const MERGE_GAP = 6;

const DAY_MS = 86_400_000;

function parseDay(date: string): number | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);

    return match === null
        ? null
        : Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])) /
              DAY_MS;
}

function formatDay(day: number): string {
    return new Date(day * DAY_MS).toISOString().slice(0, 10);
}

function stateOf(day: number, today: number): MilestoneState {
    if (day === today) {
        return 'today';
    }

    return day < today ? 'past' : 'upcoming';
}

/** Null sans date, une fois le mariage passé, ou si le mariage a été créé le jour J ou après. */
export function buildTimeline(
    createdOn: string | null,
    date: string | null,
    today: Date,
): Timeline | null {
    const start = createdOn === null ? null : parseDay(createdOn);
    const end = date === null ? null : parseDay(date);

    if (start === null || end === null || end <= start) {
        return null;
    }

    const now =
        Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()) /
        DAY_MS;

    if (now > end) {
        return null;
    }

    const clamped = Math.max(now, start);
    const position = (day: number) => ((day - start) / (end - start)) * 100;
    const todayPosition = position(clamped);
    const lastMonth = end - LAST_MONTH_DAYS;
    const fits = (value: number) =>
        Math.abs(value - todayPosition) >= LABEL_GAP &&
        value >= EDGE_GAP &&
        100 - value >= EDGE_GAP;

    const milestones: Milestone[] = [];

    if (clamped > start) {
        milestones.push({
            key: 'start',
            date: formatDay(start),
            position: 0,
            state: 'past',
            showLabel: true,
        });
    }

    if (lastMonth > start && lastMonth < end) {
        milestones.push({
            key: 'lastMonth',
            date: formatDay(lastMonth),
            position: position(lastMonth),
            state: stateOf(lastMonth, clamped),
            showLabel: lastMonth >= clamped && fits(position(lastMonth)),
        });
    }

    if (clamped < end) {
        milestones.push({
            key: 'today',
            date: formatDay(clamped),
            position: todayPosition,
            state: 'today',
            showLabel: true,
            merged: 100 - todayPosition < MERGE_GAP,
        });
    }

    milestones.push({
        key: 'wedding',
        date: formatDay(end),
        position: 100,
        state: stateOf(end, clamped),
        showLabel: true,
    });

    milestones.sort((a, b) => a.position - b.position);

    return { milestones, progress: Math.floor(todayPosition) };
}

/** Le prochain jalon réel (dernier mois, puis jour J), ou null sans frise. */
export function nextMilestone(timeline: Timeline | null): Milestone | null {
    return (
        timeline?.milestones.find(
            (milestone) =>
                milestone.state === 'upcoming' &&
                (milestone.key === 'lastMonth' || milestone.key === 'wedding'),
        ) ?? null
    );
}
