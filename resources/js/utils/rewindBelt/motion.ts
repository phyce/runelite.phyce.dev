import { clamp, glide, mix, shareOf } from '@/utils/rewindScene/easing';
import type { Span } from '@/utils/rewindScene/easing';

interface Travel {
	from: number;
	speed: number;
	to: number;
	length: number;
	passed: number;
}

export interface BeltMotion {
	position: number;
	speed: number;
	travel: Travel | null;
	held: boolean;
	shown: number;
	out: number;
	scan: number;
	scanLength: number;
	dark: number;
	tube: boolean;
	switchedOn: boolean;
	picture: number;
	trips: boolean;
	seen: Set<number>;
	arm: number;
	after: number;
	look: number;
	lean: number;
	leanSpeed: number;
	slosh: number;
	sloshSpeed: number;
	stir: number;
	phase: number;
	clock: number;
	reveal: number;
}

export const REVEAL: { end: number; start: number; ride: number; scan: number; year: Span } = {
	end: 2600,
	start: 110,
	ride: 560,
	scan: 640,
	year: [0, 260],
};
export const WAITING = -0.34;
export const STEP_MILLISECONDS = 450;
export const SCAN_MILLISECONDS = 420;
export const DARK_MILLISECONDS = 115;
export const PICTURE_MILLISECONDS = 380;
export const FADE_MILLISECONDS = 140;

const NOTHING = -1;
const FURTHER_MILLISECONDS = 120;
const LONGEST_MILLISECONDS = 1400;
const OVERLAP_MILLISECONDS = 100;
const KNOWN_OVERLAP_MILLISECONDS = 165;
const OUT_MILLISECONDS = 130;
const BACK_MILLISECONDS = 180;
const LOOSE = 0.06;
const PULL_MILLISECONDS = 230;
const RETURN_MILLISECONDS = 140;
const GLIDE_MILLISECONDS = 220;
const EARLY_MILLISECONDS = 115;
const AFTER_MILLISECONDS = 950;
const RAISE_FROM = 0.16;
const RAISE_MILLISECONDS = 170;
const ARM_CALM = 0.004;
const SCAN_START = 0.24;
const SCAN_STOP = 0.14;
const LIGHT_AFTER: Span = [0, 0.17];
const SLOW_STIR = 0.05;
const BELT_STIR = 0.3;
const CALM_MILLISECONDS = 900;
const LEAN = { gain: 2.4e3, stiffness: 5.2e-4, damping: 0.013, most: 0.09 };
const SLOSH = { gain: -1.5e3, stiffness: 1.9e-4, damping: 0.0062, most: 0.05 };
const LEAN_CALM = 0.0016;
const SLOSH_CALM = 0.0012;
const SPRING_MILLISECONDS = 8;
const GIVE_START = 0.7;
const GIVE_STOP = 9;

export function createBeltMotion(position: number, closed: boolean): BeltMotion {
	return {
		position: closed ? WAITING : position,
		speed: 0,
		travel: null,
		held: false,
		shown: closed ? NOTHING : position,
		out: 0,
		scan: closed ? 0 : 1,
		scanLength: SCAN_MILLISECONDS,
		dark: closed ? 0 : 1,
		tube: closed,
		switchedOn: !closed,
		picture: closed ? 0 : 1,
		trips: true,
		seen: new Set(closed ? [] : [position]),
		arm: 0,
		after: 1,
		look: closed ? 0 : 1,
		lean: 0,
		leanSpeed: 0,
		slosh: 0,
		sloshSpeed: 0,
		stir: SLOW_STIR,
		phase: 0.12,
		clock: 0,
		reveal: closed ? 0 : REVEAL.end,
	};
}

export function aimBelt(motion: BeltMotion, goal: number): void {
	const distance = Math.abs(goal - motion.position);

	motion.held = false;
	motion.scanLength = SCAN_MILLISECONDS;
	motion.travel = {
		from: motion.position,
		speed: motion.speed,
		to: goal,
		length: Math.min(LONGEST_MILLISECONDS, STEP_MILLISECONDS + Math.max(0, distance - 1) * FURTHER_MILLISECONDS),
		passed: 0,
	};
}

export function holdBelt(motion: BeltMotion, position: number, milliseconds: number): void {
	motion.speed = milliseconds > 0 ? (position - motion.position) / milliseconds : motion.speed;
	motion.position = position;
	motion.travel = null;
	motion.held = true;
}

