export interface HistoryMonthCount {
	month: string;
	releases: number;
	restored: number;
	removals: number;
	updates: number;
}

export interface HistoryPlugin {
	name: string;
	display: string;
	author: string | null;
}

export interface HistoryChange {
	before: number;
	after: number;
	changePercent: number | null;
}

export interface HistoryPlayersChange extends HistoryChange {
	weekly: boolean;
}

export interface HistoryGainer {
	name: string;
	display: string;
	gain: number;
	gainPercent: number | null;
}

export interface HistoryTagGainer {
	slug: string;
	label: string;
	gain: number;
	gainPercent: number | null;
}

export interface HistoryTypical {
	changePercent: number;
	grewPercent: number | null;
	plugins: number | null;
}

export interface HistoryTypicalLine {
	change: string;
	tone: 'up' | 'down' | 'flat';
	note: string | null;
}

export interface HistoryImpact {
	players: HistoryPlayersChange | null;
	installs: HistoryChange | null;
	typical: HistoryTypical | null;
	plugins: HistoryGainer[];
	tags: HistoryTagGainer[];
	windowDays: number | null;
}

export interface HistoryUpdate {
	key: string;
	heading: string;
	kind: string | null;
	title: string | null;
	url: string | null;
	summary: string | null;
	impact: HistoryImpact | null;
}

export interface HistoryDay {
	date: string;
	updates: HistoryUpdate[];
	releases: HistoryPlugin[];
	restored: HistoryPlugin[];
	removals: HistoryPlugin[];
}

const MONTH_NAMES = [
	'January',
	'February',
	'March',
	'April',
	'May',
	'June',
	'July',
	'August',
	'September',
	'October',
	'November',
	'December',
];

const MONTH_PATTERN = /^(\d{4})-(0[1-9]|1[0-2])$/;
const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;

