import { router } from '@inertiajs/vue3';

export function visitTableLink(event: MouseEvent): void {
	if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
		return;
	}

	const link = (event.target as Element | null)?.closest?.('a[href]') ?? null;

	if (link === null || !(event.currentTarget as Element | null)?.contains(link)) {
		return;
	}

	const target = link.getAttribute('target') ?? '';

	if (link.hasAttribute('download') || (target !== '' && target !== '_self')) {
		return;
	}

	const url = new URL(link.getAttribute('href') ?? '', window.location.href);

	if (url.origin !== window.location.origin) {
		return;
	}

	if (url.hash !== '' && url.pathname === window.location.pathname && url.search === window.location.search) {
		return;
	}

	event.preventDefault();
	router.visit(url.pathname + url.search + url.hash);
}
