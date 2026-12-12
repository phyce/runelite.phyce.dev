import { describe, expect, it } from 'vitest';
import type { PluginHistoryEntry, PluginHistoryName } from '@/types';
import { pluginHistoryLines } from '@/utils/pluginHistory';
import type { HistoryLine, HistoryLinePart, HistoryPlugin } from '@/utils/pluginHistory';

function hubName(name: string, display: string, linked = true): PluginHistoryName {
	return { name, display, linked };
}

function renamed(date: string, from: PluginHistoryName, to: PluginHistoryName): PluginHistoryEntry {
	return { date, type: 'renamed', from, to };
}

function replaced(date: string, from: PluginHistoryName, to: PluginHistoryName): PluginHistoryEntry {
	return { date, type: 'replaced', from, to };
}

function partText(part: HistoryLinePart): string {
	if (part.kind === 'text') {
		return part.text;
	}

	return part.note ? `${part.label} [${part.note}]` : part.label;
}

function lineText(line: HistoryLine): string {
	return line.parts.map(partText).join('') + (line.reason ? ` | ${line.reason}` : '');
}

function namesOf(line: HistoryLine): Extract<HistoryLinePart, { kind: 'name' }>[] {
	return line.parts.filter((part): part is Extract<HistoryLinePart, { kind: 'name' }> => part.kind === 'name');
}

const questHelper: HistoryPlugin = { name: 'quest-helper', display: 'Quest Helper' };
const pvmTools: HistoryPlugin = { name: 'pvm-tools', display: 'PvM Toolkit' };
const prayerTimeInfobox: HistoryPlugin = { name: 'prayer-time-infobox', display: 'PvM Toolkit' };
const combatLab: HistoryPlugin = { name: 'combat-lab', display: 'Combat Lab' };

const prayerTimeName = hubName('prayer-time-infobox', 'PvM Toolkit');
const pvmToolsName = hubName('pvm-tools', 'PvM Toolkit');
const combatLabName = hubName('combat-lab', 'Combat Lab');

describe('the wording of each history line', () => {
	it('words a release, a removal with its reason and a return', () => {
		const lines = pluginHistoryLines(questHelper, [
			{ date: '2020-01-01', type: 'released' },
			{ date: '2022-07-13', type: 'removed', reason: 'broke' },
			{ date: '2022-08-01', type: 'restored' },
		]);

		expect(lines.map(lineText)).toEqual(['Released on the Plugin Hub', 'Removed from the Plugin Hub | broke', 'Back on the Plugin Hub']);
	});

	it('leaves the reason out when a removal has none or only blanks', () => {
		const lines = pluginHistoryLines(questHelper, [
			{ date: '2022-07-13', type: 'removed' },
			{ date: '2022-07-14', type: 'restored' },
			{ date: '2022-07-15', type: 'removed', reason: '   ' },
		]);

		expect(lines.map((line) => line.reason)).toEqual([null, null, null]);
		expect(lines.map(lineText)).toEqual(['Removed from the Plugin Hub', 'Back on the Plugin Hub', 'Removed from the Plugin Hub']);
	});

	it('trims a reason', () => {
		const [line] = pluginHistoryLines(questHelper, [{ date: '2022-07-13', type: 'removed', reason: '  broke  ' }]);

		expect(line.reason).toBe('broke');
	});

	it('formats the day like the removal notice, the same in every time zone', () => {
		const lines = pluginHistoryLines(questHelper, [
			{ date: '2026-07-26', type: 'removed' },
			{ date: '2026-01-01', type: 'restored' },
		]);

		expect(lines.map((line) => [line.date, line.dateText])).toEqual([
			['2026-07-26', '26 July 2026'],
			['2026-01-01', '1 January 2026'],
		]);
	});
});

