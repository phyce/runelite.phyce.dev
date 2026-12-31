import type { FleetClip, FleetSway } from '@/utils/rewindFleet/cargo';
import { clamp, glide, mix, shareOf } from '@/utils/rewindScene/easing';
import type { Span } from '@/utils/rewindScene/easing';

export interface Course {
	from: number;
	speed: number;
	to: number;
	length: number;
	spent: number;
}

export interface SailState {
	amount: number;
	past: number;
}

export interface FleetMotion {
	clock: number;
	count: number;
	place: number;
	speed: number;
	target: number;
	course: Course | null;
	opened: boolean;
	opening: number;
	chosen: number[];
	sails: SailState[];
	lean: number;
	rush: number;
}

export type FramePair = [from: number, to: number, blend: number];

export const BEAT_MILLISECONDS = 125;
export const OPENING = {
	end: 1500,
	sail: 130,
	approach: [60, 1500] as Span,
	gullLeaves: 40,
	parting: [60, 1150] as Span,
};

export const STEP_MILLISECONDS = 900;
const EXTRA_STEP_MILLISECONDS = 230;
const SHORTEST_COURSE_MILLISECONDS = 420;
const FIRST_SPEED = 0.3 / STEP_MILLISECONDS;
const DROP_MILLISECONDS = 420;
const CHOICE_MILLISECONDS = 260;
const CALM_MILLISECONDS = 1100;
const CLOSE_REACH = 0.45;
const UNFURL_AHEAD: Span = [0.1, 0.47];
const FURTHEST_BEHIND = 0.6;
const UNSEEN_BEHIND = 0.35;
const END_SPARE = 0.14;

export function createFleetMotion(count: number): FleetMotion {
	return {
		clock: 0,
		count,
		place: 0,
		speed: 0,
		target: 0,
		course: null,
		opened: false,
		opening: 0,
		chosen: Array.from({ length: count }, (_, index) =>
			index === 0 ? 1 : 0,
		),
		sails: Array.from({ length: count }, () => ({ amount: 0, past: 0 })),
		lean: 0,
		rush: 0,
	};
}

function planCourse(from: number, speed: number, to: number): Course {
	const distance = to - from;
	const steps = Math.abs(distance);
	const direction = Math.sign(distance);
	const forward = speed * direction;
	const start =
		forward > 0
			? Math.max(forward, FIRST_SPEED * Math.min(1, steps))
			: forward < 0
				? forward
				: FIRST_SPEED * Math.min(1, steps);
	const length =
		steps > 1
			? STEP_MILLISECONDS + (steps - 1) * EXTRA_STEP_MILLISECONDS
			: mix(
					SHORTEST_COURSE_MILLISECONDS,
					STEP_MILLISECONDS,
					Math.sqrt(steps),
				);

	return {
		from,
		speed: start * direction,
		to,
		length: start > 0 ? Math.min(length, (steps * 3) / start) : length,
		spent: 0,
	};
}

function courseAt({ from, speed, to, length, spent }: Course): {
	place: number;
	speed: number;
} {
	if (spent >= length || length === 0) {
		return { place: to, speed: 0 };
	}

	const share = spent / length;
	const push = speed * length;
	const distance = to - from;

	return {
		place:
			from +
			push * share * (1 - share) ** 2 +
			distance * share * share * (3 - 2 * share),
		speed:
			(push * (1 - share) * (1 - 3 * share) +
				distance * 6 * share * (1 - share)) /
			length,
	};
}

export function sailTo(motion: FleetMotion, target: number): void {
	motion.target = clamp(target, 0, motion.count - 1);
	motion.course = planCourse(motion.place, motion.speed, motion.target);
}

export function holdAt(motion: FleetMotion, place: number): void {
	motion.course = null;
	motion.place = clamp(place, -END_SPARE, motion.count - 1 + END_SPARE);
	motion.target = clamp(Math.round(motion.place), 0, motion.count - 1);
}

export function openShare(motion: FleetMotion): number {
	return glide(shareOf(motion.opening, OPENING.approach));
}

export function closeness({ place, chosen }: FleetMotion): number {
	const nearest = clamp(Math.round(place), 0, chosen.length - 1);

	return (
		(1 - glide(clamp(Math.abs(place - nearest) / CLOSE_REACH))) *
		glide(chosen[nearest])
	);
}

export function nearness(motion: FleetMotion, index: number): number {
	const near = 1 - glide(clamp(Math.abs(index - motion.place) / CLOSE_REACH));

	return index === 0 ? near * openShare(motion) : near;
}

