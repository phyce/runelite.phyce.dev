import { describe, expect, it } from 'vitest';
import {
	grownRowLimit,
	nearListEnd,
	rowLimitShowing,
	SEARCH_ROW_STEP,
	searchListBottom,
	searchListHeight,
	searchListScrollRoom,
	searchListSeenHeight,
	searchPanelRoom,
} from '@/utils/searchPanel';
import type { SearchListEdges } from '@/utils/searchPanel';

function edges(panelTop: number, layoutHeight: number, viewportTop: number, viewportHeight: number, tabBarTop: number | null = null): SearchListEdges {
	return { panelTop, layoutHeight, viewportTop, viewportHeight, tabBarTop };
}

describe('the number of result rows shown', () => {
	it('starts at 50', () => {
		expect(SEARCH_ROW_STEP).toBe(50);
	});

	it('grows by 50 while there are more results', () => {
		expect(grownRowLimit(50, 2783)).toBe(100);
		expect(grownRowLimit(100, 2783)).toBe(150);
		expect(grownRowLimit(50, 51)).toBe(100);
	});

	it('stays put once every result is shown', () => {
		expect(grownRowLimit(50, 50)).toBe(50);
		expect(grownRowLimit(50, 12)).toBe(50);
		expect(grownRowLimit(100, 73)).toBe(100);
		expect(grownRowLimit(50, 0)).toBe(50);
	});

	it('keeps the limit when the highlight is on a shown row or nowhere', () => {
		expect(rowLimitShowing(null, 50)).toBe(50);
		expect(rowLimitShowing(0, 50)).toBe(50);
		expect(rowLimitShowing(49, 50)).toBe(50);
		expect(rowLimitShowing(99, 100)).toBe(100);
	});

	it('adds the next 50 when the highlight moves past the last shown row', () => {
		expect(rowLimitShowing(50, 50)).toBe(100);
		expect(rowLimitShowing(100, 100)).toBe(150);
		expect(rowLimitShowing(149, 50)).toBe(150);
	});
});

describe('when the result list counts as scrolled near its end', () => {
	it('is near the end within the threshold of the bottom', () => {
		expect(nearListEnd(1800, 600, 2600, 200)).toBe(true);
		expect(nearListEnd(2000, 600, 2600, 200)).toBe(true);
		expect(nearListEnd(1799, 600, 2600, 200)).toBe(false);
	});

	it('is near the end at once when the list is shorter than its box', () => {
		expect(nearListEnd(0, 600, 400)).toBe(true);
	});

	it('is not near the end at the top of a long list', () => {
		expect(nearListEnd(0, 600, 2200)).toBe(false);
	});
});

describe('the room for the search results on a phone', () => {
	it('reaches the bottom of the visual viewport when the tab bar is hidden', () => {
		expect(searchPanelRoom({ panelTop: 55, viewportTop: 0, viewportHeight: 844, tabBarTop: null })).toBe(789);
		expect(searchPanelRoom({ panelTop: 55, viewportTop: 0, viewportHeight: 500, tabBarTop: null })).toBe(445);
	});

	it('stops at the top of the tab bar when it shows', () => {
		expect(searchPanelRoom({ panelTop: 55, viewportTop: 0, viewportHeight: 844, tabBarTop: 784 })).toBe(729);
	});

	it('stops at the visual viewport when the keyboard covers the tab bar', () => {
		expect(searchPanelRoom({ panelTop: 55, viewportTop: 0, viewportHeight: 500, tabBarTop: 784 })).toBe(445);
	});

	it('follows a visual viewport scrolled down the page', () => {
		expect(searchPanelRoom({ panelTop: 55, viewportTop: 120, viewportHeight: 400, tabBarTop: null })).toBe(465);
	});

	it('keeps fractions so the panel ends exactly on the edge', () => {
		expect(searchPanelRoom({ panelTop: 55.25, viewportTop: 0, viewportHeight: 500.5, tabBarTop: null })).toBe(445.25);
	});

	it('is never negative', () => {
		expect(searchPanelRoom({ panelTop: 600, viewportTop: 0, viewportHeight: 500, tabBarTop: null })).toBe(0);
	});
});

