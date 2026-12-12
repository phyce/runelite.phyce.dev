import { describe, expect, it } from 'vitest';
import {
	createRenderer,
	createSSRApp,
	defineComponent,
	h,
	nextTick,
} from 'vue';
import { renderToString } from 'vue/server-renderer';
import { useVisitorTimeZone, visitorTimeZone } from '@/utils/dates';
import { formatDate, formatDateTime, formatRemovalDate } from '@/utils/formatting';

interface TestNode {
	tag: string;
	text: string;
	children: TestNode[];
	parent: TestNode | null;
}

function node(tag: string, text = ''): TestNode {
	return { tag, text, children: [], parent: null };
}

const renderer = createRenderer<TestNode, TestNode>({
	createElement: (tag) => node(tag),
	createText: (text) => node('#text', text),
	createComment: (text) => node('#comment', text),
	setText: (target, text) => {
		target.text = text;
	},
	setElementText: (target, text) => {
		target.children = [];
		target.text = text;
	},
	insert: (child, parent, anchor) => {
		const index = anchor ? parent.children.indexOf(anchor) : -1;

		child.parent = parent;

		if (index >= 0) {
			parent.children.splice(index, 0, child);
		} else {
			parent.children.push(child);
		}
	},
	remove: (child) => {
		child.parent?.children.splice(child.parent.children.indexOf(child), 1);
		child.parent = null;
	},
	patchProp: () => undefined,
	parentNode: (target) => target.parent,
	nextSibling: (target) => {
		const siblings = target.parent?.children ?? [];

		return siblings[siblings.indexOf(target) + 1] ?? null;
	},
});

const EARLY_IN_THE_UTC_DAY = '2026-10-05T03:30:00Z';
const REMOVED_EARLY_IN_THE_UTC_DAY = '2026-10-15T02:48:20Z';

function probe(rendered: string[]) {
	return defineComponent({
		setup() {
			useVisitorTimeZone();

			return () => {
				const text = formatDateTime(EARLY_IN_THE_UTC_DAY);

				rendered.push(text);

				return h('p', text);
			};
		},
	});
}

describe('the visitor time zone', () => {
	it('stays UTC in the server render, whatever zone the server runs in', async () => {
		const rendered: string[] = [];
		const html = await renderToString(createSSRApp(probe(rendered)));

		expect(html).toBe('<p>5 Oct 2026, 03:30</p>');
		expect(visitorTimeZone()).toBe('UTC');
	});

	it('renders UTC first in the browser and the visitor zone once mounted', async () => {
		const rendered: string[] = [];
		const root = node('root');

		renderer.createApp(probe(rendered)).mount(root);

		expect(rendered).toEqual(['5 Oct 2026, 03:30']);
		expect(visitorTimeZone()).toBe('America/Los_Angeles');

		await nextTick();

		expect(rendered).toEqual(['5 Oct 2026, 03:30', '4 Oct 2026, 20:30']);
		expect(root.children[0].text).toBe('4 Oct 2026, 20:30');
	});
});

function removalProbe(rendered: string[]) {
	return defineComponent({
		setup() {
			useVisitorTimeZone();

			return () => {
				const text = `${formatRemovalDate(REMOVED_EARLY_IN_THE_UTC_DAY)} | ${formatDate(REMOVED_EARLY_IN_THE_UTC_DAY)}`;

				rendered.push(text);

				return h('p', text);
			};
		},
	});
}

describe('a removal date', () => {
	it('is the UTC day in the server render', async () => {
		const html = await renderToString(createSSRApp(removalProbe([])));

		expect(html).toContain('<p>15 October 2026 | ');
	});

	it('stays the UTC day after mounting in Los Angeles, where the visitor zone moves an instant to the day before', async () => {
		const rendered: string[] = [];
		const root = node('root');

		renderer.createApp(removalProbe(rendered)).mount(root);
		await nextTick();

		expect(visitorTimeZone()).toBe('America/Los_Angeles');
		expect(rendered.at(-1)).toBe('15 October 2026 | 14 October 2026');
		expect(rendered.every((text) => text.startsWith('15 October 2026 | '))).toBe(true);
		expect(root.children[0].text).toBe('15 October 2026 | 14 October 2026');
	});

	it('is the UTC day for removals late in the UTC day too, which Tokyo would move forward', () => {
		expect(formatRemovalDate('2026-07-17T23:10:00Z')).toBe('17 July 2026');
		expect(formatDate('2026-07-17T23:10:00Z', 'Asia/Tokyo')).toBe('18 July 2026');
	});
});
