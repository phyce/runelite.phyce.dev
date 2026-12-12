export function searchWords(text: string): string[] {
	return text
		.toLowerCase()
		.split(/\s+/)
		.filter((word) => word !== '');
}

export function holdsEveryWord(haystack: string, words: readonly string[]): boolean {
	const text = haystack.toLowerCase();

	return words.every((word) => text.includes(word));
}
