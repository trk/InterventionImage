<?php

declare(strict_types=1);

namespace ProcessWire;

return [
	'title' => 'Intervention Image Engine',
	'version' => 125,
	'summary' => 'Replaces PW sizing with Intervention Image v4.4 (GD, Imagick, libvips) + Delayed Rendering + Perceptual ImageHash.',
	'author' => 'Iskender TOTOGLU @trk @ukyo',
	'href' => 'https://github.com/trk/InterventionImage',
	'icon' => 'picture-o',
	'autoload' => true,
	'singular' => true,
	'requires' => [
		'PHP>=8.3.0',
		'ProcessWire>=3.0.271',
	],
];