describe('a release under a new name', () => {
	it('says which name it was renamed from, by its hub name', () => {
		const lines = pluginHistoryLines(pvmTools, [{ date: '2026-07-29', type: 'released', renamed_from: prayerTimeName }]);

		expect(lines.map(lineText)).toEqual(['Released on the Plugin Hub, renamed from prayer-time-infobox']);
		expect(namesOf(lines[0])).toEqual([{ kind: 'name', name: 'prayer-time-infobox', label: 'prayer-time-infobox', note: null, linked: true }]);
	});

	it('adds the old display name when it differs from this plugin display name', () => {
		const lines = pluginHistoryLines({ name: 'dekvall-bronzeman-mode', display: 'Bronzeman Mode' }, [
			{ date: '2021-01-01', type: 'released', renamed_from: hubName('bronzeman', 'Bronzeman', false) },
			{ date: '2021-02-01', type: 'released', renamed_from: hubName('bronzeman-mode', 'Bronzeman Mode', false) },
		]);

		expect(lines.map(lineText)).toEqual([
			'Released on the Plugin Hub, renamed from bronzeman [Bronzeman]',
			'Released on the Plugin Hub, renamed from bronzeman-mode',
		]);
		expect(lines.flatMap(namesOf).map((name) => name.linked)).toEqual([false, false]);
	});

	it('is a plain release when the old name is missing, empty or this plugin', () => {
		const lines = pluginHistoryLines(pvmTools, [
			{ date: '2026-07-29', type: 'released', renamed_from: hubName('', 'Nothing') },
			{ date: '2026-07-30', type: 'released', renamed_from: pvmToolsName },
			{ date: '2026-07-31', type: 'released', renamed_from: null as unknown as PluginHistoryName },
			{ date: '2026-08-01', type: 'removed' },
		]);

		expect(lines.map(lineText)).toEqual([
			'Released on the Plugin Hub',
			'Released on the Plugin Hub',
			'Released on the Plugin Hub',
			'Removed from the Plugin Hub',
		]);
	});
});

describe('a rename seen from each side', () => {
	it('says renamed from when this plugin is the new name', () => {
		const lines = pluginHistoryLines(pvmTools, [renamed('2026-07-29', prayerTimeName, pvmToolsName)]);

		expect(lines.map(lineText)).toEqual(['Renamed from prayer-time-infobox']);
	});

	it('says renamed to when this plugin is the old name', () => {
		const lines = pluginHistoryLines(prayerTimeInfobox, [renamed('2026-07-29', prayerTimeName, pvmToolsName)]);

		expect(lines.map(lineText)).toEqual(['Renamed to pvm-tools']);
	});

	it('compares with the hub name when this plugin has no display name', () => {
		const lines = pluginHistoryLines({ name: 'pvm-tools', display: '' }, [renamed('2026-07-29', hubName('old-tools', 'pvm-tools'), pvmToolsName)]);

		expect(lines.map(lineText)).toEqual(['Renamed from old-tools']);
	});

	it('leaves out a rename between two other plugins', () => {
		const lines = pluginHistoryLines(pvmTools, [
			renamed('2026-07-26', prayerTimeName, combatLabName),
			{ date: '2026-07-28', type: 'removed' },
		]);

		expect(lines.map(lineText)).toEqual(['Removed from the Plugin Hub']);
	});

	it('keeps the order it was given, oldest first as sent', () => {
		const lines = pluginHistoryLines(pvmTools, [
			renamed('2026-07-26', prayerTimeName, combatLabName),
			{ date: '2026-07-29', type: 'released' },
			renamed('2026-07-29', combatLabName, pvmToolsName),
			{ date: '2022-07-13', type: 'removed', reason: 'broke' },
			{ date: '2022-07-13', type: 'restored' },
		]);

		expect(lines.map((line) => `${line.date} ${lineText(line)}`)).toEqual([
			'2026-07-29 Released on the Plugin Hub',
			'2026-07-29 Renamed from combat-lab [Combat Lab]',
			'2022-07-13 Removed from the Plugin Hub | broke',
			'2022-07-13 Back on the Plugin Hub',
		]);
		expect(new Set(lines.map((line) => line.key)).size).toBe(lines.length);
	});
});

