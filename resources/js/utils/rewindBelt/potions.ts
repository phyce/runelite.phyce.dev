import { REMOVALS_KEY } from '@/utils/rewind';

export const POTIONS = ['mal', 'lll', 'aaa', 'mml', 'aal', 'mmm', 'lla', 'mma', 'llm', 'aam'] as const;

export type PotionName = (typeof POTIONS)[number];

export function potionsFor(keys: readonly string[]): (PotionName | null)[] {
	let filled = 0;

	return keys.map((key) => {
		if (key === REMOVALS_KEY) {
			return null;
		}

		filled += 1;

		return POTIONS[(filled - 1) % POTIONS.length];
	});
}
