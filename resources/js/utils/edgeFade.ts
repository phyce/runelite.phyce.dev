export interface EdgeFades {
	start: number;
	end: number;
}

export interface ScrollBox {
	scrollLeft: number;
	scrollWidth: number;
	clientWidth: number;
}

const PRECISION = 1000;

export function fadeStrength(distance: number, ramp: number): number {
	if (!(ramp > 0)) {
		return distance > 0 ? 1 : 0;
	}

	return Math.min(Math.max(distance / ramp, 0), 1);
}

export function edgeFades(box: ScrollBox, ramp: number): EdgeFades {
	const overflow = Math.max(0, box.scrollWidth - box.clientWidth);
	const offset = Math.min(Math.max(box.scrollLeft, 0), overflow);

	return { start: fadeStrength(offset, ramp), end: fadeStrength(overflow - offset, ramp) };
}

export function remInPixels(rem: number): number {
	return rem * (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16);
}

export function edgeFadeWriter(element: HTMLElement, startProperty: string, endProperty: string): (fades: EdgeFades) => void {
	let start = Number.NaN;
	let end = Number.NaN;

	return (fades) => {
		const nextStart = Math.round(fades.start * PRECISION) / PRECISION;
		const nextEnd = Math.round(fades.end * PRECISION) / PRECISION;

		if (nextStart !== start) {
			start = nextStart;
			element.style.setProperty(startProperty, String(nextStart));
		}

		if (nextEnd !== end) {
			end = nextEnd;
			element.style.setProperty(endProperty, String(nextEnd));
		}
	};
}