describe('how a renamed name is shown', () => {
	it('shows the hub name with the display name after it when that differs from this plugin display name', () => {
		const [line] = pluginHistoryLines(pvmTools, [renamed('2026-07-29', combatLabName, pvmToolsName)]);

		expect(namesOf(line)).toEqual([{ kind: 'name', name: 'combat-lab', label: 'combat-lab', note: 'Combat Lab', linked: true }]);
		expect(lineText(line)).toBe('Renamed from combat-lab [Combat Lab]');
	});

	it('leaves the display name out when it is this plugin display name', () => {
		const [line] = pluginHistoryLines(pvmTools, [renamed('2026-07-26', prayerTimeName, pvmToolsName)]);

		expect(namesOf(line)).toEqual([{ kind: 'name', name: 'prayer-time-infobox', label: 'prayer-time-infobox', note: null, linked: true }]);
	});

	it('shows the name once when the display name is the same text', () => {
		const [line] = pluginHistoryLines(pvmTools, [renamed('2026-07-26', hubName('timeline', 'timeline'), pvmToolsName)]);

		expect(namesOf(line)).toEqual([{ kind: 'name', name: 'timeline', label: 'timeline', note: null, linked: true }]);
		expect(lineText(line)).toBe('Renamed from timeline');
	});

	it('shows the hub name once when there is no display name', () => {
		const [line] = pluginHistoryLines(pvmTools, [renamed('2026-07-26', hubName('timeline', '  '), pvmToolsName)]);

		expect(lineText(line)).toBe('Renamed from timeline');
		expect(namesOf(line)[0].note).toBeNull();
	});

	it('treats a different case as different text', () => {
		const lines = pluginHistoryLines(pvmTools, [
			renamed('2026-07-26', hubName('timeline', 'Timeline'), pvmToolsName),
			renamed('2026-07-27', hubName('pvm-toolkit', 'PvM toolkit'), pvmToolsName),
		]);

		expect(lines.map(lineText)).toEqual(['Renamed from timeline [Timeline]', 'Renamed from pvm-toolkit [PvM toolkit]']);
	});
});

describe('a plugin replaced by another', () => {
	it('says replaced by on the older plugin, display name first and hub name after', () => {
		const lines = pluginHistoryLines({ name: 'log-master', display: '[DEPRECATED] Collection Log Master' }, [
			replaced('2025-03-01', hubName('log-master', '[DEPRECATED] Collection Log Master'), hubName('collection-log-master', 'Collection Log Master')),
		]);

		expect(lines.map(lineText)).toEqual(['Replaced by Collection Log Master [collection-log-master]']);
		expect(namesOf(lines[0])).toEqual([
			{ kind: 'name', name: 'collection-log-master', label: 'Collection Log Master', note: 'collection-log-master', linked: true },
		]);
	});

	it('says replaced on the newer plugin', () => {
		const lines = pluginHistoryLines({ name: 'collection-log-master', display: 'Collection Log Master' }, [
			replaced('2025-03-01', hubName('log-master', '[DEPRECATED] Collection Log Master'), hubName('collection-log-master', 'Collection Log Master')),
		]);

		expect(lines.map(lineText)).toEqual(['Replaced [DEPRECATED] Collection Log Master [log-master]']);
	});

	it('shows the hub name once when there is no other display name, and keeps the note even when the display names match', () => {
		const lines = pluginHistoryLines(pvmTools, [
			replaced('2026-07-29', hubName('pvm-tools', 'PvM Toolkit'), hubName('pvm-suite', '')),
			replaced('2026-07-30', hubName('pvm-toolkit', 'PvM Toolkit'), hubName('pvm-tools', 'PvM Toolkit')),
		]);

		expect(lines.map(lineText)).toEqual(['Replaced by pvm-suite', 'Replaced PvM Toolkit [pvm-toolkit]']);
	});

	it('leaves out a replacement between two other plugins', () => {
		const lines = pluginHistoryLines(combatLab, [replaced('2026-07-29', prayerTimeName, pvmToolsName), { date: '2026-07-01', type: 'released' }]);

		expect(lines).toEqual([]);
	});
});

