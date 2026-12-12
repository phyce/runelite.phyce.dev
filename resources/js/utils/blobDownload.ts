const REVOKE_DELAY_MILLISECONDS = 40_000;

export type BlobDownloadResult = 'saved' | 'failed' | 'aborted';

const PARAMETER_PATTERN =
	/(?:^|;)\s*([^\s=;]+)\s*=\s*("(?:[^"\\]|\\.)*"|[^;]*)/g;
const EXTENDED_VALUE_PATTERN = /^([^']*)'[^']*'(.*)$/;

function withoutControlCharacters(text: string): string {
	return Array.from(text)
		.filter((character) => {
			const code = character.codePointAt(0) ?? 0;

			return code >= 32 && code !== 127;
		})
		.join('');
}

function dispositionParameters(header: string): Map<string, string> {
	const parameters = new Map<string, string>();

	for (const match of header.matchAll(PARAMETER_PATTERN)) {
		const name = match[1].toLowerCase();
		const raw = match[2].trim();
		const value =
			raw.startsWith('"') && raw.endsWith('"') && raw.length > 1
				? raw.slice(1, -1).replace(/\\(.)/g, '$1')
				: raw;

		if (!parameters.has(name)) {
			parameters.set(name, value);
		}
	}

	return parameters;
}

function decodeExtendedValue(value: string): string | null {
	const match = EXTENDED_VALUE_PATTERN.exec(value);

	if (!match) {
		return null;
	}

	const charset = match[1].toLowerCase();
	const encoded = match[2];

	try {
		if (charset === 'utf-8') {
			return decodeURIComponent(encoded);
		}

		if (charset === 'iso-8859-1') {
			return encoded.replace(/%([0-9a-f]{2})/gi, (_, hexadecimal: string) =>
				String.fromCharCode(Number.parseInt(hexadecimal, 16)),
			);
		}
	} catch {
		return null;
	}

	return null;
}

function cleanFileName(name: string | null | undefined): string | null {
	if (name === null || name === undefined) {
		return null;
	}

	const base = name.split(/[/\\]/).pop() ?? '';
	const cleaned = withoutControlCharacters(base).trim();

	return cleaned === '' || cleaned === '.' || cleaned === '..'
		? null
		: cleaned;
}

export function fileNameFromDisposition(
	header: string | null | undefined,
): string | null {
	if (header === null || header === undefined || header.trim() === '') {
		return null;
	}

	const parameters = dispositionParameters(header);
	const extended = parameters.get('filename*');
	const decoded =
		extended === undefined
			? null
			: cleanFileName(decodeExtendedValue(extended));

	return decoded ?? cleanFileName(parameters.get('filename'));
}

function decodeSegment(segment: string): string {
	try {
		return decodeURIComponent(segment);
	} catch {
		return segment;
	}
}

export function fileNameFromAddress(address: string, extension = ''): string {
	let segments: string[];

	try {
		segments = new URL(address, 'http://localhost').pathname
			.split('/')
			.filter((segment) => segment !== '')
			.map(decodeSegment);
	} catch {
		segments = [];
	}

	const kept = segments.length > 1 ? segments.slice(1) : segments;
	const base = kept
		.join('-')
		.replace(/[^A-Za-z0-9._-]+/g, '-')
		.replace(/^[-.]+|-+$/g, '');
	const name = base === '' ? 'download' : base;
	const suffix = extension === '' ? '' : `.${extension}`;

	return suffix === '' || name.toLowerCase().endsWith(suffix.toLowerCase())
		? name
		: `${name}${suffix}`;
}

export function downloadFileName(
	disposition: string | null | undefined,
	address: string,
	extension = '',
): string {
	return (
		fileNameFromDisposition(disposition) ??
		fileNameFromAddress(address, extension)
	);
}

function clickTemporaryLink(href: string, fileName: string): void {
	const link = document.createElement('a');

	link.href = href;
	link.download = fileName;
	link.rel = 'noopener';
	link.style.display = 'none';
	document.body.append(link);

	try {
		link.click();
	} finally {
		link.remove();
	}
}

export function startPlainDownload(address: string): void {
	clickTemporaryLink(address, '');
}

export async function saveThroughBlob(
	address: string,
	extension: string,
	signal: AbortSignal,
): Promise<BlobDownloadResult> {
	let blob: Blob;
	let disposition: string | null;

	try {
		const response = await fetch(address, {
			credentials: 'same-origin',
			signal,
		});

		if (!response.ok) {
			return 'failed';
		}

		disposition = response.headers.get('Content-Disposition');
		blob = await response.blob();
	} catch {
		return signal.aborted ? 'aborted' : 'failed';
	}

	if (signal.aborted) {
		return 'aborted';
	}

	let objectUrl: string;

	try {
		objectUrl = URL.createObjectURL(blob);
	} catch {
		return 'failed';
	}

	try {
		clickTemporaryLink(
			objectUrl,
			downloadFileName(disposition, address, extension),
		);
	} catch {
		URL.revokeObjectURL(objectUrl);

		return 'failed';
	}

	window.setTimeout(() => URL.revokeObjectURL(objectUrl), REVOKE_DELAY_MILLISECONDS);

	return 'saved';
}
