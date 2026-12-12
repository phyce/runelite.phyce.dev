export const SEARCH_ROW_STEP = 50;
export const SEARCH_NEAR_END_PIXELS = 240;

export interface SearchPanelEdges {
	panelTop: number;
	viewportTop: number;
	viewportHeight: number;
	tabBarTop: number | null;
}

export interface SearchListEdges extends SearchPanelEdges {
	layoutHeight: number;
}

export function grownRowLimit(limit: number, total: number): number {
	return limit >= total ? limit : limit + SEARCH_ROW_STEP;
}

export function rowLimitShowing(index: number | null, limit: number): number {
	if (index === null || index < limit) {
		return limit;
	}

	return (Math.floor(index / SEARCH_ROW_STEP) + 1) * SEARCH_ROW_STEP;
}

export function nearListEnd(scrollTop: number, clientHeight: number, scrollHeight: number, threshold: number = SEARCH_NEAR_END_PIXELS): boolean {
	return scrollTop + clientHeight >= scrollHeight - threshold;
}

export function searchPanelRoom({ panelTop, viewportTop, viewportHeight, tabBarTop }: SearchPanelEdges): number {
	const viewportBottom = viewportTop + viewportHeight;
	const bottom = tabBarTop === null ? viewportBottom : Math.min(viewportBottom, tabBarTop);

	return Math.max(0, bottom - panelTop);
}

export function searchListBottom({ layoutHeight, viewportTop, viewportHeight, tabBarTop }: SearchListEdges): number {
	return tabBarTop ?? Math.max(layoutHeight, viewportTop + viewportHeight);
}

export function searchListHeight(edges: SearchListEdges): number {
	return Math.max(0, searchListBottom(edges) - edges.panelTop);
}

export function searchListScrollRoom(edges: SearchListEdges): number {
	const room = edges.panelTop + searchListHeight(edges) - (edges.viewportTop + edges.viewportHeight);

	return room < 1 ? 0 : room;
}

export function searchListSeenHeight(clientHeight: number, scrollRoom: number): number {
	return Math.max(0, clientHeight - scrollRoom);
}
