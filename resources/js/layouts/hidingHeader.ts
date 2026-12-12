import type { InjectionKey, Ref } from 'vue';

export interface HidingHeader {
	setHidingHeader: (hiding: boolean) => void;
	headerHidden: Readonly<Ref<boolean>>;
}

export const HIDING_HEADER: InjectionKey<HidingHeader> = Symbol('hiding-header');
