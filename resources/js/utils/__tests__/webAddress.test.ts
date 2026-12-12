import { describe, expect, it } from 'vitest';
import { webAddress } from '@/utils/webAddress';

describe('an outside web address from the plugin hub', () => {
	it('keeps an https address as written', () => {
		expect(webAddress('https://github.com/owner/repository')).toBe('https://github.com/owner/repository');
		expect(webAddress('https://discord.gg/example')).toBe('https://discord.gg/example');
	});

	it('keeps an http address as written', () => {
		expect(webAddress('http://example.com/help')).toBe('http://example.com/help');
		expect(webAddress('HTTP://Example.com')).toBe('HTTP://Example.com');
	});

	it('adds https to a bare host name with a dot, with or without a path', () => {
		expect(webAddress('github.com/i/rl-plugins')).toBe('https://github.com/i/rl-plugins');
		expect(webAddress('discord.gg/abc123')).toBe('https://discord.gg/abc123');
		expect(webAddress('www.example.co.uk')).toBe('https://www.example.co.uk');
		expect(webAddress('  example.com/support?page=1  ')).toBe('https://example.com/support?page=1');
	});

	it('gives nothing for a value that is not plainly a web address', () => {
		for (const junk of [
			'Nope1252',
			'see my discord',
			'example.com/my page',
			'javascript:alert(1)',
			'data:text/html,hello',
			'ftp://example.com',
			'name@example.com',
			'https://',
			'https://example.com/a b',
			'1.5',
			'',
			'   ',
			null,
			undefined,
		]) {
			expect(webAddress(junk)).toBeNull();
		}
	});
});
