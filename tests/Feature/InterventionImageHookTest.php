<?php // __(file-not-translatable)

declare(strict_types=1);

use Intervention\Image\ImageManager;
use ProcessWire\InterventionImage;
use ProcessWire\Pageimage;
use ProcessWire\Pageimages;
use function ProcessWire\wire;

/**
 * Locate a real raster Pageimage in the ProcessWire installation for integration testing,
 * or provision a temporary synthetic Pageimage on the root page when no FieldtypeImage upload exists.
 */
function findTestablePageimage(): ?Pageimage
{
	static $syntheticImage = null;

	$pages = wire('pages')->find('limit=100, include=all');
	foreach ($pages as $p) {
		foreach ($p->fields as $f) {
			if ($f->type instanceof \ProcessWire\FieldtypeImage) {
				$val = $p->getUnformatted($f->name);
				$img = ($val instanceof Pageimages) ? $val->first() : ($val instanceof Pageimage ? $val : null);
				if ($img instanceof Pageimage && strtolower($img->ext) !== 'svg' && file_exists($img->filename) && filesize($img->filename) > 0) {
					return $img;
				}
			}
		}
	}

	if ($syntheticImage instanceof Pageimage && file_exists($syntheticImage->filename)) {
		return $syntheticImage;
	}

	$rootPage = wire('pages')->get(1);
	if (!$rootPage || !$rootPage->id) {
		return null;
	}

	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');
	$dir = $rootPage->filesManager()->path();
	if (!is_dir($dir)) {
		wire('files')->mkdir($dir, true);
	}

	$syntheticPath = $dir . 'pest_synthetic_fixture.png';
	if (!file_exists($syntheticPath)) {
		$canvas = $module->manager()->createImage(640, 480)->fill('2b5c8f');
		$canvas->encodeUsingFormat(\Intervention\Image\Format::PNG)->save($syntheticPath);
	}

	$pageimages = new Pageimages($rootPage);
	$syntheticImage = new Pageimage($pageimages, $syntheticPath);

	return $syntheticImage;
}

afterAll(function (): void {
	$rootPage = wire('pages')->get(1);
	if ($rootPage && $rootPage->id) {
		$dir = $rootPage->filesManager()->path();
		foreach (glob($dir . 'pest_synthetic_fixture*') ?: [] as $file) {
			if (is_file($file)) {
				@unlink($file);
			}
		}
	}
});

test('manager returns configured Intervention Image v4.4 ImageManager instance', function (): void {
	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');

	expect($module)->toBeInstanceOf(InterventionImage::class)
		->and($module->manager())->toBeInstanceOf(ImageManager::class);
});

test('Pageimage size, crop, contain, and effects hooks generate valid image variations', function (): void {
	$image = findTestablePageimage();
	if (!$image) {
		$this->markTestSkipped('No raster Pageimage found in site to run integration test.');
	}

	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');
	$createdFiles = [];

	try {
		// 1. Standard size() with synchronous WebP rendering
		$sized = $image->size(320, 200, [
			'delayed' => false,
			'format' => 'webp',
			'quality' => 82,
			'suffix' => 'pesttest',
		]);
		$createdFiles[] = $sized->filename;

		expect($sized)->toBeInstanceOf(Pageimage::class)
			->and(file_exists($sized->filename))->toBeTrue()
			->and(filesize($sized->filename))->toBeGreaterThan(100);

		$decodedSized = $module->manager()->decodePath($sized->filename);
		expect($decodedSized->width())->toBe(320)
			->and($decodedSized->height())->toBe(200);

		// 2. Explicit coordinate crop()
		$cropped = $image->crop(10, 15, 240, 160, [
			'delayed' => false,
			'format' => 'webp',
			'suffix' => 'pesttest',
		]);
		$createdFiles[] = $cropped->filename;

		expect(file_exists($cropped->filename))->toBeTrue()
			->and($cropped->filename)->toContain('-c10x15');

		// 3. Contain / pad mode
		$contained = $image->contain(280, 280, [
			'background' => 'ffffff',
			'delayed' => false,
			'format' => 'webp',
			'suffix' => 'pesttest',
		]);
		$createdFiles[] = $contained->filename;

		expect(file_exists($contained->filename))->toBeTrue()
			->and($contained->filename)->toContain('-fit');

		$decodedContained = $module->manager()->decodePath($contained->filename);
		expect($decodedContained->width())->toBe(280)
			->and($decodedContained->height())->toBe(280);

		// 4. Trim + reduceColors + grayscale (verifies GD palette-to-truecolor guard on WebP)
		$filtered = $image->size(200, 150, [
			'delayed' => false,
			'format' => 'webp',
			'trim' => 5,
			'reduceColors' => 32,
			'grayscale' => true,
			'suffix' => 'pesttest',
		]);
		$createdFiles[] = $filtered->filename;

		expect(file_exists($filtered->filename))->toBeTrue()
			->and(filesize($filtered->filename))->toBeGreaterThan(100);

		// 5. Custom modifiers seam + preset/shorthand support
		$customModified = $image->size(220, 160, [
			'format' => 'webp',
			'suffix' => 'pestmod',
			'modifiers' => [
				static fn(\Intervention\Image\Interfaces\ImageInterface $img): \Intervention\Image\Interfaces\ImageInterface => $img->invert(),
			],
		]);
		$createdFiles[] = $customModified->filename;

		expect(file_exists($customModified->filename))->toBeTrue()
			->and($customModified->filename)->toContain('.220x160-pestmod-mod')
			->and(filesize($customModified->filename))->toBeGreaterThan(100);
	} finally {
		foreach ($createdFiles as $file) {
			if (is_string($file) && file_exists($file)) {
				@unlink($file);
			}
		}
	}
});

