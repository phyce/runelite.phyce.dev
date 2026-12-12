<?php

namespace App\Http\Controllers;

use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Inertia\Response;

class AboutController extends Controller
{
	public function show(): Response
	{
		$title = 'About | RuneLite Plugin Stats';
		$description = 'What RuneLite Plugin Stats tracks, how the numbers are collected, and where the data comes from.';

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('about'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('about'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle($title);
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		JsonLd::setType('AboutPage');
		JsonLd::addValue('name', 'About RuneLite Plugin Stats');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', route('about'));

		return inertia('About');
	}
}