function isRecord(value: unknown): value is Record<string, unknown> {
	return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function text(value: unknown): string | null {
	return typeof value === 'string' && value.trim() !== '' ? value.trim() : null;
}

function finite(value: unknown): number | null {
	return typeof value === 'number' && Number.isFinite(value) ? value : null;
}

export function isHistoryMonth(value: unknown): value is string {
	return typeof value === 'string' && MONTH_PATTERN.test(value);
}

function parsePlugin(value: unknown): HistoryPlugin | null {
	if (!isRecord(value)) {
		return null;
	}

	const name = text(value.name);

	return name === null ? null : { name, display: text(value.display) ?? name, author: text(value.author) };
}

function parseChange(value: unknown): HistoryChange | null {
	if (!isRecord(value)) {
		return null;
	}

	const before = finite(value.before);
	const after = finite(value.after);

	if (before === null || after === null) {
		return null;
	}

	return { before, after, changePercent: finite(value.change_pct) };
}

function parseTypical(value: unknown): HistoryTypical | null {
	if (!isRecord(value)) {
		return null;
	}

	const changePercent = finite(value.change_pct);

	if (changePercent === null) {
		return null;
	}

	const grewPercent = finite(value.grew_pct);
	const plugins = finite(value.plugins);

	return {
		changePercent,
		grewPercent: grewPercent !== null && grewPercent >= 0 && grewPercent <= 100 ? grewPercent : null,
		plugins: plugins !== null && plugins >= 0 ? Math.round(plugins) : null,
	};
}

export function typicalShare(grewPercent: number): number {
	if (grewPercent > 99 && grewPercent < 100) {
		return 99;
	}

	if (grewPercent > 0 && grewPercent < 1) {
		return 1;
	}

	return Math.round(grewPercent);
}

export function typicalLine(typical: HistoryTypical | null): HistoryTypicalLine | null {
	if (typical === null) {
		return null;
	}

	const rounded = Math.round(typical.changePercent * 10) / 10;

	return {
		change: rounded === 0 ? '0.0%' : `${rounded > 0 ? '+' : ''}${rounded.toFixed(1)}%`,
		tone: rounded > 0 ? 'up' : rounded < 0 ? 'down' : 'flat',
		note: typical.grewPercent === null ? null : `${typicalShare(typical.grewPercent)}% of plugins grew`,
	};
}

function parseGainer(value: unknown): HistoryGainer | null {
	const plugin = parsePlugin(value);
	const gain = isRecord(value) ? finite(value.gain) : null;

	if (plugin === null || gain === null || !isRecord(value)) {
		return null;
	}

	return { name: plugin.name, display: plugin.display, gain, gainPercent: finite(value.gain_pct) };
}

function parseTagGainer(value: unknown): HistoryTagGainer | null {
	if (!isRecord(value)) {
		return null;
	}

	const slug = text(value.slug);
	const gain = finite(value.gain);

	if (slug === null || gain === null) {
		return null;
	}

	return { slug, label: text(value.label) ?? slug, gain, gainPercent: finite(value.gain_pct) };
}

function list<Entry>(value: unknown, parse: (entry: unknown) => Entry | null): Entry[] {
	if (!Array.isArray(value)) {
		return [];
	}

	return value.map(parse).filter((entry): entry is Entry => entry !== null);
}

function parseImpact(value: unknown): HistoryImpact | null {
	if (!isRecord(value)) {
		return null;
	}

	const players = parseChange(value.players);
	const windowDays = finite(value.window_days);
	const impact: HistoryImpact = {
		players:
			players === null
				? null
				: { ...players, weekly: isRecord(value.players) && value.players.basis === 'week' },
		installs: parseChange(value.installs),
		typical: parseTypical(value.typical),
		plugins: list(value.plugins, parseGainer).slice(0, 5),
		tags: list(value.tags, parseTagGainer).slice(0, 3),
		windowDays: windowDays !== null && windowDays > 0 ? Math.round(windowDays) : null,
	};

	return impact.players || impact.typical || impact.plugins.length || impact.tags.length ? impact : null;
}

export function parseUpdate(value: unknown, index: number): HistoryUpdate | null {
	if (!isRecord(value)) {
		return null;
	}

	const label = text(value.label);
	const title = text(value.title);
	const heading = label ?? title;

	if (heading === null) {
		return null;
	}

	const url = text(value.url);

	return {
		key: text(value.slug) ?? `update-${index}`,
		heading,
		kind: text(value.kind),
		title: label === null ? null : title,
		url: url !== null && /^https?:\/\//i.test(url) ? url : null,
		summary: text(value.summary),
		impact: parseImpact(value.impact),
	};
}

function hasItems(day: HistoryDay): boolean {
	return day.updates.length + day.releases.length + day.restored.length + day.removals.length > 0;
}

export function parseHistoryDays(value: unknown, month: string): HistoryDay[] {
	if (!Array.isArray(value)) {
		return [];
	}

	const days = new Map<string, HistoryDay>();

	for (const entry of value) {
		const date = isRecord(entry) ? text(entry.date) : null;

		if (date === null || !DATE_PATTERN.test(date) || !date.startsWith(`${month}-`) || days.has(date) || !isRecord(entry)) {
			continue;
		}

		const day: HistoryDay = {
			date,
			updates: Array.isArray(entry.updates)
				? entry.updates.map(parseUpdate).filter((update): update is HistoryUpdate => update !== null)
				: [],
			releases: list(entry.releases, parsePlugin),
			restored: list(entry.restored, parsePlugin),
			removals: list(entry.removals, parsePlugin),
		};

		if (hasItems(day)) {
			days.set(date, day);
		}
	}

	return [...days.values()].sort((left, right) => (left.date < right.date ? 1 : left.date > right.date ? -1 : 0));
}

export function parseHistoryMonth(payload: unknown, month: string): HistoryDay[] | null {
	if (!isRecord(payload) || payload.success !== true || !isRecord(payload.data)) {
		return null;
	}

	return parseHistoryDays(payload.data.days, month);
}

export function monthTitle(month: string): string {
	const match = MONTH_PATTERN.exec(month);

	return match ? `${MONTH_NAMES[Number(match[2]) - 1]} ${match[1]}` : month;
}

export function dayTitle(date: string, withYear = false): string {
	const match = DATE_PATTERN.exec(date);

	if (!match) {
		return date;
	}

	const label = `${Number(match[3])} ${MONTH_NAMES[Number(match[2]) - 1] ?? ''}`;

	return withYear ? `${label} ${match[1]}` : label;
}

export function pluralise(count: number, singular: string, plural = `${singular}s`): string {
	return count === 1 ? singular : plural;
}

export function joinWords(words: readonly string[]): string {
	if (words.length <= 1) {
		return words.join('');
	}

	return `${words.slice(0, -1).join(', ')} and ${words[words.length - 1]}`;
}