export function placeBelt(motion: BeltMotion, position: number): void {
	const still = { speed: 0, travel: null, held: false, out: 0, scan: 1, dark: 1, tube: false, switchedOn: true, picture: 1, arm: 0, after: 1, look: 1, lean: 0, leanSpeed: 0, slosh: 0, sloshSpeed: 0 };

	Object.assign(motion, still, { position, shown: position });
	motion.seen.add(position);
}

function switchOn(motion: BeltMotion, picture: number): void {
	Object.assign(motion, { scan: 1, dark: 1, switchedOn: true, picture });
	motion.seen.add(motion.shown);
}

export function openBelt(motion: BeltMotion): void {
	if (!motion.switchedOn) {
		placeBelt(motion, 0);
	}

	motion.picture = 1;
	motion.reveal = REVEAL.end;
}

export function hurryBelt(motion: BeltMotion): boolean {
	const { shown, travel, held, switchedOn, picture, seen } = motion;
	const started = switchedOn ? picture < 1 : !seen.has(shown);
	const waited = shown !== NOTHING && started && !held && (travel === null || travel.to === shown);

	if (waited) {
		switchOn(motion, 1);
	}

	return waited;
}

export function isReadable({ travel, held, out, picture, look, switchedOn }: BeltMotion): boolean {
	return travel === null && !held && switchedOn && picture === 1 && out === 0 && look === 1;
}

export function isCalm(motion: BeltMotion): boolean {
	const still = motion.lean === 0 && motion.slosh === 0 && motion.arm === 0 && motion.after === 1;

	return still && (isReadable(motion) || (motion.reveal === 0 && motion.travel === null));
}

export function scanShare({ scan }: BeltMotion): number {
	const fastest = 1 / (1 - (SCAN_START + SCAN_STOP) / 2);

	if (scan < SCAN_START) {
		return (fastest * scan * scan) / SCAN_START / 2;
	}

	return scan > 1 - SCAN_STOP ? 1 - (fastest * (1 - scan) ** 2) / SCAN_STOP / 2 : fastest * (scan - SCAN_START / 2);
}

export function lightLeft({ after }: BeltMotion): number {
	return 1 - shareOf(after, LIGHT_AFTER);
}

export function strideAt(share: number, start: number, stop: number): number {
	const left = 1 - share;

	return glide(share) - start * GIVE_START * share * left ** 6 + stop * GIVE_STOP * share ** 6 * left ** 2;
}

export function yearLeft({ reveal }: BeltMotion): number {
	return 1 - shareOf(reveal, REVEAL.year);
}

function travelOn(motion: BeltMotion, travel: Travel, milliseconds: number): void {
	const { from, speed, to, length } = travel;

	travel.passed = Math.min(length, travel.passed + milliseconds);

	const share = travel.passed / length;
	const left = 1 - share;
	const stop = 1 / Math.max(1, Math.abs(to - from));
	const position = mix(from, to, strideAt(share, speed === 0 ? stop : 0, stop)) + speed * length * share * left * left;

	motion.speed = milliseconds > 0 ? (position - motion.position) / milliseconds : motion.speed;
	motion.position = position;

	if (travel.passed === length) {
		motion.position = to;
		motion.speed = 0;
		motion.travel = null;
	}
}

function fill(share: number, length: number, milliseconds: number): [share: number, left: number] {
	const needed = (1 - share) * length;

	return needed <= milliseconds ? [1, milliseconds - needed] : [share + milliseconds / length, 0];
}

