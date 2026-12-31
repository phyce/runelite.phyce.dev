<template>
	<footer class="app-footer">
		<p class="app-footer__credit">
			<span class="app-footer__credit-text">
				Made by
				<a href="https://phyce.dev" class="app-footer__link" target="_blank" rel="noopener noreferrer">
					Phyce
				</a>
			</span>
			<span class="app-footer__divider" aria-hidden="true" />
			<a href="https://x.com/phyce_" class="app-footer__social" target="_blank" rel="noopener noreferrer" aria-label="Follow on X">
				<span class="app-footer__social-label">Follow on</span>
				<span class="app-footer__social-icons">
					<svg class="app-footer__social-icon app-footer__social-icon--x" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
						<path d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z" />
					</svg>
					<svg class="app-footer__social-icon app-footer__social-icon--bird" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
						<path d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z" />
					</svg>
				</span>
			</a>
		</p>
	</footer>
</template>

<style scoped>
@reference "tailwindcss";

.app-footer {
	@apply flex flex-col items-center gap-2 px-4 py-4 text-center text-sm text-gray-400;
}

.app-footer__link {
	@apply text-orange-500  hover:underline;
}

.app-footer__credit {
	@apply flex items-center justify-center gap-3;
}

.app-footer__divider {
	@apply block h-3.5 w-px shrink-0 bg-gray-400;
}

.app-footer__social {
	@apply inline-flex items-center justify-center gap-1.5 whitespace-nowrap text-gray-300 transition-colors hover:text-orange-500;
}

.app-footer__social-icons {
	@apply relative block size-[18px] shrink-0;
}

.app-footer__social-icon {
	@apply absolute inset-0 block size-[18px];
	transition:
		opacity 200ms ease-out,
		transform 200ms ease-out;
}

.app-footer__social-icon--bird {
	@apply opacity-0;
	transform: scale(0.5) rotate(-45deg);
}

.app-footer__social:hover .app-footer__social-icon--x,
.app-footer__social:focus-visible .app-footer__social-icon--x {
	@apply opacity-0;
	transform: scale(0.5) rotate(45deg);
}

.app-footer__social:hover .app-footer__social-icon--bird,
.app-footer__social:focus-visible .app-footer__social-icon--bird {
	@apply opacity-100;
	transform: none;
}

@media (prefers-reduced-motion: reduce) {
	.app-footer__social,
	.app-footer__social-icon {
		transition: none;
	}
}

@media (width < 40rem) {
	.app-footer {
		@apply px-(--page-edge) py-1;
	}

	.app-footer__social {
		@apply min-h-11 min-w-11;
	}
}
</style>
