import { describe, expect, it } from 'vitest';
import { PERIOD_CACHE_TAG, prefetchCacheTags, prefetchMode } from '@/utils/prefetch';

const ORIGIN = 'https://runelite.phyce.net';
const ON_ABOUT = `${ORIGIN}/about`;

function modeOf(href: string, page = ON_ABOUT, link: { target?: string | null; download?: boolean } = {}): string {
	return prefetchMode({ href, ...link }, page);
}

describe('prefetchMode: none', () => {
	it('never prefetches an address on another host', () => {
		expect(modeOf('https://runelite.net/plugin-hub/show/quest-helper')).toBe('none');
		expect(modeOf('https://api-runelite.phyce.net/plugin/quest-helper/history')).toBe('none');
		expect(modeOf('mailto:someone@example.com')).toBe('none');
	});

	it('never prefetches a link that opens in another tab', () => {
		expect(modeOf('/plugin/quest-helper', ON_ABOUT, { target: '_blank' })).toBe('none');
		expect(modeOf('/tags', ON_ABOUT, { target: 'stats' })).toBe('none');
	});

	it('never prefetches the page you are on', () => {
		expect(modeOf('/about')).toBe('none');
		expect(modeOf('/tags', `${ORIGIN}/tags?sort=name`)).toBe('none');
		expect(modeOf('/tags/popular', `${ORIGIN}/tags/popular?period=week`)).toBe('none');
		expect(modeOf('#home-section-trending', `${ORIGIN}/`)).toBe('none');
	});

	it('never prefetches an address with a query string, so a prefetch cannot write the getParams cookie', () => {
		expect(modeOf('/plugins/top/absolute?period=30d', `${ORIGIN}/`)).toBe('none');
		expect(modeOf('/developers/popular?period=week', `${ORIGIN}/`)).toBe('none');
		expect(modeOf('/plugin/quest-helper?range=year')).toBe('none');
	});

	it('never prefetches /random, which redirects to a different plugin each time', () => {
		expect(modeOf('/random')).toBe('none');
		expect(modeOf(`${ORIGIN}/random`)).toBe('none');
	});

	it('never prefetches anything that is not a page', () => {
		expect(modeOf('/og/quest-helper.png')).toBe('none');
		expect(modeOf('/sitemap.xml')).toBe('none');
		expect(modeOf('/api/openapi.json', `${ORIGIN}/api`, { download: true })).toBe('none');
		expect(modeOf('/api/openapi.json', `${ORIGIN}/api`)).toBe('none');
		expect(modeOf('/build/assets/app.js')).toBe('none');
		expect(modeOf('/quest-helper')).toBe('none');
	});

	it('never prefetches the old top addresses, which redirect permanently to the plugin pages', () => {
		for (const href of ['/top', '/top/absolute', '/top/relative']) {
			expect(modeOf(href), href).toBe('none');
		}
	});

	it('never prefetches an address that cannot be parsed', () => {
		expect(modeOf('http://')).toBe('none');
		expect(modeOf('https://[runelite')).toBe('none');
		expect(modeOf('//exa mple.com/plugins')).toBe('none');
		expect(modeOf('https://runelite.phyce.net:99999/plugins')).toBe('none');
		expect(prefetchMode({ href: '/tags' }, 'not an address')).toBe('none');
	});
});

describe('prefetchMode: click', () => {
	it('prefetches the heavy pages only on a press', () => {
		expect(modeOf('/plugins')).toBe('click');
		expect(modeOf('/plugins/top/absolute')).toBe('click');
		expect(modeOf('/plugins/top/relative')).toBe('click');
		expect(modeOf(`${ORIGIN}/plugins`, `${ORIGIN}/plugin/quest-helper`)).toBe('click');
		expect(modeOf('/plugins#top', `${ORIGIN}/`)).toBe('click');
	});
});

describe('prefetchMode: hover', () => {
	it('prefetches the shell links on hover', () => {
		for (const href of ['/', '/plugins/top', '/developers', '/tags', '/history', '/archive', '/api', '/stats']) {
			expect(modeOf(href), href).toBe('hover');
		}
		expect(modeOf('/about', `${ORIGIN}/`)).toBe('hover');
	});

	it('prefetches the section tabs on hover', () => {
		for (const href of ['/developers/top', '/developers/popular', '/developers/growing', '/tags/cloud', '/tags/top', '/tags/popular', '/tags/growing']) {
			expect(modeOf(href), href).toBe('hover');
		}
	});

	it('prefetches the row links of every list and table on hover', () => {
		expect(modeOf('/plugin/quest-helper', `${ORIGIN}/plugins`)).toBe('hover');
		expect(modeOf('/plugin/quest-helper', `${ORIGIN}/plugins/top/absolute`)).toBe('hover');
		expect(modeOf('/developers/zoinkwiz', `${ORIGIN}/developers`)).toBe('hover');
		expect(modeOf('/tag/overlay', `${ORIGIN}/tags`)).toBe('hover');
		expect(modeOf('/plugin/quest-helper', `${ORIGIN}/plugins/top`, { target: '_self' })).toBe('hover');
	});

	it('prefetches the header search results on hover', () => {
		expect(modeOf(`${ORIGIN}/plugin/quest-helper`, `${ORIGIN}/tag/overlay`)).toBe('hover');
	});

	it('prefetches the cards and links of the home page on hover', () => {
		const home = `${ORIGIN}/`;
		expect(modeOf('/plugin/quest-helper', home)).toBe('hover');
		expect(modeOf('/developers/zoinkwiz', home)).toBe('hover');
		expect(modeOf('/stats', home)).toBe('hover');
	});
});

describe('prefetchCacheTags', () => {
	it('tags the six period pages with the period tag', () => {
		for (const href of ['/plugins/top/absolute', '/plugins/top/relative', '/developers/popular', '/developers/growing', '/tags/popular', '/tags/growing']) {
			expect(prefetchCacheTags(href, ON_ABOUT), href).toEqual([PERIOD_CACHE_TAG]);
		}
		expect(PERIOD_CACHE_TAG).toBe('period');
	});

	it('leaves every other page untagged', () => {
		for (const href of ['/', '/plugins', '/plugins/top', '/developers', '/developers/top', '/tags', '/tags/top', '/plugin/quest-helper', '/developers/zoinkwiz']) {
			expect(prefetchCacheTags(href, ON_ABOUT), href).toEqual([]);
		}
	});
});
