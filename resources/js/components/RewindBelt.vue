<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import RewindScene from '@/components/RewindScene.vue';
import { fitBelt, pixelsPerStep } from '@/utils/rewindBelt/camera';
import type { BeltFit } from '@/utils/rewindBelt/camera';
import { knownBelt, loadBelt } from '@/utils/rewindBelt/cargo';
import type { BeltCargo } from '@/utils/rewindBelt/cargo';
import { advanceBelt, aimBelt, createBeltMotion, holdBelt, hurryBelt, isCalm, isReadable, openBelt, placeBelt } from '@/utils/rewindBelt/motion';
import { createBeltPainter } from '@/utils/rewindBelt/painter';
import type { BeltPainter } from '@/utils/rewindBelt/painter';
import { potionsFor } from '@/utils/rewindBelt/potions';
import cargoAddress from '@/utils/rewindBelt/rewindBelt.bin?url';
import { paintBelt } from '@/utils/rewindBelt/scene';
import type { CardPicture } from '@/utils/rewindBelt/scene';
import type { RewindSceneEvents, RewindSceneHandle, RewindSceneProps } from '@/utils/rewindOpening';
import type { SceneEngine } from '@/utils/rewindScene/engine';

const props = defineProps<RewindSceneProps>();
const emit = defineEmits<Pick<RewindSceneEvents, 'revealed'>>();

const LONGEST_FRAME_MILLISECONDS = 64;
const REST_MILLISECONDS = 50;
const NO_CARD = -1;

const scene = ref<RewindSceneHandle | null>(null);
const hint = ref({ left: 0, top: 0 });

const potions = computed(() => potionsFor(props.cards.map(({ key }) => key)));

const motion = createBeltMotion(props.current, props.closed);

let cargo: BeltCargo | null = null;
let painter: BeltPainter | null = null;
let fit: BeltFit | null = null;
let held: { from: number; distance: number } | null = null;
let revealed: number | null = null;

function showCards({ matrix, shown, open, opacity, wide, tall, bright }: CardPicture): void {
	const placed = matrix && opacity > 0 && motion.look < 1 ? `matrix3d(${matrix.map((value) => value.toFixed(7)).join()})` : '';
	const squeezed = wide === 1 && tall === 1 ? '' : `translate(50%, 50%) scale(${wide.toFixed(4)}, ${tall.toFixed(4)}) translate(-50%, -50%)`;

	props.slots.forEach(({ style }, index) => {
		const own = index === shown;

		style.opacity = own ? opacity.toFixed(3) : '0';
		style.transform = (own && [placed, squeezed].join(' ').trim()) || 'none';
		style.filter = own && opacity > 0 && bright > 1 ? `brightness(${bright.toFixed(3)})` : '';
	});

	reveal(open ? shown : NO_CARD);
}

function reveal(index: number | null): void {
	if (index !== revealed) {
		revealed = index;
		emit('revealed', index);
	}
}

const engine: SceneEngine = {
	restMilliseconds: REST_MILLISECONDS,
	longestFrameMilliseconds: LONGEST_FRAME_MILLISECONDS,
	load: async (signal) => {
		cargo = knownBelt() ?? (await loadBelt(cargoAddress, signal));
	},
	prepare: (canvas) => {
		painter = cargo && createBeltPainter(canvas, cargo);

		return painter !== null;
	},
	fit: (stage, density) => {
		fit = fitBelt(stage, density);
		motion.trips = fit.trips;
		hint.value = fit.hint;

		return fit;
	},
	draw: () => {
		if (cargo && painter && fit) {
			showCards(paintBelt(painter, cargo, fit, motion, potions.value));
		}
	},
	advance: (milliseconds, opening) => {
		advanceBelt(motion, milliseconds, opening);

		if (held && fit) {
			holdBelt(motion, held.from - held.distance / pixelsPerStep(fit, motion), milliseconds);
		}

		return isReadable(motion);
	},
	finish: () => {
		openBelt(motion);
	},
	hurry: () => hurryBelt(motion),
	isResting: () => isCalm(motion),
	aim: (index) => {
		held = null;
		aimBelt(motion, index);
	},
	place: (index) => {
		held = null;
		placeBelt(motion, index);
	},
	drag: (distance) => {
		held = { from: held?.from ?? motion.position, distance };

		if (!motion.held) {
			motion.held = true;
			motion.travel = null;
		}
	},
	free: () => painter?.free(),
};

