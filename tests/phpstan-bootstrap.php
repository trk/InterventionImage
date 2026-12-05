<?php // __(file-not-translatable)

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 4);
if (is_file($projectRoot . '/index.php') && (!class_exists(\ProcessWire\ProcessWire::class, false) || !\ProcessWire\ProcessWire::getCurrentInstance())) {
	require_once $projectRoot . '/index.php';
}

$moduleVendor = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($moduleVendor)) {
	require_once $moduleVendor;
}
