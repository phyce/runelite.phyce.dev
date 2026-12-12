import type { InjectionKey } from 'vue';

export interface WideLayout {
	setWide: (wide: boolean) => void;
}

export const WIDE_LAYOUT: InjectionKey<WideLayout> = Symbol('wide-layout');
