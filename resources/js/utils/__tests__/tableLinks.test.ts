import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { visitTableLink } from '@/utils/tableLinks';

const visit = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/vue3', () => ({ router: { visit } }));

interface FakeLink {
	href: string;
	target?: string;
	download?: boolean;
}

function element(link: FakeLink | null): Element {
	const anchor = link
		? {
			  getAttribute: (name: string) => (name === 'href' ? link.href : name === 'target' ? (link.target ?? null) : null),
			  hasAttribute: (name: string) => name === 'download' && link.download === true,
		  }
		: null;

	return { closest: () => anchor } as unknown as Element;
}

function click(link: FakeLink | null, options: Partial<MouseEvent> = {}, inside = true): MouseEvent & { preventDefault: ReturnType<typeof vi.fn> } {
	return {
		button: 0,
		altKey: false,
		ctrlKey: false,
		metaKey: false,
		shiftKey: false,
		defaultPrevented: false,
		target: element(link),
		currentTarget: { contains: () => inside },
		preventDefault: vi.fn(),
		...options,
	} as unknown as MouseEvent & { preventDefault: ReturnType<typeof vi.fn> };
}

beforeEach(() => {
	visit.mockReset();
	vi.stubGlobal('window', {
		location: {
			href: 'https://runelite.phyce.net/tags?sort=name',
			origin: 'https://runelite.phyce.net',
			pathname: '/tags',
			search: '?sort=name',
		},
	});
});

afterEach(() => {
	vi.unstubAllGlobals();
});

describe('visitTableLink', () => {
	it('turns a plain left click on an internal link into an Inertia visit', () => {
		const event = click({ href: '/tag/overlay' });

		visitTableLink(event);

		expect(event.preventDefault).toHaveBeenCalledOnce();
		expect(visit).toHaveBeenCalledExactlyOnceWith('/tag/overlay');
	});

	it('keeps the query and the hash of the address', () => {
		visitTableLink(click({ href: '/plugin/quest-helper?from=2026-01-01#installs' }));

		expect(visit).toHaveBeenCalledExactlyOnceWith('/plugin/quest-helper?from=2026-01-01#installs');
	});

	it('leaves clicks with a modifier key and other buttons to the browser', () => {
		for (const options of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }, { button: 2 }]) {
			const event = click({ href: '/tag/overlay' }, options);

			visitTableLink(event);

			expect(event.preventDefault).not.toHaveBeenCalled();
		}

		expect(visit).not.toHaveBeenCalled();
	});

	it('leaves new-tab links, downloads and other sites to the browser', () => {
		for (const link of [
			{ href: '/tag/overlay', target: '_blank' },
			{ href: '/api/openapi.json', download: true },
			{ href: 'https://runelite.net/plugin-hub/show/quest-helper', target: '_blank' },
			{ href: 'https://runelite.net/plugin-hub/show/quest-helper' },
		]) {
			const event = click(link);

			visitTableLink(event);

			expect(event.preventDefault).not.toHaveBeenCalled();
		}

		expect(visit).not.toHaveBeenCalled();
	});

	it('visits a link that names its own frame', () => {
		visitTableLink(click({ href: '/tag/overlay', target: '_self' }));

		expect(visit).toHaveBeenCalledExactlyOnceWith('/tag/overlay');
	});

	it('leaves a jump within the same page to the browser', () => {
		const event = click({ href: '/tags?sort=name#top' });

		visitTableLink(event);

		expect(event.preventDefault).not.toHaveBeenCalled();
		expect(visit).not.toHaveBeenCalled();
	});

	it('does nothing for a click outside a link, outside the table or already handled', () => {
		for (const event of [click(null), click({ href: '/tag/overlay' }, {}, false), click({ href: '/tag/overlay' }, { defaultPrevented: true })]) {
			visitTableLink(event);

			expect(event.preventDefault).not.toHaveBeenCalled();
		}

		expect(visit).not.toHaveBeenCalled();
	});
});
