import type { CardBox } from '@/utils/rewindScene/projection';

export interface StageBox {
	width: number;
	height: number;
	card: CardBox;
}

export interface ScenePicture {
	grain: number;
	columns: number;
	rows: number;
}

export interface SceneEngine {
	restMilliseconds: number;
	longestFrameMilliseconds: number;
	load: (signal: AbortSignal) => Promise<void>;
	prepare: (canvas: HTMLCanvasElement) => boolean;
	fit: (stage: StageBox, density: number) => ScenePicture;
	draw: (open: boolean) => void;
	advance: (milliseconds: number, opening: boolean) => boolean;
	finish: () => void;
	hurry?: () => boolean;
	isResting: () => boolean;
	aim: (index: number) => void;
	place: (index: number) => void;
	drag: (distance: number) => void;
	free: () => void;
}