export function sailAt(
	{ place, sails }: FleetMotion,
	index: number,
): SailState {
	const { amount, past } = sails[index];
	const allowed = 1 - shareOf(index - place, UNFURL_AHEAD);

	return allowed < amount ** 1.7
		? { amount: allowed, past: 0 }
		: { amount: amount ** 1.7, past };
}

function advanceSails(motion: FleetMotion, milliseconds: number): void {
	const { place, target, sails, opened, opening } = motion;

	sails.forEach((sail, index) => {
		const ahead = index - place;

		if (index === target && ahead < -UNSEEN_BEHIND) {
			sail.amount = 1;
			sail.past = CALM_MILLISECONDS;
		} else if (ahead >= UNFURL_AHEAD[1] || ahead <= -FURTHEST_BEHIND) {
			sail.amount = 0;
			sail.past = 0;
		} else if (
			opened &&
			opening >= OPENING.sail &&
			(index === target || sail.amount > 0)
		) {
			const spare = Math.max(
				0,
				milliseconds - (1 - sail.amount) * DROP_MILLISECONDS,
			);

			sail.amount = Math.min(
				1,
				sail.amount + milliseconds / DROP_MILLISECONDS,
			);
			sail.past += spare;
		}
	});
}

export function advanceFleet(motion: FleetMotion, milliseconds: number): void {
	const before = motion.place;

	motion.clock += milliseconds;

	if (motion.opened) {
		motion.opening = Math.min(OPENING.end, motion.opening + milliseconds);
	}

	if (motion.course) {
		motion.course.spent += milliseconds;

		const { place, speed } = courseAt(motion.course);

		motion.place = place;
		motion.speed = speed;

		if (motion.course.spent >= motion.course.length) {
			motion.course = null;
			motion.place = motion.target;
			motion.speed = 0;
		}
	}

	motion.chosen.forEach((weight, index) => {
		motion.chosen[index] = clamp(
			weight +
				((index === motion.target ? 1 : -1) * milliseconds) /
					CHOICE_MILLISECONDS,
		);
	});

	const pace =
		milliseconds > 0
			? ((motion.place - before) / milliseconds) * STEP_MILLISECONDS
			: 0;
	const follow = 1 - Math.exp(-milliseconds / 110);

	motion.rush = mix(motion.rush, clamp(Math.abs(pace) / 1.4), follow);
	motion.lean = mix(
		motion.lean,
		clamp(pace, -1.2, 1.2) * (Math.floor(motion.place) % 2 === 0 ? 1 : -1),
		follow,
	);
	advanceSails(motion, milliseconds);
}

export function restAt(motion: FleetMotion, index: number): void {
	motion.opened = true;
	motion.opening = OPENING.end;
	motion.course = null;
	motion.target = index;
	motion.place = index;
	motion.speed = 0;
	motion.lean = 0;
	motion.rush = 0;
	motion.chosen = motion.chosen.map((_, other) => (other === index ? 1 : 0));
	motion.sails.forEach((sail, other) => {
		sail.amount = other === index ? 1 : 0;
		sail.past = other === index ? CALM_MILLISECONDS : 0;
	});
}

export function isReadable(motion: FleetMotion): boolean {
	return (
		motion.opening >= OPENING.end &&
		motion.course === null &&
		motion.place === motion.target &&
		motion.chosen[motion.target] === 1 &&
		motion.sails[motion.target].amount === 1
	);
}

export function isResting(motion: FleetMotion): boolean {
	return (
		isReadable(motion) &&
		motion.sails[motion.target].past >= CALM_MILLISECONDS &&
		Math.abs(motion.lean) < 0.002 &&
		motion.rush < 0.002
	);
}

export function framesAt(
	{ first, times, length }: FleetClip,
	time: number,
	loops: boolean,
): FramePair {
	const last = times.length - 1;
	const moment = loops ? time % length : Math.min(time, times[last]);
	const index = times.findLastIndex((start) => start <= moment);

	if (index === last) {
		return loops
			? [
					first + last,
					first,
					(moment - times[last]) / Math.max(1, length - times[last]),
				]
			: [first + last, first + last, 0];
	}

	return [
		first + index,
		first + index + 1,
		(moment - times[index]) / (times[index + 1] - times[index]),
	];
}

export function swayAt(
	sway: FleetSway,
	clock: number,
): { roll: number; pitch: number; lift: number } {
	const spot = (clock % sway.length) / sway.every;
	const index = Math.floor(spot);
	const between = (values: number[]): number =>
		mix(values[index], values[index + 1], spot - index);

	return {
		roll: between(sway.roll),
		pitch: between(sway.pitch),
		lift: between(sway.lift),
	};
}
