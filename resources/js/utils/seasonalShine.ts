const STORAGE_KEY = 'seasonal-shine';

let taken = false;

export function takeSeasonalShine(): boolean {
	if (taken) {
		return false;
	}

	taken = true;

	try {
		const seen = window.sessionStorage.getItem(STORAGE_KEY) !== null;

		window.sessionStorage.setItem(STORAGE_KEY, '1');

		return !seen;
	} catch {
		return true;
	}
}