test('delayed queue file is created and processed by processQueueFile', function (): void {
	$image = findTestablePageimage();
	if (!$image) {
		$this->markTestSkipped('No raster Pageimage found in site to run integration test.');
	}

	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');

	$queued = $image->size(260, 180, [
		'delayed' => true,
		'format' => 'webp',
		'suffix' => 'pestqueue',
	]);
	$queueFile = $queued->filename . '.queue';

	try {
		expect(file_exists($queueFile))->toBeTrue();

		$encoded = $module->processQueueFile($queueFile);
		expect($encoded)->not->toBeNull()
			->and(file_exists($queueFile))->toBeFalse()
			->and(file_exists($queued->filename))->toBeTrue()
			->and(filesize($queued->filename))->toBeGreaterThan(100);
	} finally {
		if (file_exists($queueFile)) {
			@unlink($queueFile);
		}
		if (file_exists($queued->filename)) {
			@unlink($queued->filename);
		}
	}
});

test('lqip, dominantColor, palette, colorTheme, attrs, and render hooks return valid outputs', function (): void {
	$image = findTestablePageimage();
	if (!$image) {
		$this->markTestSkipped('No raster Pageimage found in site to run integration test.');
	}

	$lqip = $image->lqip();
	expect($lqip)->toStartWith('data:image/webp;base64,');

	$dominant = $image->dominantColor(true);
	expect($dominant)->toMatch('/^#[0-9a-f]{6}$/i');

	$dominantNoHash = $image->dominantColor(false);
	expect($dominantNoHash)->toMatch('/^[0-9a-f]{6}$/i');

	$palette = $image->palette(4, true);
	expect($palette)->toBeArray()
		->and(count($palette))->toBeGreaterThan(0)
		->and(count($palette))->toBeLessThanOrEqual(4);

	$theme = $image->colorTheme(true);
	expect($theme)->toBeArray()
		->and($theme)->toHaveKeys(['vibrant', 'muted', 'darkVibrant', 'darkMuted', 'lightVibrant', 'lightMuted']);

	$attrs = $image->attrs(400, 300, ['isFirst' => true, 'class' => 'test-img']);
	expect($attrs)->toBeArray()
		->and($attrs['width'])->toBe(400)
		->and($attrs['height'])->toBe(300)
		->and($attrs['fetchpriority'])->toBe('high')
		->and($attrs['class'])->toContain('test-img');

	$html = $image->render(400, 300, ['class' => 'test-render']);
	expect($html)->toContain('<img ')
		->and($html)->toContain('test-render');

	// Perceptual hash hooks (dhash + phash) & sidecar cache
	$dhash = $image->imageHash('dhash');
	$phash = $image->imageHash('phash');
	expect($dhash)->toMatch('/^[0-9a-f]{16}$/i')
		->and($phash)->toMatch('/^[0-9a-f]{16}$/i');

	$source = $image->getOriginal() ?: $image;
	$hashesFile = $source->pagefiles->path() . pathinfo($source->basename, PATHINFO_FILENAME) . '.hashes.json';
	expect(file_exists($hashesFile))->toBeTrue();

	expect($image->hashDistance($dhash, 'dhash'))->toBe(0)
		->and($image->hashDistance($image, 'dhash'))->toBe(0)
		->and($image->isSimilar($dhash, 5, 'dhash'))->toBeTrue();
});