onBeforeUnmount(() => reveal(null));

defineExpose<RewindSceneHandle>({
	drag: (distance) => scene.value?.drag(distance),
	drop: () => scene.value?.drop(),
	hurry: () => scene.value?.hurry?.() ?? false,
});
</script>

<template>
	<RewindScene
		ref="scene"
		v-bind="props"
		class="rewind-belt"
		:style="{ '--rewind-hint-left': `${hint.left}px`, '--rewind-hint-top': `${hint.top}px` }"
		:engine="engine"
		hint="Tap the potion"
		:action="`Tap the potion to open the ${cards.length} cards of Rewind ${year}`"
	>
		<template #cover="{ open }">
			<span v-if="!open" class="rewind-belt__year">{{ year }}</span>
		</template>
	</RewindScene>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-belt {
	--rewind-scene-ground: #c4ab84;
}

.rewind-belt__year {
	@apply text-7xl leading-none font-bold;
	color: #c54704;
}

.rewind-belt :deep(.rewind-scene__hint) {
	inset: var(--rewind-hint-top) auto auto var(--rewind-hint-left);
	transform: translate(-50%, -100%);
}

.rewind-belt :deep(.rewind-scene__hint)::after {
	display: block;
	width: 9px;
	height: 9px;
	margin: 1px auto 0;
	border: solid #ff6c21;
	border-width: 0 2px 2px 0;
	transform: rotate(45deg);
	content: '';
}
</style>

<style>
.rewind__stage--belt .rewind-frame__body > .rewind-card__chart {
	flex: 1 0 auto;
}

.rewind__stage--belt .rewind-card__chart > .rewind-card__sparkline {
	flex: 1 0 2.75rem;
}

@container (width >= 700px) {
	.rewind__stage--belt .rewind-frame .rewind-frame__body:has(> .rewind-card__winner) {
		display: grid;
		grid-template-rows: auto auto 1fr auto;
		grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
		gap: 8px 32px;
	}

	.rewind__stage--belt .rewind-frame__body > .rewind-card__winner {
		grid-area: 1 / 1;
	}

	.rewind__stage--belt .rewind-frame__body > .rewind-card__number {
		grid-area: 2 / 1;
	}

	.rewind__stage--belt .rewind-frame__body > .rewind-card__context {
		grid-area: 3 / 1 / span 2;
	}

	.rewind__stage--belt .rewind-frame__body > .rewind-card__chart {
		grid-area: 1 / 2 / span 3;
	}

	.rewind__stage--belt .rewind-frame__body:not(:has(> .rewind-card__runners)) > .rewind-card__chart {
		grid-row-end: span 4;
	}

	.rewind__stage--belt .rewind-frame__body > .rewind-card__runners {
		grid-area: 4 / 2;
		margin-top: 0;
	}

	.rewind__stage--belt .rewind-frame .rewind__statistics {
		flex: 1;
		grid-template-columns: repeat(4, minmax(0, 1fr));
		align-content: space-evenly;
	}

	.rewind__stage--belt .rewind-frame .rewind-frame__body:has(> .rewind__removals) {
		display: grid;
		grid-template-rows: auto 1fr;
		grid-template-columns: 1fr auto;
	}

	.rewind__stage--belt .rewind-frame .rewind__removals-link {
		grid-area: 1 / 2;
	}

	.rewind__stage--belt .rewind-frame .rewind__removals {
		grid-area: 2 / 1 / auto / span 2;
		align-content: start;
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		column-gap: 32px;
	}
}
</style>
