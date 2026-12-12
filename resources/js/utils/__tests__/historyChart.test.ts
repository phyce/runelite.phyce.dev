import { describe, expect, it } from 'vitest';
import { pointerLeadsDrag, pointerMayStartDrag } from '@/utils/historyChart';

describe('the pointer that leads a History chart drag', () => {
	it('lets a first finger start a drag and keeps a second finger out of it', () => {
		expect(pointerMayStartDrag(null, 1)).toBe(true);
		expect(pointerMayStartDrag(1, 2)).toBe(false);
	});

	it('lets the leading pointer press again when its lift was lost', () => {
		expect(pointerMayStartDrag(1, 1)).toBe(true);
	});

	it('keeps a two-finger touch on the first finger until that finger lifts', () => {
		let leader: number | null = null;
		const followed: number[] = [];
		const press = (pointerId: number): void => {
			if (pointerMayStartDrag(leader, pointerId)) {
				leader = pointerId;
			}
		};
		const move = (pointerId: number): void => {
			if (pointerLeadsDrag(leader, pointerId)) {
				followed.push(pointerId);
			}
		};
		const lift = (pointerId: number): void => {
			if (pointerLeadsDrag(leader, pointerId)) {
				leader = null;
			}
		};

		press(1);
		move(1);
		press(2);
		move(2);
		move(1);
		lift(2);

		expect(leader).toBe(1);

		move(1);
		lift(1);
		move(2);

		expect(leader).toBeNull();
		expect(followed).toEqual([1, 1, 1]);
	});

	it('follows and ends the drag only for the pointer that started it', () => {
		expect(pointerLeadsDrag(1, 1)).toBe(true);
		expect(pointerLeadsDrag(1, 2)).toBe(false);
		expect(pointerLeadsDrag(null, 1)).toBe(false);
	});
});