describe('when the section shows', () => {
	it('shows nothing for a plugin with only its release', () => {
		expect(pluginHistoryLines(questHelper, [{ date: '2020-01-01', type: 'released' }])).toEqual([]);
	});

	it('shows nothing for an empty or missing history', () => {
		expect(pluginHistoryLines(questHelper, [])).toEqual([]);
		expect(pluginHistoryLines(questHelper, undefined)).toEqual([]);
		expect(pluginHistoryLines(questHelper, null)).toEqual([]);
	});

	it('shows a release under a new name on its own', () => {
		const lines = pluginHistoryLines(pvmTools, [{ date: '2026-07-29', type: 'released', renamed_from: prayerTimeName }]);

		expect(lines).toHaveLength(1);
	});

	it.each([
		['a rename', renamed('2024-01-01', hubName('old-helper', 'Old Helper'), hubName('quest-helper', 'Quest Helper'))],
		['a replacement', replaced('2024-01-01', hubName('old-helper', 'Old Helper'), hubName('quest-helper', 'Quest Helper'))],
		['a removal', { date: '2024-01-01', type: 'removed' } as PluginHistoryEntry],
		['a return', { date: '2024-01-01', type: 'restored' } as PluginHistoryEntry],
	])('shows every line, the release included, once there is %s', (_label, entry) => {
		const lines = pluginHistoryLines(questHelper, [{ date: '2020-01-01', type: 'released' }, entry]);

		expect(lines).toHaveLength(2);
		expect(lineText(lines[0])).toBe('Released on the Plugin Hub');
	});

	it('shows a single removal without any release', () => {
		expect(pluginHistoryLines(questHelper, [{ date: '2024-01-01', type: 'removed' }])).toHaveLength(1);
	});
});

describe('which names link to a plugin page', () => {
	it('links a name that has a page and is not this plugin', () => {
		const lines = pluginHistoryLines(combatLab, [renamed('2026-07-29', combatLabName, pvmToolsName), replaced('2026-07-30', prayerTimeName, combatLabName)]);

		expect(lines.flatMap(namesOf).map((name) => [name.name, name.linked])).toEqual([
			['pvm-tools', true],
			['prayer-time-infobox', true],
		]);
	});

	it('does not link a name without a page of its own', () => {
		const lines = pluginHistoryLines(pvmTools, [
			renamed('2026-07-26', hubName('prayer-time-infobox', 'PvM Toolkit', false), pvmToolsName),
			replaced('2026-07-27', pvmToolsName, hubName('pvm-suite', 'PvM Suite', false)),
		]);

		expect(lines.flatMap(namesOf).map((name) => [name.name, name.linked])).toEqual([
			['prayer-time-infobox', false],
			['pvm-suite', false],
		]);
	});

	it('never links the page to itself, even when it is marked linked', () => {
		const [line] = pluginHistoryLines(pvmTools, [renamed('2026-07-26', pvmToolsName, pvmToolsName)]);

		expect(namesOf(line).every((name) => !name.linked)).toBe(true);
	});
});

describe('entries the page cannot word', () => {
	it('skips a rename or replacement without both names and an unknown type', () => {
		const lines = pluginHistoryLines(pvmTools, [
			{ date: '2026-07-26', type: 'renamed', to: pvmToolsName },
			{ date: '2026-07-26', type: 'replaced', from: pvmToolsName },
			{ date: '2026-07-27', type: 'moved' } as unknown as PluginHistoryEntry,
			{ date: '2026-07-28', type: 'removed' },
		]);

		expect(lines.map(lineText)).toEqual(['Removed from the Plugin Hub']);
	});

	it('shows no section when nothing but the release can be worded', () => {
		const lines = pluginHistoryLines(pvmTools, [
			{ date: '2026-07-26', type: 'released' },
			{ date: '2026-07-27', type: 'renamed', from: hubName('old', 'Old') },
		]);

		expect(lines).toEqual([]);
	});
});

describe('the history the api sends today', () => {
	const pvmToolsToday: PluginHistoryEntry[] = [
		renamed('2026-07-26', prayerTimeName, combatLabName),
		{ date: '2026-07-29', type: 'released' },
		renamed('2026-07-29', combatLabName, pvmToolsName),
	];

	it('reads sensibly on each page of the old chain', () => {
		expect(pluginHistoryLines(pvmTools, pvmToolsToday).map(lineText)).toEqual(['Released on the Plugin Hub', 'Renamed from combat-lab [Combat Lab]']);
		expect(pluginHistoryLines(prayerTimeInfobox, [renamed('2026-07-26', prayerTimeName, combatLabName)]).map(lineText)).toEqual([
			'Renamed to combat-lab [Combat Lab]',
		]);
		expect(pluginHistoryLines(combatLab, pvmToolsToday).map(lineText)).toEqual([
			'Renamed from prayer-time-infobox [PvM Toolkit]',
			'Released on the Plugin Hub',
			'Renamed to pvm-tools [PvM Toolkit]',
		]);
	});
});
