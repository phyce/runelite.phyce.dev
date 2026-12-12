import type { PluginHistoryEntry, PluginHistoryName, PluginHistoryType } from '@/types';
import { formatDate } from '@/utils/formatting';

export interface HistoryLineText {
	kind: 'text';
	text: string;
}

export interface HistoryLineName {
	kind: 'name';
	name: string;
	label: string;
	note: string | null;
	linked: boolean;
}

export type HistoryLinePart = HistoryLineText | HistoryLineName;

export interface HistoryLine {
	key: string;
	type: PluginHistoryType;
	date: string;
	dateText: string;
	parts: HistoryLinePart[];
	reason: string | null;
}

export interface HistoryPlugin {
	name: string;
	display?: string | null;
}

interface PageName {
	name: string;
	display: string;
}

function text(value: string): HistoryLineText {
	return { kind: 'text', text: value };
}

function cleanDisplay(display: string | null | undefined): string {
	return (display ?? '').trim();
}

function hasName(entryName: PluginHistoryName | null | undefined): entryName is PluginHistoryName {
	return typeof entryName?.name === 'string' && entryName.name !== '';
}

function isLinked(entryName: PluginHistoryName, page: PageName): boolean {
	return entryName.linked === true && entryName.name !== page.name;
}

function renamedPart(entryName: PluginHistoryName, page: PageName): HistoryLineName {
	const display = cleanDisplay(entryName.display);
	const showDisplay = display !== '' && display !== entryName.name && display !== page.display;

	return {
		kind: 'name',
		name: entryName.name,
		label: entryName.name,
		note: showDisplay ? display : null,
		linked: isLinked(entryName, page),
	};
}

function otherPluginPart(entryName: PluginHistoryName, page: PageName): HistoryLineName {
	const label = cleanDisplay(entryName.display) || entryName.name;

	return {
		kind: 'name',
		name: entryName.name,
		label,
		note: label === entryName.name ? null : entryName.name,
		linked: isLinked(entryName, page),
	};
}

function releaseParts(entry: PluginHistoryEntry, page: PageName): HistoryLinePart[] {
	const earlier = entry.renamed_from;

	if (!hasName(earlier) || earlier.name === page.name) {
		return [text('Released on the Plugin Hub')];
	}

	return [text('Released on the Plugin Hub, renamed from '), renamedPart(earlier, page)];
}

function renameParts(entry: PluginHistoryEntry, page: PageName): HistoryLinePart[] | null {
	const { from, to } = entry;

	if (!hasName(from) || !hasName(to)) {
		return null;
	}
	if (to.name === page.name) {
		return [text('Renamed from '), renamedPart(from, page)];
	}
	if (from.name === page.name) {
		return [text('Renamed to '), renamedPart(to, page)];
	}

	return null;
}

function replaceParts(entry: PluginHistoryEntry, page: PageName): HistoryLinePart[] | null {
	const { from, to } = entry;

	if (!hasName(from) || !hasName(to)) {
		return null;
	}
	if (from.name === page.name) {
		return [text('Replaced by '), otherPluginPart(to, page)];
	}
	if (to.name === page.name) {
		return [text('Replaced '), otherPluginPart(from, page)];
	}

	return null;
}

function lineParts(entry: PluginHistoryEntry, page: PageName): HistoryLinePart[] | null {
	switch (entry.type) {
		case 'released':
			return releaseParts(entry, page);
		case 'removed':
			return [text('Removed from the Plugin Hub')];
		case 'restored':
			return [text('Back on the Plugin Hub')];
		case 'renamed':
			return renameParts(entry, page);
		case 'replaced':
			return replaceParts(entry, page);
		default:
			return null;
	}
}

function isPlainRelease(line: HistoryLine): boolean {
	return line.type === 'released' && line.parts.every((part) => part.kind === 'text');
}

export function pluginHistoryLines(plugin: HistoryPlugin, history: readonly PluginHistoryEntry[] | null | undefined): HistoryLine[] {
	const page: PageName = { name: plugin.name, display: cleanDisplay(plugin.display) || plugin.name };

	const lines = (history ?? []).flatMap((entry, index): HistoryLine[] => {
		const parts = lineParts(entry, page);

		if (parts === null) {
			return [];
		}

		const reason = entry.type === 'removed' ? (entry.reason ?? '').trim() : '';

		return [
			{
				key: `${index}-${entry.type}-${entry.date}`,
				type: entry.type,
				date: entry.date,
				dateText: formatDate(entry.date, 'UTC'),
				parts,
				reason: reason === '' ? null : reason,
			},
		];
	});

	return lines.some((line) => !isPlainRelease(line)) ? lines : [];
}
