import { describe, expect, it } from 'vitest';
import { prefetchMode } from '@/utils/prefetch';

const ORIGIN = 'https://runelite.phyce.net';
const ON_ABOUT = `${ORIGIN}/about`;

function modeOf(href: string, page = ON_ABOUT): string {
	return prefetchMode({ href }, page);
}

describe('prefetchMode on Rewind addresses: none', () => {
	it('never prefetches the page you are on', () => {
		expect(modeOf('#rewind-cards-title', `${ORIGIN}/rewind/2025`)).toBe('none');
	});

	it('never prefetches anything that is not a page', () => {
		expect(modeOf('/og/rewind/2025.png')).toBe('none');
		expect(modeOf('/og/rewind/2025/most-installed.png')).toBe('none');
		expect(modeOf('/rewind')).toBe('none');
	});
});

describe('prefetchMode on Rewind addresses: hover', () => {
	it('prefetches the cards and links of the home page on hover', () => {
		const home = `${ORIGIN}/`;
		expect(modeOf('/rewind/2025', home)).toBe('hover');
		expect(modeOf('/rewind/2025/03', home)).toBe('hover');
	});
});
