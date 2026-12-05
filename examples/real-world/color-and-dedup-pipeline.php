<?php

declare(strict_types=1);

namespace ProcessWire;

/**
 * Aegean Voyages (aegeanvoyages.example)
 * Visual color theme extraction and perceptual duplicate detection on yacht galleries.
 *
 * @var Page $page
 */
$images = $page->getUnformatted('images');
if (!$images instanceof Pageimages || $images->count() === 0) {
	return;
}

$hero = $images->first();
if (!$hero instanceof Pageimage) {
	return;
}

// 1. Extract cached color tokens ({basename}.colors.json)
$dominantHex = $hero->dominantColor(true);
$palette = $hero->palette(5, true);
$theme = $hero->colorTheme(true);
$lqipUri = $hero->lqip();

// 2. Detect near-duplicate gallery uploads using 64-bit dHash ({basename}.hashes.json)
$seenHashes = [];
$duplicates = [];

foreach ($images as $photo) {
	$currentHash = $photo->imageHash('dhash');
	foreach ($seenHashes as $existingName => $existingHash) {
		if ($photo->isSimilar($existingHash, 5, 'dhash')) {
			$duplicates[] = [
				'file' => $photo->basename,
				'similarTo' => $existingName,
				'distance' => $photo->hashDistance($existingHash, 'dhash'),
			];
			break;
		}
	}
	$seenHashes[$photo->basename] = $currentHash;
}

// Output CSS custom properties for adaptive yacht card theming
echo sprintf(
	'<div class="yacht-theme" style="--yacht-accent:%s;--yacht-muted:%s;background-image:url(%s)"></div>',
	$page->wire()->sanitizer->entities($theme['vibrant'] ?? $dominantHex),
	$page->wire()->sanitizer->entities($theme['darkMuted'] ?? '#0f172a'),
	$page->wire()->sanitizer->entities($lqipUri)
);
