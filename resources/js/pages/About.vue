<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as apiDocumentation } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import AppLayout from '@/layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });
</script>

<template>
	<article class="about">
		<header class="about__header">
			<h1 class="about__title">About RuneLite Plugin Stats</h1>
			<p class="about__lead">
				This website tracks RuneLite plugin install count for OldSchool RuneScape, and uses that data to provide insights into the RuneLite plugin ecosystem, and help you discover new, useful, and popular plugins.
			</p>
		</header>

		<section class="about__section" aria-labelledby="about-tracked">
			<h2 id="about-tracked" class="about__heading">Why</h2>
			<p class="about__text">
				I really enjoyed watching the active install count grow for <a class="about__link" href="/plugin/naturalspeech">Natural Speech</a>, which is a plugin I built. <a class="about__link" href="https://louishong.com">Louis</a> suggested that I make a website so other developers could track their own plugins too. It sounded like a fun experiment, and here we are.<br/>

				This site has been tracking the number of active installs for runelite plugins since 19 April 2024. You can read more about how it was built <a class="about__link" href="https://phyce.dev/blog/deploy-now-worry-later">here</a>.
			</p>
			<p class="about__text">
				Everything here is built from data fetched from public sources. Rankings, growth figures and charts are calculated from the hourly install count readings.
				The same data is available as a free <Link :href="apiDocumentation.url()" class="about__link">JSON API</Link>.
			</p>
		</section>

		<section class="about__section" aria-labelledby="about-credits">
			<h2 id="about-credits" class="about__heading">Credits</h2>
			<ul class="about__list">
				<li class="about__item">
					<strong class="about__term">
						<a href="https://runelite.net" class="about__link" target="_blank" rel="noopener noreferrer">RuneLite</a>
						and the
						<a href="https://runelite.net/plugin-hub" class="about__link" target="_blank" rel="noopener noreferrer">Plugin Hub</a>
					</strong>
					for the install counts and plugin details.
				</li>
				<li class="about__item">
					<strong class="about__term">
						<a href="https://osrsplayercount.com" class="about__link" target="_blank" rel="noopener noreferrer">osrsplayercount.com</a>
					</strong>
					for the Old School RuneScape player count history.
				</li>
				<li class="about__item">
					<strong class="about__term">MisplacedItems</strong>, the original player count tracker that history comes from.
				</li>
				<li class="about__item">
					<strong class="about__term">
						The
						<a
							href="https://secure.runescape.com/m=news/archive?oldschool=1"
							class="about__link"
							target="_blank"
							rel="noopener noreferrer"
						>official Old School RuneScape news</a>
					</strong>
					for the Game Updates posts shown on the timeline.
				</li>
			</ul>
		</section>
	</article>
</template>

<style scoped>
@reference "tailwindcss";

.about {
	@apply mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-4 sm:gap-8 sm:py-8;
}

.about__header {
	@apply flex flex-col gap-2;
}

.about__title {
	@apply text-xl font-bold tracking-tight text-orange-500 sm:text-2xl;
}

.about__lead {
	@apply text-base leading-relaxed text-gray-200;
}

.about__section {
	@apply flex flex-col gap-3;
}

.about__heading {
	@apply text-sm font-semibold uppercase tracking-widest text-gray-400;
}

.about__list {
	@apply flex list-disc flex-col gap-2 pl-5;
}

.about__item {
	@apply text-sm leading-relaxed text-gray-300 sm:text-base;
}

.about__item::marker {
	color: #ff6c21;
}

.about__term {
	@apply font-semibold text-gray-100;
}

.about__text {
	@apply text-sm leading-relaxed text-gray-300 sm:text-base;
}

.about__link {
	@apply text-orange-500 underline decoration-orange-500/40 underline-offset-2 transition-colors hover:text-orange-400 hover:decoration-orange-400;
}

@media (width < 40rem) {
	.about {
		@apply gap-4 px-(--page-edge) pt-2 pb-0;
	}

	.about__section {
		@apply gap-2;
	}
}
</style>
