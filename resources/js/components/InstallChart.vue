<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
	computed,
	onBeforeUnmount,
	onMounted,
	ref,
	shallowRef,
	watch,
} from 'vue';
import PluginInstallsController from '@/actions/App/Http/Controllers/PluginInstallsController';
import SeriesChart from '@/components/SeriesChart.vue';
import {
	eventMarkers,
	formatDayLabel,
	gameUpdateMarkers,
	installsRange,
	joinedNameOn,
	loadGameUpdates,
	parseDailyPayload,
	parseDay,
} from '@/utils/installChart';
import type {
	DailyEntry,
	DownloadRange,
	GameUpdate,
	JoinedName,
	PluginEvent,
	RawReading,
} from '@/utils/installChart';

const props = defineProps<{
	name: string;
}>();

const page = usePage<{ apiUrl: string }>();

const days = shallowRef<DailyEntry[] | null>(null);
const events = shallowRef<PluginEvent[]>([]);
const joined = shallowRef<JoinedName[]>([]);
const dayStartHourUtc = ref(0);
const failed = ref(false);
const gameUpdates = shallowRef<GameUpdate[]>([]);

let dailyController: AbortController | null = null;
let unmounted = false;

const pluginPath = computed(
	() => `${page.props.apiUrl}/plugin/${encodeURIComponent(props.name)}`,
);

const markers = computed(() => [
	...eventMarkers(events.value, props.name),
	...gameUpdateMarkers(gameUpdates.value),
]);

function downloadUrl(range: DownloadRange): string | null {
	if (days.value === null) {
		return null;
	}

	return PluginInstallsController.url({
		name: encodeURIComponent(props.name),
		range: installsRange(range),
	});
}

const notes = computed(() =>
	joined.value.map(
		(entry) =>
			`Includes history recorded as ${entry.name} up to ${formatDayLabel(parseDay(entry.until) ?? 0, true)}`,
	),
);

const pointNote = computed(() => {
	const names = joined.value;

	if (names.length === 0) {
		return null;
	}

	return (day: string): string | null => {
		const name = joinedNameOn(names, day);

		return name ? `Recorded as ${name}` : null;
	};
});

async function loadDaily(): Promise<void> {
	dailyController?.abort();

	const controller = new AbortController();
	dailyController = controller;
	failed.value = false;
	days.value = null;

	try {
		const response = await fetch(`${pluginPath.value}/daily`, {
			signal: controller.signal,
		});
		const parsed = parseDailyPayload(
			response.ok ? await response.json() : null,
		);

		if (dailyController !== controller) {
			return;
		}

		if (!parsed) {
			failed.value = true;

			return;
		}

		events.value = parsed.events;
		joined.value = parsed.joined;
		dayStartHourUtc.value = parsed.dayStartHourUtc;
		days.value = parsed.days;
	} catch {
		if (dailyController === controller && !controller.signal.aborted) {
			failed.value = true;
		}
	} finally {
		if (dailyController === controller) {
			dailyController = null;
		}
	}
}

async function loadReadings(
	fromDate: string,
	toDate: string,
	signal: AbortSignal,
): Promise<RawReading[]> {
	const query = new URLSearchParams({ fromdate: fromDate, todate: toDate });
	const response = await fetch(
		`${pluginPath.value}/history?${query.toString()}`,
		{ signal },
	);

	if (!response.ok) {
		throw new Error(`History request failed with ${response.status}`);
	}

	const payload = await response.json();

	if (payload?.success !== true || !Array.isArray(payload.data)) {
		throw new Error('History response was not usable');
	}

	return payload.data.map((entry: { date?: unknown; count?: unknown }) => ({
		at:
			typeof entry.date === 'string'
				? Date.parse(entry.date)
				: Number.NaN,
		value: Number(entry.count),
	}));
}

function showGameUpdates(): void {
	loadGameUpdates(page.props.apiUrl).then((updates) => {
		if (!unmounted) {
			gameUpdates.value = updates;
		}
	});
}

watch(
	() => props.name,
	() => {
		events.value = [];
		joined.value = [];
		loadDaily();
		showGameUpdates();
	},
);

onMounted(() => {
	loadDaily();
	showGameUpdates();
});

onBeforeUnmount(() => {
	unmounted = true;
	dailyController?.abort();
	dailyController = null;
});
</script>

<template>
	<SeriesChart
		:days="days"
		:day-start-hour-utc="dayStartHourUtc"
		:markers="markers"
		:load-readings="loadReadings"
		:failed="failed"
		:notes="notes"
		:point-note="pointNote"
		:download="downloadUrl"
		label="Installs"
		value-label="installs"
		value-label-one="install"
		failed-message="Could not load the install history."
		empty-message="No install data yet"
		storage-key="install-chart"
		mirror-url
		@retry="loadDaily"
	/>
</template>
