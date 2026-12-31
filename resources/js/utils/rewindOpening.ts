export interface RewindOpeningProps {
	year: number;
	cardCount: number;
	reducedMotion: boolean;
}

export interface RewindOpeningEvents {
	opened: [];
}

export interface RewindSceneCard {
	key: string;
	foil: boolean;
}

export interface RewindSceneProps {
	year: number;
	cards: RewindSceneCard[];
	slots: HTMLElement[];
	current: number;
	closed: boolean;
}

export interface RewindSceneEvents extends RewindOpeningEvents {
	opening: [];
	turning: [];
	painted: [value: boolean];
	failed: [asked: boolean];
	revealed: [index: number | null];
}

export interface RewindSceneHandle {
	drag: (distance: number) => void;
	drop: () => void;
	hurry?: () => boolean;
}
