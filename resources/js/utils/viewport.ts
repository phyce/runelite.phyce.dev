export const PHONE_MEDIA_QUERY = '(width < 40rem)';

export interface ScreenBand {
	top: number;
	bottom: number;
}

export function isPhone(): boolean {
	return window.matchMedia(PHONE_MEDIA_QUERY).matches;
}

export function screenBand(): ScreenBand {
	const style = window.getComputedStyle(document.documentElement);
	const top = parseFloat(style.getPropertyValue('--app-header-height')) || 0;
	const bottom = parseFloat(style.getPropertyValue('--app-tab-bar-height')) || 0;

	return { top, bottom: window.innerHeight - bottom };
}
