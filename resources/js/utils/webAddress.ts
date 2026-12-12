const ADDRESS_WITH_SCHEME_PATTERN = /^https?:\/\/\S+$/i;
const ADDRESS_WITHOUT_SCHEME_PATTERN = /^(?:[a-z0-9-]+\.)+[a-z]{2,}(?:[/:?#]\S*)?$/i;

export function webAddress(value: string | null | undefined): string | null {
	const address = (value ?? '').trim();

	if (ADDRESS_WITH_SCHEME_PATTERN.test(address)) {
		return address;
	}

	return ADDRESS_WITHOUT_SCHEME_PATTERN.test(address) ? `https://${address}` : null;
}
