import { RIG_SINK, mastSpot, viewAt } from '@/utils/rewindFleet/camera';
import type { FleetFit, FleetView } from '@/utils/rewindFleet/camera';
import type { FleetPlan } from '@/utils/rewindFleet/cargo';
import { moodAt } from '@/utils/rewindFleet/mood';
import type { FleetMood } from '@/utils/rewindFleet/mood';
import type { FleetPainter, MeshLook, Tint } from '@/utils/rewindFleet/painter';
import {
	CARD,
	LANTERN,
	SPAR,
	createClothMaker,
	flatBrightness,
} from '@/utils/rewindFleet/sail';
import { seaShift } from '@/utils/rewindFleet/sea';
import {
	BEAT_MILLISECONDS,
	OPENING,
	framesAt,
	nearness,
	sailAt,
	swayAt,
} from '@/utils/rewindFleet/timeline';
import type { FleetMotion, SailState } from '@/utils/rewindFleet/timeline';
import {
	CIRCLE,
	GULL_BOATS,
	LANE,
	OWN_BOAT,
	YEAR,
	berth,
	bystanders,
	sideOf,
	sights,
} from '@/utils/rewindFleet/waters';
import type { Mooring } from '@/utils/rewindFleet/waters';
import { chance, clamp, glide, mix, shareOf } from '@/utils/rewindScene/easing';
import {
	carry,
	chain,
	move,
	stretch,
	turnX,
	turnY,
	turnZ,
} from '@/utils/rewindScene/matrix';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import { pointOnCard, projectCard } from '@/utils/rewindScene/projection';
import type { CardProjection } from '@/utils/rewindScene/projection';

export interface ShownCard {
	index: number;
	matrix: number[];
}

interface Boat extends Mooring {
	key: number;
	index: number | null;
	near: number;
	sail: SailState;
	away: number;
}

interface Air {
	mood: FleetMood;
	beat: number;
	place: (matrix: Matrix) => Matrix;
	near: MeshLook;
	cloth: MeshLook;
	far: MeshLook;
	beam: MeshLook;
	lamp: MeshLook;
}

const ROLLED = -1;
const ROLLED_SAIL: SailState = { amount: 0, past: 0 };
const FURTHEST = 12500;
const DETAILED = 7500;
const FOAM_FRAMES = 4;
const DIGITS = [0, 1, 2, 3];
const DIGIT_WIDTH = 284;
const FLAP_PAUSE_MILLISECONDS = 2600;
const FLAP_MILLISECONDS = 1440;
const GULL_FLIGHT_SECONDS = 1.6;
const GULL_START_SECONDS = 0.09;
const GULL_SIZE = 2.1;
const GULL_HEADING = { resting: 0.7, leaving: 2.1 };
const MASTHEAD = 760;
const GLOW_REACH = 820;
const GLOW_TONE: Vector = [1.5, 0.92, 0.38];
const CLOTH_GLOW_TONE: Vector = [0.72, 0.47, 0.22];
const SEA_GLOW_TONE: Vector = [0.4, 0.23, 0.08];
const SEA_GLOW_REACH = 900;
const BEACON_REACH = 460;
const BEACON_TONE: Vector = [2.6, 1.9, 0.8];
const NOWHERE = 1e7;
const STARS = 90;
const WAITING_YAW_SPAN = [0.3, 0.95] as const;

function lookOf(mood: FleetMood, tint: Vector): MeshLook {
	return {
		tint: [...tint, 1] as unknown as Tint,
		haze: mood.haze,
		hazeRange: mood.hazeRange,
	};
}

function boatsInSight(
	fit: FleetFit,
	motion: FleetMotion,
	others: Mooring[],
	eye: Vector,
): Boat[] {
	const own = motion.sails.map((_, index): Boat => {
		const mooring = berth(index);
		const [, y, z] = mooring.at;

		return {
			key: index,
			index,
			at: [mastSpot(fit, index), y, z],
			turn:
				mooring.turn *
				glide(shareOf(index - motion.place, WAITING_YAW_SPAN)),
			near: nearness(motion, index),
			sail: sailAt(motion, index),
			away: eye[2] - z,
		};
	});
	const rest = others.map(
		({ at, turn }, index): Boat => ({
			key: 100 + index,
			index: null,
			at,
			turn,
			near: 0,
			sail: ROLLED_SAIL,
			away: eye[2] - at[2],
		}),
	);

	return [...own, ...rest].filter(
		({ away }) => away > -300 && away < FURTHEST,
	);
}

