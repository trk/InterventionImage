<?php

declare(strict_types=1);

namespace ProcessWire;

/**
 * Aegean Voyages (aegeanvoyages.example)
 * Responsive yacht hero, gallery thumbnails, and watermarked brochure photos.
 *
 * @var Page $page
 * @var Modules $modules
 */
$images = $page->getUnformatted('images');
$hero = $images instanceof Pageimages ? $images->first() : null;

if (!$hero instanceof Pageimage) {
	return;
}

// 1. Render LCP hero <picture> with responsive srcset, WebP/AVIF sources, and LQIP
echo $hero->render('landscape', [
	'loading' => 'eager',
	'isFirst' => true,
	'class' => 'yacht-hero__img',
]);

// 2. Generate a focal-point WebP card variation with medium sharpening
$cardThumb = $hero->size(800, 520, [
	'format' => 'webp',
	'quality' => 84,
	'sharpening' => 'medium',
]);

// 3. Apply a subtle agency watermark to downloadable fleet gallery photos
$logoPage = $page->wire()->pages->get('template=settings');
$logo = $logoPage->id ? $logoPage->getUnformatted('agency_logo')->first() : null;
$brochurePhoto = $logo instanceof Pageimage
	? $hero->watermark($logo, 'bottom-right', 55, 24, 24, 1400, 900)
	: $hero->size(1400, 900, ['format' => 'webp']);

echo sprintf(
	'<figure><img src="%s" data-brochure="%s" alt="%s" loading="lazy"></figure>',
	$page->wire()->sanitizer->entities($cardThumb->url),
	$page->wire()->sanitizer->entities($brochurePhoto->url),
	$page->wire()->sanitizer->entities((string) $hero->description ?: (string) $page->title)
);
