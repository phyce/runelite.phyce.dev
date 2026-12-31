import type { SeasonalLink } from '@/types';
import type { Authentication } from '@/types/authentication';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
	interface ImportMetaEnv {
		readonly VITE_APP_NAME: string;
		[key: string]: string | boolean | undefined;
	}

	interface ImportMeta {
		readonly env: ImportMetaEnv;
		readonly glob: <Module>(pattern: string) => Record<string, () => Promise<Module>>;
	}
}

declare module '@inertiajs/core' {
	export interface InertiaConfig {
		sharedPageProps: {
			name: string;
			apiUrl: string;
			title: string;
			serverTime: string;
			seasonalLinks?: SeasonalLink[];
			authentication: Authentication;
			sidebarOpen: boolean;
			[key: string]: unknown;
		};
	}
}

declare module 'vue' {
	interface ComponentCustomProperties {
		$inertia: typeof Router;
		$page: Page;
		$headManager: ReturnType<typeof createHeadManager>;
	}
}
