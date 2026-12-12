import type { ArchiveEntry, ArchiveFilter } from '@/types';
import { formatNumber } from '@/utils/formatting';
import { holdsEveryWord, searchWords } from '@/utils/wordMatch';

export const ALL_REASONS = 'all';
export const NOTABLE_REASON = 'notable';
export const GROUP_SEPARATOR = '.';

export function reasonOptions(filters: readonly ArchiveFilter[]): ArchiveFilter[] {
	return filters.filter((filter) => filter.key !== ALL_REASONS);
}

export function reasonsButtonText(selected: readonly string[], filters: readonly ArchiveFilter[]): string {
	if (selected.length === 0) {
		return 'All reasons';
	}

	if (selected.length === 1) {
		return filters.find((filter) => filter.key === selected[0])?.label ?? selected[0];
	}

	return `${formatNumber(selected.length)} reasons`;
}

export function searchReasons(options: readonly ArchiveFilter[], text: string): ArchiveFilter[] {
	const words = searchWords(text);

	return words.length === 0 ? [...options] : options.filter((option) => holdsEveryWord(option.label, words));
}

export function toggleReason(selected: readonly string[], key: string, filters: readonly ArchiveFilter[]): string[] {
	const chosen = new Set(selected);

	if (chosen.has(key)) {
		chosen.delete(key);
	} else {
		chosen.add(key);
	}

	return reasonOptions(filters)
		.map((filter) => filter.key)
		.filter((candidate) => chosen.has(candidate));
}

export function matchesReasons(entry: ArchiveEntry, selected: readonly string[]): boolean {
	if (selected.length === 0) {
		return true;
	}

	return selected.some((key) => (key === NOTABLE_REASON ? entry.story !== null : entry.group === key));
}

export function sameReasons(first: readonly string[], second: readonly string[]): boolean {
	return first.length === second.length && first.every((key, index) => key === second[index]);
}

export function showPluginsText(count: number): string {
	return count === 1 ? 'Show 1 plugin' : `Show ${formatNumber(count)} plugins`;
}