function showOn(motion: BeltMotion, milliseconds: number): void {
	const { travel, held, position } = motion;
	const goal = travel?.to ?? (held || motion.shown === NOTHING ? motion.shown : Math.round(position));
	const leaving = goal !== motion.shown || (held && Math.abs(position - motion.shown) > LOOSE);
	const known = motion.seen.has(goal);
	let left = milliseconds;

	motion.out = clamp(motion.out + (leaving ? milliseconds / OUT_MILLISECONDS : -milliseconds / BACK_MILLISECONDS));

	const gone = motion.out === 1 || motion.shown === NOTHING;
	const near = travel === null || travel.length - travel.passed <= (known ? KNOWN_OVERLAP_MILLISECONDS : OVERLAP_MILLISECONDS);

	if (goal !== motion.shown && gone && near) {
		const tube = motion.shown === NOTHING;

		Object.assign(motion, { shown: goal, scan: known ? 1 : 0, dark: tube ? 0 : 1, tube, switchedOn: false, picture: 0, out: 0, after: known ? 1 : motion.after });
		left = 0;
	} else if (motion.shown !== NOTHING && motion.scan < 1 && !leaving) {
		[motion.scan, left] = fill(motion.scan, motion.scanLength, left);
		motion.after = 0;
		motion.arm = scanShare(motion);
	} else {
		motion.after = Math.min(1, motion.after + milliseconds / AFTER_MILLISECONDS);

		if (leaving || motion.after > RAISE_FROM) {
			motion.arm = motion.arm < ARM_CALM ? 0 : motion.arm * Math.exp(-milliseconds / RAISE_MILLISECONDS);
		}
	}

	const back = known && travel !== null && travel.passed >= RETURN_MILLISECONDS;
	const scanning = (1 - motion.scan) * motion.scanLength > EARLY_MILLISECONDS;
	const away = held || (!back && (leaving || scanning));

	motion.look = clamp(motion.look + (away ? -milliseconds / PULL_MILLISECONDS : milliseconds / GLIDE_MILLISECONDS));

	if (motion.shown === NOTHING || motion.scan < 1 || leaving) {
		return;
	}

	[motion.dark, left] = fill(motion.dark, DARK_MILLISECONDS, left);

	const arrived = motion.look === 1 || (!motion.tube && !motion.trips);

	if (motion.dark === 1 && !motion.switchedOn && !held && arrived) {
		switchOn(motion, 0);
	}

	if (motion.switchedOn) {
		[motion.picture] = fill(motion.picture, motion.tube ? PICTURE_MILLISECONDS : FADE_MILLISECONDS, left);
	}
}

interface Spring {
	gain: number;
	stiffness: number;
	damping: number;
	most: number;
}

function swing({ gain, stiffness, damping, most }: Spring, tilt: number, tiltSpeed: number, pull: number, milliseconds: number): [tilt: number, tiltSpeed: number] {
	for (let left = milliseconds; left > 0; left -= SPRING_MILLISECONDS) {
		const step = Math.min(left, SPRING_MILLISECONDS);

		tiltSpeed += ((pull * gain - tilt) * stiffness - tiltSpeed * damping) * step;
		tilt = clamp(tilt + tiltSpeed * step, -most, most);
	}

	return [tilt, tiltSpeed];
}

function settled(tilt: number, tiltSpeed: number, calm: number): boolean {
	return Math.abs(tilt) < calm && Math.abs(tiltSpeed) < calm / 60;
}

export function advanceBelt(motion: BeltMotion, milliseconds: number, opening: boolean): void {
	const before = motion.speed;

	if (opening) {
		motion.reveal = Math.min(REVEAL.end, motion.reveal + milliseconds);

		if (motion.shown === NOTHING && motion.travel === null && motion.reveal >= REVEAL.start) {
			motion.scanLength = REVEAL.scan;
			motion.travel = { from: motion.position, speed: 0, to: 0, length: REVEAL.ride, passed: 0 };
		}
	}

	if (motion.travel) {
		travelOn(motion, motion.travel, milliseconds);
	}

	if (motion.reveal > 0) {
		showOn(motion, milliseconds);
	}

	const moving = motion.held || motion.travel !== null;
	const pull = milliseconds > 0 ? (before - motion.speed) / milliseconds : 0;

	if (moving || motion.lean !== 0) {
		[motion.lean, motion.leanSpeed] = swing(LEAN, motion.lean, motion.leanSpeed, pull, milliseconds);
	}

	if (moving || motion.slosh !== 0) {
		[motion.slosh, motion.sloshSpeed] = swing(SLOSH, motion.slosh, motion.sloshSpeed, pull, milliseconds);
	}

	if (!moving && settled(motion.lean, motion.leanSpeed, LEAN_CALM)) {
		motion.lean = 0;
		motion.leanSpeed = 0;
	}

	if (!moving && settled(motion.slosh, motion.sloshSpeed, SLOSH_CALM)) {
		motion.slosh = 0;
		motion.sloshSpeed = 0;
	}

	const wanted = moving ? BELT_STIR : SLOW_STIR;
	const share = 1 - Math.exp(-milliseconds / (wanted > motion.stir ? 120 : CALM_MILLISECONDS));

	motion.stir = mix(motion.stir, wanted, share);
	motion.clock += milliseconds;
	motion.phase = (motion.phase + (motion.stir * milliseconds) / 1000) % 1;
}