test('clearVariations and Page::clearImageVariations support global and per-page cleanup', function (): void {
	$image = findTestablePageimage();
	if (!$image) {
		$this->markTestSkipped('No raster Pageimage found in site to run integration test.');
	}

	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');
	$page = $image->page;

	// Create a temporary variation and hash cache on this page
	$temp = $image->size(180, 120, [
		'delayed' => false,
		'format' => 'webp',
		'suffix' => 'pestclear',
	]);
	$image->imageHash('dhash');

	try {
		expect(file_exists($temp->filename))->toBeTrue();

		// Dry-run via Page::clearImageVariations() hook
		$pageStats = $page->clearImageVariations(['dryRun' => true]);
		expect($pageStats)->toBeArray()
			->and($pageStats)->toHaveKeys(['variations', 'lqip', 'colors', 'hashes', 'queue', 'total', 'bytes'])
			->and($pageStats['variations'])->toBeGreaterThan(0)
			->and($pageStats['hashes'])->toBeGreaterThan(0);

		// Dry-run globally via $module->clearVariations(null, ['dryRun' => true])
		$globalStats = $module->clearVariations(null, ['dryRun' => true]);
		expect($globalStats['total'])->toBeGreaterThanOrEqual($pageStats['total']);
	} finally {
		if (file_exists($temp->filename)) {
			@unlink($temp->filename);
		}
	}
});

test('handlePageNotFound and processQueueFile enforce path containment, reject traversal, and respect pagefileSecure', function (): void {
	/** @var InterventionImage $module */
	$module = wire('modules')->get('InterventionImage');
	$config = wire('config');
	$files = wire('files');

	$rootFilesDir = rtrim((string) $config->paths->files, '/') . '/1/';
	if (!is_dir($rootFilesDir)) {
		$files->mkdir($rootFilesDir, true);
	}

	// 1. processQueueFile rejects traversal and out-of-files-root source paths and unlinks poisoned .queue sidecars
	$poisonedQueue = $rootFilesDir . 'poisoned_' . uniqid() . '.webp.queue';
	file_put_contents($poisonedQueue, json_encode([
		'source' => 'config.php',
		'width' => 100,
		'height' => 100,
		'options' => [],
	]));

	try {
		expect($module->processQueueFile($poisonedQueue))->toBeNull()
			->and(file_exists($poisonedQueue))->toBeFalse();

		expect($module->processQueueFile($rootFilesDir . '../config.php.queue'))->toBeNull();
	} finally {
		if (file_exists($poisonedQueue)) {
			@unlink($poisonedQueue);
		}
	}

	// 2. handlePageNotFound ignores URLs where files URL is smuggled in query string, contains '..', or targets pagefileSecure '-' directory
	$secureDir = rtrim((string) $config->paths->files, '/') . '/-999999/';
	$files->mkdir($secureDir, true);
	$secureQueue = $secureDir . 'secret.100x100.webp.queue';
	file_put_contents($secureQueue, json_encode([
		'source' => 'assets/files/-999999/secret.jpg',
		'width' => 100,
		'height' => 100,
	]));

	$prevSecure = $config->pagefileSecure;
	$config->pagefileSecure = true;

	try {
		$querySmuggleEvent = new \ProcessWire\HookEvent([
			'object' => wire('process'),
			'arguments' => [null, '/some-missing-page/?leak=' . $config->urls->files . '1/test.webp'],
		]);
		wire($querySmuggleEvent);
		$module->handlePageNotFound($querySmuggleEvent);
		expect($querySmuggleEvent->replace)->toBeFalse();

		$secureEvent = new \ProcessWire\HookEvent([
			'object' => wire('process'),
			'arguments' => [null, $config->urls->files . '-999999/secret.100x100.webp'],
		]);
		wire($secureEvent);
		$module->handlePageNotFound($secureEvent);
		expect($secureEvent->replace)->toBeFalse()
			->and(file_exists($secureQueue))->toBeTrue();
	} finally {
		$config->pagefileSecure = $prevSecure;
		if (file_exists($secureQueue)) {
			@unlink($secureQueue);
		}
		@rmdir($secureDir);
	}
});

