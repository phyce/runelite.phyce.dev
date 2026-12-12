import type { DeveloperPeriod, TagPeriod } from '@/types';

export interface PeriodOption<Value extends string = string> {
	value: Value;
	label: string;
}

export type RankingPeriod = DeveloperPeriod & TagPeriod;

export const PLUGIN_PERIODS: readonly PeriodOption[] = [
	{ value: '24h', label: '24h' },
	{ value: '7d', label: '7d' },
	{ value: '30d', label: '30d' },
	{ value: '180d', label: '180d' },
	{ value: '1y', label: '1y' },
];

export const RANKING_PERIODS: readonly PeriodOption<RankingPeriod>[] = [
	{ value: 'day', label: 'Day' },
	{ value: 'week', label: 'Week' },
	{ value: 'month', label: 'Month' },
	{ value: 'year', label: 'Year' },
];

export const RANKING_PERIODS_WITH_ALL_TIME: readonly PeriodOption<RankingPeriod>[] = [...RANKING_PERIODS, { value: 'all', label: 'All time' }];

export const PERIOD_SETS = {
	plugins: PLUGIN_PERIODS,
	rankings: RANKING_PERIODS,
	rankingsWithAllTime: RANKING_PERIODS_WITH_ALL_TIME,
} satisfies Record<string, readonly PeriodOption[]>;

export type PeriodSet = keyof typeof PERIOD_SETS;

export const PERIOD_SET_NAMES = Object.keys(PERIOD_SETS) as PeriodSet[];
