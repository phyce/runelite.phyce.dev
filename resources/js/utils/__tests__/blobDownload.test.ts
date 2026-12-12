import { describe, expect, it } from 'vitest';
import {
	downloadFileName,
	fileNameFromAddress,
	fileNameFromDisposition,
} from '@/utils/blobDownload';

describe('the file name in a Content-Disposition header', () => {
	it('reads a quoted name', () => {
		expect(
			fileNameFromDisposition(
				'attachment; filename="quest-helper-installs-full.json"',
			),
		).toBe('quest-helper-installs-full.json');
		expect(
			fileNameFromDisposition(
				'attachment;filename="quest-helper-installs-2026-11-08-to-2026-12-07.json"',
			),
		).toBe('quest-helper-installs-2026-11-08-to-2026-12-07.json');
	});

	it('reads an unquoted name up to the next parameter', () => {
		expect(
			fileNameFromDisposition('attachment; filename=installs.json'),
		).toBe('installs.json');
		expect(
			fileNameFromDisposition(
				'attachment; filename = installs.json ; size=28472',
			),
		).toBe('installs.json');
		expect(
			fileNameFromDisposition('ATTACHMENT; FILENAME=Installs.JSON'),
		).toBe('Installs.JSON');
	});

	it('gives nothing when the header or its name is missing or empty', () => {
		expect(fileNameFromDisposition(null)).toBeNull();
		expect(fileNameFromDisposition(undefined)).toBeNull();
		expect(fileNameFromDisposition('')).toBeNull();
		expect(fileNameFromDisposition('attachment')).toBeNull();
		expect(fileNameFromDisposition('attachment; filename=""')).toBeNull();
		expect(fileNameFromDisposition('attachment; size=10')).toBeNull();
		expect(fileNameFromDisposition('attachment; filename="  "')).toBeNull();
	});

	it('keeps odd characters inside quotes and undoes backslash escapes', () => {
		expect(
			fileNameFromDisposition(
				'attachment; filename="Quest \\"Helper\\"; v2 (final) #1.json"; size=3',
			),
		).toBe('Quest "Helper"; v2 (final) #1.json');
		expect(
			fileNameFromDisposition(
				'attachment; filename="it\'s 100% [ok].json"',
			),
		).toBe("it's 100% [ok].json");
	});

	it('prefers the encoded name and decodes it', () => {
		expect(
			fileNameFromDisposition(
				'attachment; filename="ete.json"; filename*=UTF-8\'\'%C3%A9t%C3%A9%20plugin.json',
			),
		).toBe('été plugin.json');
		expect(
			fileNameFromDisposition(
				"attachment; filename*=iso-8859-1'en'caf%E9.json",
			),
		).toBe('café.json');
	});

	it('falls back to the plain name when the encoded one cannot be read', () => {
		expect(
			fileNameFromDisposition(
				'attachment; filename*=UTF-8\'\'%E0%A4%A.json; filename="plain.json"',
			),
		).toBe('plain.json');
		expect(
			fileNameFromDisposition(
				'attachment; filename*=no-quotes.json; filename="plain.json"',
			),
		).toBe('plain.json');
	});

	it('drops folders and control characters from the name', () => {
		expect(
			fileNameFromDisposition('attachment; filename="../../secret.json"'),
		).toBe('secret.json');
		expect(
			fileNameFromDisposition(
				'attachment; filename="..\\\\..\\\\x.json"',
			),
		).toBe('x.json');
		expect(
			fileNameFromDisposition(
				'attachment; filename="a\u0007b\u007f.json"',
			),
		).toBe('ab.json');
		expect(fileNameFromDisposition('attachment; filename=".."')).toBeNull();
	});
});

describe('the file name taken from the address', () => {
	it('joins the path after its first part and adds the extension', () => {
		expect(
			fileNameFromAddress('/plugin/quest-helper/installs/full', 'json'),
		).toBe('quest-helper-installs-full.json');
		expect(
			fileNameFromAddress(
				'https://runelite.phyce.net/plugin/quest-helper/installs/2026-11-08-to-2026-12-07?x=1#top',
				'json',
			),
		).toBe('quest-helper-installs-2026-11-08-to-2026-12-07.json');
	});

	it('makes odd characters safe and keeps an extension that is already there', () => {
		expect(
			fileNameFromAddress('/plugin/a%20b%2Fc/installs/full', 'json'),
		).toBe('a-b-c-installs-full.json');
		expect(
			fileNameFromAddress('/plugin/%E0%A4%A/installs/full', 'json'),
		).toBe('E0-A4-A-installs-full.json');
		expect(fileNameFromAddress('/api/openapi.json', 'json')).toBe(
			'openapi.json',
		);
		expect(fileNameFromAddress('/report', '')).toBe('report');
	});

	it('still gives a name for an address without a path', () => {
		expect(fileNameFromAddress('/', 'json')).toBe('download.json');
		expect(fileNameFromAddress('https://runelite.phyce.net', '')).toBe(
			'download',
		);
	});
});

describe('the name a download is saved under', () => {
	it('uses the header when it names the file and the address otherwise', () => {
		expect(
			downloadFileName(
				'attachment; filename="quest-helper-installs-full.json"',
				'/plugin/other/installs/full',
				'json',
			),
		).toBe('quest-helper-installs-full.json');
		expect(
			downloadFileName(
				null,
				'/plugin/quest-helper/installs/full',
				'json',
			),
		).toBe('quest-helper-installs-full.json');
		expect(
			downloadFileName(
				'attachment',
				'/plugin/quest-helper/installs/full',
				'json',
			),
		).toBe('quest-helper-installs-full.json');
	});
});