test('hookDeleteVariations preserves multi-dot sibling originals and CLI commands enforce --force and demo guards', function (): void {
	$pw = \ProcessWire\wire();
	$files = $pw->files;
	$config = $pw->config;
	/** @var InterventionImage $module */
	$module = $pw->modules->get('InterventionImage');

	// 1. Multi-dot sibling original preservation
	$image = findTestablePageimage();
	expect($image)->toBeInstanceOf(Pageimage::class);
	$dir = dirname($image->filename);
	$base = pathinfo($image->filename, PATHINFO_FILENAME);
	$siblingOriginal = $dir . '/' . $base . '.v2.jpg';
	$variationFile = $dir . '/' . $base . '.120x80.webp';
	$lqipSidecar = $dir . '/' . $base . '.lqip.webp';

	try {
		copy($image->filename, $siblingOriginal);
		file_put_contents($variationFile, 'var');
		file_put_contents($lqipSidecar, 'lqip');

		$event = new \ProcessWire\HookEvent(['object' => $image]);
		$pw->wire($event);
		$module->hookDeleteVariations($event);

		expect(file_exists($variationFile))->toBeFalse()
			->and(file_exists($lqipSidecar))->toBeFalse()
			->and(file_exists($siblingOriginal))->toBeTrue();
	} finally {
		if (file_exists($siblingOriginal)) {
			@unlink($siblingOriginal);
		}
	}

	// 2. CLI image:clear and image:queue --clear require --force in --json mode and honor $config->demo
	$clearCmd = new \Totoglu\InterventionImage\Commands\ImageClearCommand();
	$out1 = new \Symfony\Component\Console\Output\BufferedOutput();
	$code1 = $clearCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['--json' => true]), $out1);
	$json1 = json_decode($out1->fetch(), true);
	expect($code1)->toBe(1)
		->and($json1['ok'])->toBeFalse()
		->and($json1['error']['code'])->toBe('CONFIRMATION_REQUIRED');

	$queueCmd = new \Totoglu\InterventionImage\Commands\ImageQueueCommand();
	$out2 = new \Symfony\Component\Console\Output\BufferedOutput();
	$code2 = $queueCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['--clear' => true, '--json' => true]), $out2);
	$json2 = json_decode($out2->fetch(), true);
	expect($code2)->toBe(1)
		->and($json2['ok'])->toBeFalse()
		->and($json2['error']['code'])->toBe('CONFIRMATION_REQUIRED');

	$prevDemo = $config->demo;
	$config->demo = true;
	try {
		$out3 = new \Symfony\Component\Console\Output\BufferedOutput();
		$code3 = $clearCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['--force' => true, '--json' => true]), $out3);
		$json3 = json_decode($out3->fetch(), true);
		expect($code3)->toBe(1)
			->and($json3['ok'])->toBeFalse()
			->and($json3['error']['code'])->toBe('DEMO_MODE');
	} finally {
		$config->demo = $prevDemo;
	}

	// 3. handlePageNotFound rejects secured-prefix directories ('-' and '.') even when global $config->pagefileSecure is false
	$prevSecure = $config->pagefileSecure;
	$config->pagefileSecure = false;
	try {
		foreach (['-999998', '.999998'] as $secDirName) {
			$secDir = rtrim((string) $config->paths->files, '/') . '/' . $secDirName . '/';
			$files->mkdir($secDir, true);
			$secQueue = $secDir . 'private.100x100.webp.queue';
			file_put_contents($secQueue, json_encode(['source' => 'assets/files/1/x.jpg', 'width' => 100, 'height' => 100]));
			try {
				$ev = new \ProcessWire\HookEvent([
					'object' => wire('process'),
					'arguments' => [null, $config->urls->files . $secDirName . '/private.100x100.webp'],
				]);
				$pw->wire($ev);
				$module->handlePageNotFound($ev);
				expect($ev->replace)->toBeFalse()
					->and(file_exists($secQueue))->toBeTrue();
			} finally {
				@unlink($secQueue);
				@rmdir($secDir);
			}
		}
	} finally {
		$config->pagefileSecure = $prevSecure;
	}

	// 4. resolveTargetDirectory('/') resolves the home page cleanly
	$homeDir = $module->resolveTargetDirectory('/');
	expect($homeDir)->toBe(rtrim($pw->pages->get(1)->filesManager()->path(), '/\\'));

	// 5. Round-3: isSvg() inspects non-raster MIME files with positional (0, 512) without PHP 8 TypeError
	$tmpSvgPng = rtrim((string) $config->paths->files, '/') . '/_round3_svg_probe_' . uniqid('', true) . '.png';
	file_put_contents($tmpSvgPng, '<!-- comment padding --><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
	try {
		$isSvgRef = new \ReflectionMethod($module, 'isSvg');
		expect($isSvgRef->invoke($module, $tmpSvgPng))->toBeTrue();
	} finally {
		@unlink($tmpSvgPng);
	}

	// 6. Round-3: ImageQueueCommand rejects conflicting --status and --clear options
	$queueCmdConflict = new \Totoglu\InterventionImage\Commands\ImageQueueCommand();
	$conflictOut = new \Symfony\Component\Console\Output\BufferedOutput();
	$conflictCode = $queueCmdConflict->run(
		new \Symfony\Component\Console\Input\ArrayInput(['--status' => true, '--clear' => true, '--json' => true]),
		$conflictOut
	);
	$conflictJson = json_decode($conflictOut->fetch(), true);
	expect($conflictCode)->toBe(1)
		->and($conflictJson['ok'])->toBeFalse()
		->and($conflictJson['error']['code'])->toBe('INVALID_OPTIONS');

	// 7. Round-3: processQueueFile() rejects non-raster destination extension & ___uninstall() removes orphaned sidecars
	$sidecarDir = rtrim((string) $config->paths->files, '/') . '/999997/';
	$files->mkdir($sidecarDir, true);
	$badExtQueue = $sidecarDir . 'evil.php.queue';
	$orphanLqip = $sidecarDir . 'sample.lqip.webp';
	$orphanColors = $sidecarDir . 'sample.colors.json';
	$orphanHashes = $sidecarDir . 'sample.hashes.json';
	file_put_contents($badExtQueue, json_encode(['source' => 'assets/files/999997/source.jpg', 'width' => 10, 'height' => 10]));
	file_put_contents($orphanLqip, 'fake-lqip');
	file_put_contents($orphanColors, '{}');
	file_put_contents($orphanHashes, '{}');
	try {
		expect($module->processQueueFile($badExtQueue))->toBeNull()
			->and(file_exists($badExtQueue))->toBeFalse();

		$module->___uninstall();
		expect(file_exists($orphanLqip))->toBeFalse()
			->and(file_exists($orphanColors))->toBeFalse()
			->and(file_exists($orphanHashes))->toBeFalse();
	} finally {
		foreach ([$badExtQueue, $orphanLqip, $orphanColors, $orphanHashes] as $cleanupFile) {
			if (file_exists($cleanupFile)) {
				unlink($cleanupFile);
			}
		}
		if (is_dir($sidecarDir)) {
			rmdir($sidecarDir);
		}
	}

	// 8. Round-4/5: resolveParameters() disables delayed for ModifierInterface class-strings & normalizes Direction/Alignment enums;
	//    create() applies zero-arg GrayscaleModifier and skips required-arg PixelateModifier; handlePageNotFound() does not throw WireException on normal Page
	$testImg = findTestablePageimage();
	if ($testImg !== null) {
		$resolveRef = new \ReflectionMethod($module, 'resolveParameters');
		$resolved = $resolveRef->invoke($module, $testImg, 200, 150, [
			'delayed' => true,
			'flip' => \Intervention\Image\Direction::VERTICAL,
			'cropping' => \Intervention\Image\Alignment::TOP,
			'modifiers' => [\Intervention\Image\Modifiers\GrayscaleModifier::class],
		]);
		expect($resolved['options']['delayed'])->toBeFalse()
			->and($resolved['options']['flip'])->toBe('v')
			->and($resolved['options']['cropping'])->toBe('top');

		$tmpOut = rtrim((string) $config->paths->files, '/') . '/_round4_mod_test_' . uniqid('', true) . '.webp';
		try {
			$encoded = $module->create($testImg->filename, $tmpOut, 64, 64, [
				'modifiers' => [
					\Intervention\Image\Modifiers\GrayscaleModifier::class,
					\Intervention\Image\Modifiers\PixelateModifier::class,
				],
			]);
			expect($encoded)->toBeInstanceOf(\Intervention\Image\Interfaces\EncodedImageInterface::class)
				->and(file_exists($tmpOut))->toBeTrue();
		} finally {
			if (file_exists($tmpOut)) {
				unlink($tmpOut);
			}
		}
	}

	// Positive-path handlePageNotFound() on normal public page (id=1) must not throw WireException via Wire::__call('getForPageRoot')
	$normalPageEv = new \ProcessWire\HookEvent([
		'object' => wire('process'),
		'arguments' => [null, $config->urls->files . '1/nonexistent_round5_probe.100x100.webp'],
	]);
	$pw->wire($normalPageEv);
	$module->handlePageNotFound($normalPageEv);
	expect($normalPageEv->replace)->toBeFalse();
});