function rocking(
	{ motion: sway, boat }: FleetPlan,
	clock: number,
	key: number,
	turn: number,
	amount: number,
): Matrix {
	const { roll, pitch, lift } = swayAt(
		sway,
		clock + chance(key) * sway.length,
	);

	return chain(
		move(0, lift * 2 * amount, 0),
		turnY(turn + boat.broad),
		turnX(pitch * 1.5 * amount),
		turnZ(roll * 1.7 * amount),
		turnY(-boat.broad),
	);
}

export function rigPlace(
	plan: FleetPlan,
	{ at, turn, near, key }: Boat,
	clock: number,
): Matrix {
	return chain(
		move(at[0], -plan.boat.depth - RIG_SINK * near, at[2]),
		rocking(plan, clock, key, turn, 1 - near),
	);
}

function hullPlace(
	plan: FleetPlan,
	{ at, turn, near, key }: Boat,
	clock: number,
): Matrix {
	return chain(
		move(at[0], -plan.boat.depth, at[2]),
		rocking(plan, clock, key, turn, mix(1, 0.45, near)),
	);
}

export type FleetScene = (fit: FleetFit, motion: FleetMotion) => ShownCard[];

export function createFleetScene(
	painter: FleetPainter,
	plan: FleetPlan,
	count: number,
): FleetScene {
	const { boat: shape, clips, beacon } = plan;
	const makeCloth = createClothMaker(shape);
	const foldLight = flatBrightness(shape);
	const others = bystanders(count);
	const around = sights(count);
	let rolledFor: FleetFit | null = null;

	function paintCloth(
		boat: Boat,
		rig: Matrix,
		fit: FleetFit,
		motion: FleetMotion,
		view: FleetView,
		look: MeshLook,
	): CardProjection | null {
		const { index, sail, near } = boat;

		if (index === null || sail.amount === 0) {
			painter.drawCloth(ROLLED, chain(view.view.matrix, rig), look);

			return null;
		}

		const cloth = chain(
			rig,
			move(CARD.left + fit.sheet.wide / 2, CARD.top, CARD.front),
		);
		const place = chain(view.view.matrix, cloth);
		const corners = [-0.5, 0.5].flatMap((side) =>
			[0, -1].map((down) =>
				carry(place, [side * fit.sheet.wide, down * fit.sheet.tall, 0]),
			),
		);
		const ahead = corners.every(([, , away]) => away > view.view.near);
		const card = ahead ? projectCard(fit, view.view, cloth) : null;
		const calm =
			sail.amount === 1 ? Math.min(1, sail.past / 900) * near : 0;

		painter.hangCloth(index, makeCloth(fit.sheet, sail, motion.clock));
		painter.drawCloth(index, chain(view.view.matrix, rig), {
			...look,
			card: card && {
				fromPicture: card.fromPicture,
				shape: [
					fit.card.width / 2,
					fit.card.height / 2,
					fit.radius,
					card.pixel,
				],
				folds: [foldLight, mix(0.7, 0.1, calm), 0.5 * (1 - calm), 1],
			},
		});

		return card;
	}

	function paintBoat(
		boat: Boat,
		fit: FleetFit,
		motion: FleetMotion,
		view: FleetView,
		air: Air,
	): CardProjection | null {
		const { place, near: look, cloth, lamp, mood, beat } = air;
		const rig = rigPlace(plan, boat, motion.clock);
		const hull = hullPlace(plan, boat, motion.clock);
		const reach = CARD.left + fit.sheet.wide;
		const yardLength = SPAR.before + reach + SPAR.after;
		const yard = place(
			chain(
				rig,
				move(-SPAR.before, SPAR.height, SPAR.front - 5),
				stretch(yardLength / shape.yard, 1, 1),
			),
		);
		const boom = (reach + 24) / shape.boom;
		const [low, high] = shape.sheet;
		const slope = (reach + 24 - shape.boom) / (high - low);
		const drop = (RIG_SINK * boat.near) / (high - low);
		const detailed = boat.away < DETAILED;

		painter.drawMesh('hull', 'all', place(hull), look);
		painter.drawMesh('mast', 'all', place(rig), look);
		painter.drawMesh(
			'boom',
			'all',
			place(chain(rig, stretch(boom, 1, 1))),
			look,
		);
		painter.drawMesh('yard', 'all', yard, look);

		const card = paintCloth(boat, rig, fit, motion, view, cloth);

		if (boat.sail.amount < 0.03) {
			painter.drawMesh('ties', 'all', yard, look);
		}

		if (detailed) {
			const lantern = place(
				chain(
					rig,
					move(LANTERN.x, LANTERN.y, LANTERN.z),
					stretch(LANTERN.size, LANTERN.size, LANTERN.size),
				),
			);

			painter.drawMesh(
				'sheet',
				'all',
				place(
					chain(hull, [
						1,
						slope,
						0,
						-slope * low,
						0,
						1 - drop,
						0,
						drop * low,
						0,
						0,
						1,
						0,
					]),
				),
				look,
			);
			painter.drawMesh('lantern', 'all', lantern, look);
			painter.drawMesh('lantern', 'glass', lantern, lamp);
			painter.drawMesh('lid', 'all', place(hull), { unseen: true });
			painter.drawMesh(
				'foam',
				'all',
				place(chain(move(boat.at[0], 3, boat.at[2]), turnY(boat.turn))),
				{
					...look,
					glow: undefined,
					frames: [
						(beat + boat.key) % FOAM_FRAMES,
						(beat + boat.key) % FOAM_FRAMES,
						0,
					],
				},
			);
		} else if (mood.lantern > 0) {
			painter.drawMesh(
				'lantern',
				'glass',
				place(
					chain(
						rig,
						move(LANTERN.x, LANTERN.y, LANTERN.z),
						stretch(2.4, 2.4, 2.4),
					),
				),
				lamp,
			);
		}

		return card;
	}

	function paintSea(boats: Boat[], eye: Vector, { mood, beat }: Air): void {
		const nearest = [...boats].sort(
			(first, second) => Math.abs(first.away) - Math.abs(second.away),
		);
		const shaded = [0, 1].flatMap((spot) => {
			const boat = nearest[spot];

			return boat
				? [
						boat.at[0] + 110,
						boat.at[2] - 90,
						mix(0.68, 0.85, mood.stars),
						0,
					]
				: [NOWHERE, NOWHERE, 1, 0];
		});
		const lamps = [0, 1, 2, 3].flatMap((spot) => {
			const boat = nearest[spot];

			return boat
				? [
						boat.at[0] + LANTERN.x,
						boat.at[2] + 60,
						SEA_GLOW_REACH,
						mood.lantern,
					]
				: [NOWHERE, NOWHERE, 1, 0];
		});
		const banks = around
			.filter(({ shallows, at }) => shallows && eye[2] - at[2] > -1500)
			.slice(0, 2);
		const shallows = [0, 1].flatMap((spot) => {
			const bank = banks[spot];

			return bank
				? [bank.at[0], bank.at[2], bank.shallows ?? 0, 0]
				: [NOWHERE, NOWHERE, 0, 0];
		});

		painter.drawSea({
			beat,
			shift: seaShift(eye),
			shadows: shaded,
			shallows,
			lamps,
			lampTone: SEA_GLOW_TONE,
			tint: mood.seaTint,
			haze: mood.haze,
			hazeRange: mood.hazeRange,
		});
	}

	function paintSights(
		eye: Vector,
		{ place, far, beam, mood }: Air,
		clear: boolean,
	): void {
		around
			.filter(
				({ at }) => eye[2] - at[2] > -900 && eye[2] - at[2] < FURTHEST,
			)
			.forEach(({ mesh, at, turn, size, lamp }) => {
				const spot = place(
					chain(move(...at), turnY(turn), stretch(size, size, size)),
				);

				painter.drawMesh(mesh, 'all', spot, {
					...(lamp ? beam : far),
					clear,
				});

				if (lamp && !clear) {
					painter.drawMesh(mesh, 'lamp', spot, {
						...far,
						tint: [
							1 + mood.lantern * 2,
							1 + mood.lantern * 1.6,
							1 + mood.lantern * 0.5,
							1 - mood.lantern,
						],
					});
				}
			});
	}

	function paintYear(
		fit: FleetFit,
		{ clock, opening }: FleetMotion,
		{ place, beat, near }: Air,
	): void {
		const parting = glide(shareOf(opening, OPENING.parting));

		if (parting === 1) {
			return;
		}

		const { ahead, turn, size } = YEAR;
		const middle = sideOf(0) * LANE.side + fit.closed.across;

		for (const digit of DIGITS) {
			const across = (digit - 1.5) * DIGIT_WIDTH * size;
			const push = parting * (digit < 2 ? -1 : 1);
			const spot = move(
				middle + across + push * 620,
				0,
				ahead - across * 0.1 + parting * 260,
			);
			const ripple = (beat + digit) % FOAM_FRAMES;

			painter.drawMesh(
				'year',
				String(digit),
				place(
					chain(
						spot,
						move(
							0,
							Math.sin(clock / 900 + digit * 1.7) * 7 -
								56 * size -
								parting * 46,
							0,
						),
						turnY(turn + push * 0.8),
						turnZ(
							Math.sin(clock / 1100 + digit * 2.1) * 0.05 -
								push * 0.62,
						),
						turnX(-0.16 + Math.sin(clock / 1000 + digit) * 0.03),
						stretch(size, size, size),
					),
				),
			);
			painter.drawMesh(
				'ring',
				'all',
				place(
					chain(
						spot,
						move(0, 5 - parting * 60, 0),
						stretch(
							size * (1.1 + ripple * 0.05),
							1,
							size * (1.1 + ripple * 0.08),
						),
					),
				),
				near,
			);
		}
	}

	function paintGulls(
		boats: Boat[],
		motion: FleetMotion,
		{ place, mood }: Air,
	): void {
		const look: MeshLook = {
			tint: [...mood.boatTint, 0] as unknown as Tint,
		};
		const round = (motion.clock / CIRCLE.time) * Math.PI * 2 - 1.2;
		const flap = motion.clock % FLAP_PAUSE_MILLISECONDS;

		painter.drawMesh(
			'circling',
			'all',
			place(
				chain(
					move(
						CIRCLE.at[0] + Math.cos(round) * CIRCLE.reach[0],
						CIRCLE.at[1] + Math.sin(round * 2) * CIRCLE.reach[1],
						CIRCLE.at[2] -
							motion.place * LANE.step +
							Math.sin(round) * CIRCLE.reach[2],
					),
					turnY(-round),
					turnZ(0.3),
					stretch(CIRCLE.size, CIRCLE.size, CIRCLE.size),
					move(0, -250, 0),
				),
			),
			{
				tint: [...mood.gullTint, 0] as unknown as Tint,
				frames: framesAt(
					clips.circling.flap,
					flap < FLAP_MILLISECONDS ? flap : 0,
					true,
				),
			},
		);

		for (const boat of boats) {
			if (
				boat.index === null ||
				!GULL_BOATS.includes(boat.index) ||
				boat.index < motion.place - 0.5
			) {
				continue;
			}

			const { amount, past } = motion.sails[boat.index];
			const early =
				boat.index === 0
					? shareOf(motion.opening, [
							OPENING.gullLeaves,
							OPENING.sail,
						]) * GULL_START_SECONDS
					: 0;
			const seconds =
				early + amount * GULL_START_SECONDS * 4.6 + past / 1000;
			const rig = rigPlace(plan, boat, motion.clock);

			if (seconds === 0) {
				painter.drawMesh(
					'gull',
					'all',
					place(
						chain(
							rig,
							move(0, MASTHEAD, 0),
							turnY(GULL_HEADING.resting),
							stretch(GULL_SIZE, GULL_SIZE, GULL_SIZE),
						),
					),
					{
						...look,
						frames: framesAt(clips.gull.stand, motion.clock, true),
					},
				);
			} else if (
				seconds < GULL_FLIGHT_SECONDS &&
				!(boat.index === 0 && motion.place > 0.2)
			) {
				const { leave } = clips.leaving;
				const { length, loop = length } = leave;
				const [x, y, z] = carry(rig, [0, MASTHEAD, 0]);
				const time = seconds * 1000;

				painter.drawMesh(
					'leaving',
					'all',
					place(
						chain(
							move(
								x + seconds * 260 + seconds * seconds * 760,
								y +
									seconds * 40 -
									seconds * seconds * 290 +
									seconds ** 3 * 80,
								z - seconds * 200 - seconds * seconds * 1100,
							),
							turnY(
								mix(
									GULL_HEADING.resting,
									GULL_HEADING.leaving,
									glide(clamp(seconds * 2)),
								),
							),
							turnX(-0.1),
							stretch(GULL_SIZE, GULL_SIZE, GULL_SIZE),
							move(0, -168, 0),
						),
					),
					{
						...look,
						frames: framesAt(
							leave,
							time < length
								? time
								: length - loop + ((time - length) % loop),
							false,
						),
					},
				);
			}
		}
	}

	function paintStars({ view, eye }: FleetView, { mood }: Air): void {
		if (mood.stars === 0) {
			return;
		}

		const { focal } = view;

		painter.drawDrops(
			Array.from({ length: STARS }, (_, star) => {
				const bright = 0.45 + chance(star + 300) * 0.55;

				return [
					eye[0] + (chance(star) - 0.5) * 40000,
					eye[1] + 700 + chance(star + 100) ** 1.4 * 15000,
					eye[2] - 30000,
					((star % 7 === 0 ? 2.6 : 1.5) * 30000) / focal,
					0.85,
					0.89,
					1,
					bright * mood.stars,
				];
			}).flat(),
		);
	}

	function paintOwnBoat(
		{ eye, tip: depth }: FleetView,
		{ clock, rush }: FleetMotion,
		{ place, near }: Air,
	): void {
		const { mesh, turn, size, tilt, tip, away } = OWN_BOAT;
		const { roll, pitch } = swayAt(plan.motion, clock + 700);

		painter.drawMesh(
			mesh,
			'all',
			place(
				chain(
					move(
						eye[0],
						eye[1] + depth + Math.sin(clock / 160) * rush * 7,
						eye[2] - away,
					),
					turnZ(roll * 2.2),
					turnX(
						tilt +
							pitch * 1.2 +
							rush * 0.05 +
							Math.sin(clock / 190) * rush * 0.012,
					),
					turnY(turn),
					stretch(size, size, size),
					move(-tip[0], -tip[1], -tip[2]),
				),
			),
			{ ...near, glow: undefined },
		);
	}

	return (fit, motion) => {
		const share = count > 1 ? motion.place / (count - 1) : 0;
		const mood = moodAt(share);
		const view = viewAt(fit, motion, shape.depth);
		const glow = [LANTERN.x, LANTERN.y - 40, LANTERN.z + 40, GLOW_REACH];
		const glowTone = (tone: Vector): Vector =>
			tone.map((channel) => channel * mood.lantern) as unknown as Vector;
		const air: Air = {
			mood,
			beat: Math.floor(motion.clock / BEAT_MILLISECONDS),
			place: (matrix) => chain(view.view.matrix, matrix),
			near: {
				...lookOf(mood, mood.boatTint),
				glow,
				glowTone: glowTone(GLOW_TONE),
			},
			cloth: {
				...lookOf(mood, mood.clothTint),
				glow,
				glowTone: glowTone(CLOTH_GLOW_TONE),
			},
			far: lookOf(mood, mood.farTint),
			beam: {
				...lookOf(mood, mood.farTint),
				glow: [...beacon, BEACON_REACH],
				glowTone: glowTone(BEACON_TONE),
			},
			lamp: {
				tint: [
					1 + mood.lantern * 0.9,
					1 + mood.lantern * 0.75,
					1 + mood.lantern * 0.3,
					0,
				],
			},
		};

		if (rolledFor !== fit) {
			rolledFor = fit;
			painter.hangCloth(ROLLED, makeCloth(fit.sheet, ROLLED_SAIL, 0));
		}

		const boats = boatsInSight(fit, motion, others, view.eye);
		const cards: ShownCard[] = [];

		painter.begin(view.view, mood.sky);

		for (const boat of boats) {
			const card = paintBoat(boat, fit, motion, view, air);

			if (!card || boat.index === null) {
				continue;
			}

			const corners = [
				[0, 0],
				[fit.card.width, 0],
				[0, fit.card.height],
				[fit.card.width, fit.card.height],
			].map(([x, y]) => pointOnCard(card, x, y));
			const xs = corners.map(([x]) => x + fit.card.left);

			if (Math.max(...xs) > 0 && Math.min(...xs) < fit.width) {
				cards.push({ index: boat.index, matrix: card.matrix });
			}
		}

		paintSea(boats, view.eye, air);
		paintSights(view.eye, air, false);

		if (motion.place < 0.2) {
			paintYear(fit, motion, air);
		}

		paintGulls(boats, motion, air);
		paintOwnBoat(view, motion, air);
		paintStars(view, air);
		paintSights(view.eye, air, true);

		return cards;
	};
}
