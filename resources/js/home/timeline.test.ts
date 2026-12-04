import { describe, expect, it } from 'vite-plus/test';
import { buildTimeline, nextMilestone } from './timeline';

const day = (y: number, m: number, d: number) => new Date(y, m - 1, d);

describe('buildTimeline', () => {
    it('places today between the creation day and the wedding day', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 3, 10),
        );

        expect(timeline?.milestones.map((m) => m.key)).toEqual([
            'start',
            'today',
            'lastMonth',
            'wedding',
        ]);
        expect(timeline?.milestones[0]).toMatchObject({
            position: 0,
            state: 'past',
        });
        expect(timeline?.milestones[1].state).toBe('today');
        expect(timeline?.progress).toBe(Math.round((96 / 191) * 100));
        expect(timeline?.milestones.at(-1)).toMatchObject({
            key: 'wedding',
            position: 100,
            state: 'upcoming',
            date: '2027-06-13',
        });
    });

    it('puts the last month 30 days before the wedding', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2026, 12, 4),
        );
        const lastMonth = timeline?.milestones.find(
            (m) => m.key === 'lastMonth',
        );

        expect(lastMonth?.date).toBe('2027-05-14');
        expect(lastMonth?.state).toBe('upcoming');
    });

    it('marks the last month as past once it has started', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 5, 20),
        );

        expect(
            timeline?.milestones.find((m) => m.key === 'lastMonth')?.state,
        ).toBe('past');
    });

    it('drops the last month when it would fall before the start', () => {
        const timeline = buildTimeline(
            '2027-05-20',
            '2027-06-13',
            day(2027, 5, 21),
        );

        expect(timeline?.milestones.map((m) => m.key)).toEqual([
            'start',
            'today',
            'wedding',
        ]);
    });

    it('shows today instead of the start when the wedding was created today', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2026, 12, 4),
        );

        expect(timeline?.milestones.map((m) => m.key)).toEqual([
            'today',
            'lastMonth',
            'wedding',
        ]);
        expect(timeline?.progress).toBe(0);
    });

    it('marks the wedding day itself as today and has no separate today', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 6, 13),
        );

        expect(timeline?.milestones.map((m) => m.key)).toEqual([
            'start',
            'lastMonth',
            'wedding',
        ]);
        expect(timeline?.milestones.at(-1)?.state).toBe('today');
        expect(timeline?.progress).toBe(100);
    });

    it('has no timeline without a date, after the wedding, or when it starts after it', () => {
        expect(buildTimeline('2026-12-04', null, day(2026, 12, 4))).toBeNull();
        expect(
            buildTimeline('2026-12-04', '2027-06-13', day(2027, 6, 14)),
        ).toBeNull();
        expect(
            buildTimeline('2027-06-13', '2027-06-13', day(2027, 6, 1)),
        ).toBeNull();
        expect(
            buildTimeline('2027-07-01', '2027-06-13', day(2027, 6, 1)),
        ).toBeNull();
    });

    it('clamps today to the start when the clock is before the creation day', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2026, 12, 1),
        );

        expect(timeline?.progress).toBe(0);
    });

    it('labels a milestone only when it does not collide with today or the ends', () => {
        const near = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 5, 10),
        );
        const far = buildTimeline('2026-12-04', '2027-06-13', day(2027, 2, 1));
        const label = (key: string, timeline: typeof near) =>
            timeline?.milestones.find((m) => m.key === key)?.showLabel;

        expect(label('lastMonth', near)).toBe(false);
        expect(label('lastMonth', far)).toBe(true);
        expect(label('today', far)).toBe(true);
        expect(label('start', far)).toBe(true);
    });

    it('is not shifted by daylight saving time', () => {
        const timeline = buildTimeline(
            '2027-03-20',
            '2027-04-10',
            day(2027, 3, 29),
        );

        expect(timeline?.progress).toBe(Math.floor((9 / 21) * 100));
    });
});

describe('long preparations', () => {
    it('keeps the last month as an upcoming milestone after more than 375 days, without a label', () => {
        const timeline = buildTimeline(
            '2026-01-01',
            '2027-06-13',
            day(2026, 12, 4),
        );
        const lastMonth = timeline?.milestones.find(
            (m) => m.key === 'lastMonth',
        );

        expect(lastMonth).toMatchObject({
            date: '2027-05-14',
            state: 'upcoming',
            showLabel: false,
        });
        expect(nextMilestone(timeline)?.key).toBe('lastMonth');
    });
});

describe('the end of the preparation', () => {
    const FRISE_PX = 358; // frise d'un écran de 390 px
    const DOTS_PX = 11 + 8; // rayons des points « Aujourd'hui » et jour J

    const todayAt = (daysLeft: number) => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 6, 13 - daysLeft),
        );

        return timeline?.milestones.find((m) => m.key === 'today');
    };

    it.each([1, 7, 20])(
        'never lets the two dots overlap at 390 px, %i days before (merged or apart)',
        (daysLeft) => {
            const today = todayAt(daysLeft)!;
            const gap = ((100 - today.position) / 100) * FRISE_PX;

            expect(today.merged === true || gap > DOTS_PX).toBe(true);
        },
    );

    it('merges the day before the wedding and keeps the dots apart three weeks before', () => {
        expect(todayAt(1)?.merged).toBe(true);
        expect(todayAt(20)?.merged).toBe(false);
    });

    it('does not show a full gauge before the wedding day', () => {
        expect(
            buildTimeline('2026-12-04', '2027-06-13', day(2027, 6, 12))
                ?.progress,
        ).toBe(99);
    });
});

describe('nextMilestone', () => {
    it('is the first upcoming milestone, never the start or today', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 2, 1),
        );

        expect(nextMilestone(timeline)).toMatchObject({
            key: 'lastMonth',
            date: '2027-05-14',
        });
    });

    it('is the wedding when the last month has begun, and null without timeline', () => {
        const timeline = buildTimeline(
            '2026-12-04',
            '2027-06-13',
            day(2027, 5, 20),
        );

        expect(nextMilestone(timeline)?.key).toBe('wedding');
        expect(nextMilestone(null)).toBeNull();
    });
});