test('hardening: Pagefiles::delete hook, non-raster 404 fallback rejection, callable modifier guard, and attrs entity escaping', function (): void {
	$pw = \ProcessWire\wire();
	$config = $pw->config;
	$files = $pw->files;
	/** @var InterventionImage $module */
	$module = $pw->modules->get('InterventionImage');

	// 1. handlePageNotFound refuses to serve an existing non-raster destination file even when a .queue sidecar exists
	$probeDir = rtrim((string) $config->paths->files, '/') . '/999996/';
	$files->mkdir($probeDir, true);
	$nonRasterDest = $probeDir . 'payload.html';
	$nonRasterQueue = $nonRasterDest . '.queue';
	file_put_contents($nonRasterDest, '<script>alert(1)</script>');
	file_put_contents($nonRasterQueue, json_encode(['source' => 'assets/files/1/x.jpg', 'width' => 10, 'height' => 10]));
	try {
		$ev = new \ProcessWire\HookEvent([
			'object' => wire('process'),
			'arguments' => [null, $config->urls->files . '999996/payload.html'],
		]);
		$pw->wire($ev);
		$module->handlePageNotFound($ev);
		expect($ev->replace)->toBeFalse()
			->and(file_exists($nonRasterQueue))->toBeFalse();
	} finally {
		foreach ([$nonRasterQueue, $nonRasterDest] as $f) {
			if (file_exists($f)) {
				@unlink($f);
			}
		}
		if (is_dir($probeDir)) {
			@rmdir($probeDir);
		}
	}

	// 2. hookDeleteVariations handles Pagefiles::delete ($event->arguments(0) as Pageimage)
	$image = findTestablePageimage();
	expect($image)->toBeInstanceOf(Pageimage::class);
	$dir = dirname($image->filename);
	$base = pathinfo($image->filename, PATHINFO_FILENAME);
	$deleteSidecar = $dir . '/' . $base . '.lqip.webp';
	file_put_contents($deleteSidecar, 'lqip');
	try {
		$delEvent = new \ProcessWire\HookEvent([
			'object' => $image->pagefiles,
			'arguments' => [$image],
		]);
		$pw->wire($delEvent);
		$module->hookDeleteVariations($delEvent);
		expect(file_exists($deleteSidecar))->toBeFalse();
	} finally {
		if (file_exists($deleteSidecar)) {
			@unlink($deleteSidecar);
		}
	}

	// 3. create() ignores non-object string callables in modifiers (prevents arbitrary PHP function invocation)
	$tmpOut = rtrim((string) $config->paths->files, '/') . '/_hardening_mod_' . uniqid('', true) . '.webp';
	try {
		$encoded = $module->create($image->filename, $tmpOut, 64, 64, [
			'modifiers' => ['strtoupper'],
		]);
		expect($encoded)->toBeInstanceOf(\Intervention\Image\Interfaces\EncodedImageInterface::class)
			->and(file_exists($tmpOut))->toBeTrue();
	} finally {
		if (file_exists($tmpOut)) {
			@unlink($tmpOut);
		}
	}

	// 4. attrs() escapes quotes and HTML tags via ProcessWire $sanitizer->entities()
	$attrsRef = new \ReflectionMethod($module, 'attrs');
	$escaped = $attrsRef->invoke($module, [
		'alt' => 'A "quoted" <tag> & more',
		'class' => ['hero', 'x"onmouseover="alert(1)'],
	]);
	expect($escaped)->toContain('&quot;quoted&quot;')
		->and($escaped)->toContain('&lt;tag&gt;')
		->and($escaped)->toContain('&amp;')
		->and($escaped)->not->toContain('<tag>');
});