describe('the height of the search result list on a phone', () => {
	it('runs behind the keyboard to the bottom of the layout viewport when the tab bar is hidden', () => {
		expect(searchListHeight(edges(55, 562, 0, 234))).toBe(507);
		expect(searchListHeight(edges(55, 562, 0, 282))).toBe(507);
	});

	it('reaches the bottom of the layout viewport when the visual viewport equals it', () => {
		expect(searchListHeight(edges(55, 562, 0, 562))).toBe(507);
		expect(searchListHeight(edges(55, 282, 0, 282))).toBe(227);
	});

	it('stops at the top of the tab bar when it shows', () => {
		expect(searchListHeight(edges(55, 562, 0, 562, 502))).toBe(447);
	});

	it('stops at the top of the tab bar even while the keyboard covers it', () => {
		expect(searchListHeight(edges(55, 562, 0, 234, 502))).toBe(447);
	});

	it('still reaches the bottom of the layout viewport when the visual viewport is offset from its top', () => {
		expect(searchListHeight(edges(55, 562, 120, 300))).toBe(507);
		expect(searchListHeight(edges(55, 562, 262, 300))).toBe(507);
	});

	it('never stops above the bottom of the visual viewport', () => {
		expect(searchListBottom(edges(55, 506, 0, 562))).toBe(562);
		expect(searchListHeight(edges(55, 506, 0, 562))).toBe(507);
	});

	it('keeps fractions so the list ends exactly on the edge', () => {
		expect(searchListHeight(edges(55.25, 562.5, 0, 234.4))).toBe(507.25);
		expect(searchListHeight(edges(55.25, 562.5, 0, 234.4, 502.75))).toBe(447.5);
	});

	it('is never negative', () => {
		expect(searchListHeight(edges(600, 562, 0, 562))).toBe(0);
		expect(searchListHeight(edges(600, 562, 0, 562, 502))).toBe(0);
	});
});

describe('the empty scroll room after the last search result', () => {
	it('is the part of the list below the reported bottom of the visual viewport when the tab bar is hidden', () => {
		expect(searchListScrollRoom(edges(55, 562, 0, 234))).toBe(328);
		expect(searchListScrollRoom(edges(55, 562, 0, 282))).toBe(280);
	});

	it('is nothing when the visual viewport equals the layout viewport', () => {
		expect(searchListScrollRoom(edges(55, 562, 0, 562))).toBe(0);
		expect(searchListScrollRoom(edges(55, 282, 0, 282))).toBe(0);
	});

	it('is nothing when the tab bar shows above a lowered keyboard', () => {
		expect(searchListScrollRoom(edges(55, 562, 0, 562, 502))).toBe(0);
	});

	it('reaches from the reported edge to the tab bar when the keyboard covers the bar', () => {
		expect(searchListScrollRoom(edges(55, 562, 0, 234, 502))).toBe(268);
	});

	it('follows a visual viewport offset from the top of the layout viewport', () => {
		expect(searchListScrollRoom(edges(55, 562, 120, 300))).toBe(142);
		expect(searchListScrollRoom(edges(55, 562, 262, 300))).toBe(0);
		expect(searchListScrollRoom(edges(55, 562, 120, 300, 502))).toBe(82);
	});

	it('keeps fractions', () => {
		expect(searchListScrollRoom(edges(55.25, 562.5, 0, 234.25))).toBe(328.25);
	});

	it('is never negative', () => {
		expect(searchListScrollRoom(edges(55, 506, 0, 562))).toBe(0);
		expect(searchListScrollRoom(edges(55, 562, 0, 540, 502))).toBe(0);
	});

	it('ignores less than a pixel, as the layout height is rounded while the visual viewport height is not', () => {
		expect(searchListScrollRoom(edges(55, 732, 0, 731.5))).toBe(0);
		expect(searchListScrollRoom(edges(55, 732, 0, 731))).toBe(1);
	});

	it('puts the end of the rows on the reported edge once the list is scrolled to its end', () => {
		for (const sample of [edges(55, 562, 0, 234), edges(55, 562, 0, 282), edges(55, 562, 0, 234, 502), edges(55, 562, 120, 300)]) {
			const listBottom = sample.panelTop + searchListHeight(sample);

			expect(listBottom - searchListScrollRoom(sample)).toBe(sample.viewportTop + sample.viewportHeight);
		}
	});
});

describe('the part of the search result list seen above the reported edge', () => {
	it('is the list box less its scroll room', () => {
		expect(searchListSeenHeight(506, 328)).toBe(178);
		expect(searchListSeenHeight(506, 0)).toBe(506);
	});

	it('is never negative', () => {
		expect(searchListSeenHeight(100, 328)).toBe(0);
	});
});
