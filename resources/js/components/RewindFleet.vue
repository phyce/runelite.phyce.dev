<script setup lang="ts">
import { computed, ref } from 'vue';
import RewindScene from '@/components/RewindScene.vue';
import { coverColors } from '@/utils/rewindFleet/mood';
import { createVoyage } from '@/utils/rewindFleet/voyage';
import type { RewindSceneHandle, RewindSceneProps } from '@/utils/rewindOpening';

const props = defineProps<RewindSceneProps>();

const scene = ref<RewindSceneHandle | null>(null);
const cross = ref<{ left: string; top: string } | null>(null);
const engine = createVoyage(props);

const colors = computed(() => {
	const { sky, sea } = coverColors(props.slots.length > 1 ? props.current / (props.slots.length - 1) : 0);

	return { '--rewind-scene-ground': sky, '--rewind-fleet-sea': sea };
});

function showCross({ clientX, clientY, currentTarget, detail }: MouseEvent): void {
	if (!(currentTarget instanceof HTMLElement)) {
		return;
	}

	const box = currentTarget.getBoundingClientRect();
	const pointed = detail > 0;

	cross.value = {
		left: `${Math.round(pointed ? clientX - box.left : box.width / 2)}px`,
		top: `${Math.round(pointed ? clientY - box.top : box.height / 2)}px`,
	};
}

defineExpose<RewindSceneHandle>({
	drag: (distance) => scene.value?.drag(distance),
	drop: () => scene.value?.drop(),
});
</script>

<template>
	<RewindScene
		ref="scene"
		v-bind="props"
		class="rewind-fleet"
		:style="colors"
		:engine="engine"
		hint="Tap the boat"
		:action="`Drop the sail to open the ${cards.length} cards of Rewind ${year}`"
		@tapped="showCross"
	>
		<template #cover="{ open }">
			<span class="rewind-fleet__sea" />
			<template v-if="!open">
				<span class="rewind-fleet__icon" />
				<span class="rewind-fleet__year">{{ year }}</span>
			</template>
		</template>
		<span v-if="cross" class="rewind-fleet__cross" :style="cross" aria-hidden="true" @animationend="cross = null" />
	</RewindScene>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-fleet :deep(.rewind-scene__canvas) {
	z-index: 2;
}

.rewind-fleet__sea {
	@apply absolute inset-x-0 bottom-0;
	top: 34%;
	background: var(--rewind-fleet-sea);
}

.rewind-fleet__icon {
	@apply relative block;
	width: 140px;
	height: 140px;
	background: url('../utils/rewindFleet/skiffIcon.png') center / 140px 140px no-repeat;
	image-rendering: pixelated;
}

.rewind-fleet__year {
	@apply relative text-5xl leading-none font-bold;
	color: #ff6c21;
}

.rewind-fleet__cross {
	@apply pointer-events-none absolute z-10 -mt-4 -ml-4 block h-8 w-8;
	background: url('../utils/rewindFleet/clickCross.png') 0 0 / 128px 32px no-repeat;
	image-rendering: pixelated;
	animation: rewind-fleet-cross 0.4s steps(4) both;
}

@keyframes rewind-fleet-cross {
	to {
		background-position: -128px 0;
	}
}
</style>
