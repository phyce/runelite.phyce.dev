import { describe, expect, it } from 'vitest';
import { holdsEveryWord, searchWords } from '@/utils/wordMatch';

describe('splitting typed text into words', () => {
	it('lower-cases and drops blanks', () => {
		expect(searchWords('  Plugin   HISTORY ')).toEqual(['plugin', 'history']);
		expect(searchWords('')).toEqual([]);
		expect(searchWords(' \t ')).toEqual([]);
	});
});

describe('matching every word', () => {
	it('needs every word somewhere in the text, whatever the case', () => {
		expect(holdsEveryWord('Hourly install counts for one plugin', ['install', 'plugin'])).toBe(true);
		expect(holdsEveryWord('Hourly install counts for one plugin', ['install', 'tag'])).toBe(false);
		expect(holdsEveryWord('/Plugin/{name}/History', ['history'])).toBe(true);
	});

	it('matches anything with no words', () => {
		expect(holdsEveryWord('anything', [])).toBe(true);
	});
});
