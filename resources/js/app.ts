import { createInertiaApp, http } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { installInstantVisits, instantVisitOptions, PLACEHOLDER_COMPONENT } from './utils/instantVisit';
import '../css/app.css';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

http.onRequest((config) => ({
	...config,
	headers: { ...config.headers, 'Cache-Control': 'no-cache' },
}));

installInstantVisits();

const placeholderPage = import.meta.glob<DefineComponent>('./pages/Skeleton.vue', { eager: true, import: 'default' })['./pages/Skeleton.vue'];

function resolveSkeleton(): DefineComponent | Promise<DefineComponent> {
	if (placeholderPage.layout !== undefined) {
		return placeholderPage;
	}

	return import('./layouts/AppLayout.vue').then((module) => Object.assign(placeholderPage, { layout: module.default }));
}

createInertiaApp({
	title: (title) => title || appName,
	resolve: (name) =>
		name === PLACEHOLDER_COMPONENT
			? resolveSkeleton()
			: resolvePageComponent(
				  `./pages/${name}.vue`,
				  import.meta.glob<DefineComponent>([
					  './pages/**/*.vue',
					  '!./pages/Skeleton.vue',
				  ]),
			  ),
	defaults: {
		visitOptions: instantVisitOptions,
	},
	progress: {
		color: '#FF6C21',
	},
});
