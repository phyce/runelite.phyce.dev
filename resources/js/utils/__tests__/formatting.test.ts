import { describe, expect, it } from 'vitest';
import { formatPluginAllTimeHigh, formatPluginInstalls, isNewAllTimeHigh, isNewPlugin } from '@/utils/formatting';

const SERVER_TIME = '2026-12-15T12:00:00Z';

describe('a new plugin in place of its install count', () => {
	it('shows New at 0 installs six days and 23 hours after release', () => {
		const plugin = { current_installs: 0, created_on: '2026-12-08T13:00:00Z' };

		expect(formatPluginInstalls(plugin, SERVER_TIME)).toBe('New');
		expect(isNewPlugin(plugin, SERVER_TIME)).toBe(true);
	});

	it('shows 0 at 0 installs exactly seven days after release', () => {
		const plugin = { current_installs: 0, created_on: '2026-12-08T12:00:00Z' };

		expect(formatPluginInstalls(plugin, SERVER_TIME)).toBe('0');
		expect(isNewPlugin(plugin, SERVER_TIME)).toBe(false);
	});

	it('shows 0 at 0 installs when the release date is unknown', () => {
		const plugin = { current_installs: 0, created_on: null };

		expect(formatPluginInstalls(plugin, SERVER_TIME)).toBe('0');
		expect(isNewPlugin(plugin, SERVER_TIME)).toBe(false);
	});

	it('shows the number at 1 install one day after release', () => {
		const plugin = { current_installs: 1, created_on: '2026-12-14T12:00:00Z' };

		expect(formatPluginInstalls(plugin, SERVER_TIME)).toBe('1');
		expect(isNewPlugin(plugin, SERVER_TIME)).toBe(false);
	});

	it('shows 0 for a removed plugin at 0 installs one day after release', () => {
		const removedWithReason = { current_installs: 0, created_on: '2026-12-14T12:00:00Z', removal_reason: 'unmaintained' };
		const removedWithGroup = { current_installs: 0, created_on: '2026-12-14T12:00:00Z', removal_group: 'unmaintained' };
		const removedWithoutReason = { current_installs: 0, created_on: '2026-12-14T12:00:00Z', removal_reason: null };

		expect(formatPluginInstalls(removedWithReason, SERVER_TIME)).toBe('0');
		expect(formatPluginInstalls(removedWithGroup, SERVER_TIME)).toBe('0');
		expect(formatPluginInstalls(removedWithoutReason, SERVER_TIME)).toBe('0');
		expect(isNewPlugin(removedWithReason, SERVER_TIME)).toBe(false);
	});
});

describe('a new plugin in place of its all-time high', () => {
	it('shows New for a new plugin with an all-time high of 0', () => {
		const plugin = { current_installs: 0, all_time_high: 0, created_on: '2026-12-14T12:00:00Z' };

		expect(formatPluginAllTimeHigh(plugin, SERVER_TIME)).toBe('New');
		expect(isNewAllTimeHigh(plugin, SERVER_TIME)).toBe(true);
	});

	it('shows the number for a new plugin at 0 installs with an all-time high above 0', () => {
		const plugin = { current_installs: 0, all_time_high: 1234, created_on: '2026-12-14T12:00:00Z' };

		expect(formatPluginAllTimeHigh(plugin, SERVER_TIME)).toBe('1,234');
		expect(isNewAllTimeHigh(plugin, SERVER_TIME)).toBe(false);
		expect(formatPluginInstalls(plugin, SERVER_TIME)).toBe('New');
	});

	it('shows 0 for a plugin older than seven days with an all-time high of 0', () => {
		const plugin = { current_installs: 0, all_time_high: 0, created_on: '2026-12-08T11:00:00Z' };

		expect(formatPluginAllTimeHigh(plugin, SERVER_TIME)).toBe('0');
		expect(isNewAllTimeHigh(plugin, SERVER_TIME)).toBe(false);
	});

	it('shows 0 for a removed plugin with an all-time high of 0', () => {
		const removedWithReason = { current_installs: 0, all_time_high: 0, created_on: '2026-12-14T12:00:00Z', removal_reason: 'unmaintained' };
		const removedWithGroup = { current_installs: 0, all_time_high: 0, created_on: '2026-12-14T12:00:00Z', removal_group: 'unmaintained' };
		const removedWithoutReason = { current_installs: 0, all_time_high: 0, created_on: '2026-12-14T12:00:00Z', removal_reason: null };

		expect(formatPluginAllTimeHigh(removedWithReason, SERVER_TIME)).toBe('0');
		expect(formatPluginAllTimeHigh(removedWithGroup, SERVER_TIME)).toBe('0');
		expect(formatPluginAllTimeHigh(removedWithoutReason, SERVER_TIME)).toBe('0');
		expect(isNewAllTimeHigh(removedWithReason, SERVER_TIME)).toBe(false);
	});
});
