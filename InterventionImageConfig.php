<?php

declare(strict_types=1);

namespace ProcessWire;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Drivers\Vips\Driver as VipsDriver;

/**
 * Module configuration for `InterventionImage` (`Modules > Configure > InterventionImage`).
 */
class InterventionImageConfig extends ModuleConfig
{
	/**
	 * @return array<string, mixed>
	 */
	public function getDefaults(): array
	{
		return [
			'options' => ['delayed', 'lqip', 'lazyload', 'inlineLazyload', 'strip', 'progressive'],
			'driver' => 'auto',
			'quality' => 80,
			'outputFormat' => 'webpOnly',
			'breakpoints' => "640=s|Small\n960=m|Medium\n1200=+l|Large\n1600=xl|Extra Large",
			'aspectRatios' => "1:1=square|Square\n16:9=+landscape|Landscape\n3:4=portrait|Portrait",
			'factors' => '0.5,1,1.5,2',
			'columnWidths' => '1-1,1-2,1-3,2-3,1-4,3-4,1-5,1-6',
		];
	}

	public function getInputfields(): InputfieldWrapper
	{
		$inputfields = $this->wire(new InputfieldWrapper());
		$modules = $this->wire()->modules;
		$defaults = $this->getDefaults();
		$data = array_merge($defaults, $this->getArray());

		/** @var InputfieldFieldset $fs */
		$fs = $modules->get('InputfieldFieldset');
		$fs->name = 'intervention';
		$fs->label = $this->_('Settings');
		$inputfields->add($fs);

		/** @var InputfieldRadios $f */
		$f = $modules->get('InputfieldRadios');
		$f->name = 'driver';
		$f->label = $this->_('Image Processing Driver');

		$mod = $modules->get('InterventionImage');
		$vipsAvailable = $mod instanceof InterventionImage ? $mod->isDriverHealthy(VipsDriver::class) : false;
		$imagickAvailable = $mod instanceof InterventionImage ? $mod->isDriverHealthy(ImagickDriver::class) : false;
		$gdAvailable = $mod instanceof InterventionImage ? $mod->isDriverHealthy(GdDriver::class) : false;
		$activeDriverId = '';
		if ($mod instanceof InterventionImage) {
			try {
				$activeDriverId = $mod->manager()->driver->id();
			} catch (\Throwable) {
				$activeDriverId = '';
			}
		}

		$availableLabel = $this->_('available');
		$unavailableLabel = $this->_('not available');
		$ffiEnable = strtolower(trim((string) ini_get('ffi.enable')));
		$isFfiPreloadRestricted = !$vipsAvailable && extension_loaded('ffi') && $ffiEnable === 'preload' && PHP_SAPI !== 'cli';

		$vipsStatusLabel = match (true) {
			$vipsAvailable => $availableLabel,
			$isFfiPreloadRestricted => $this->_('CLI only — see note below'),
			default => $unavailableLabel,
		};

		$autoDetectLabel = $this->_('Auto Detect (Vips -> Imagick -> GD)');
		$activeLabel = $this->_('active');
		$f->addOptions([
			'auto' => $autoDetectLabel . ($activeDriverId !== '' ? sprintf(' (%s: %s)', $activeLabel, $activeDriverId) : ''),
			'vips' => sprintf('%s (%s)', $this->_('Force Vips (libvips)'), $vipsStatusLabel),
			'imagick' => sprintf('%s (%s)', $this->_('Force Imagick'), $imagickAvailable ? $availableLabel : $unavailableLabel),
			'gd' => sprintf('%s (%s)', $this->_('Force GD'), $gdAvailable ? $availableLabel : $unavailableLabel),
		]);
		if ($isFfiPreloadRestricted) {
			$iniPath = php_ini_loaded_file() ?: 'php.ini';
			$f->notes = sprintf(
				$this->_('libvips uses PHP FFI (`jcupitt/vips`). Because `ffi.enable=preload` is active in `%s`, PHP restricts FFI in Web/FPM requests while allowing it in CLI (`wire image:queue`). Set `ffi.enable=true` in `%s` and restart PHP-FPM to enable Vips in Web requests.'),
				$iniPath,
				$iniPath
			);
		}
		$f->value = (string) ($data['driver'] ?: 'auto');
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldCheckboxes $f */
		$f = $modules->get('InputfieldCheckboxes');
		$f->name = 'options';
		$f->label = $this->_('Options');
		$f->description = $this->_('Select additional options for image processing.');
		$f->addOptions([
			'delayed' => $this->_('Delays image processing until it is requested'),
			'lqip' => $this->_('Enable Low-Quality Image Placeholder (LQIP)'),
			'lazyload' => $this->_('Enable Fade-in Lazy Loading effect'),
			'inlineLazyload' => $this->_('Add Lazy Loading fade in inline style and script'),
			'upscale' => $this->_('Upscale images to fit requested dimensions'),
			'strip' => $this->_('Strip EXIF/Metadata from generated variations'),
			'progressive' => $this->_('Enable progressive JPEG / interlaced PNG encoding'),
			'avifAdd' => $this->_('Add AVIF format to picture tags'),
			'webpAdd' => $this->_('Add WebP format to picture tags'),
		]);
		$f->value = is_array($data['options'] ?? null) ? $data['options'] : [];
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldInteger $f */
		$f = $modules->get('InputfieldInteger');
		$f->name = 'quality';
		$f->label = $this->_('Default Quality');
		$f->description = $this->_('Default quality for generated images (0-100)');
		$f->set('inputType', 'number');
		$f->set('size', 0);
		$f->set('min', 0);
		$f->set('max', 100);
		$f->set('step', 5);
		$f->value = (int) ($data['quality'] ?: 80);
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldSelect $f */
		$f = $modules->get('InputfieldSelect');
		$f->name = 'outputFormat';
		$f->label = $this->_('Default Output Format');
		$f->description = $this->_('Default output format for generated images.');
		$f->addOptions([
			'original' => $this->_('Original'),
			'webpOnly' => $this->_('WebP Only'),
			'avifOnly' => $this->_('AVIF Only'),
		]);
		$f->value = (string) ($data['outputFormat'] ?: $defaults['outputFormat']);
		$f->required = true;
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldTextarea $f */
		$f = $modules->get('InputfieldTextarea');
		$f->name = 'breakpoints';
		$f->label = $this->_('Breakpoints');
		$f->description = $this->_('Add breakpoints for responsive images. One per line.');
		$f->value = (string) ($data['breakpoints'] ?: $defaults['breakpoints']);
		$f->notes = $this->_('Breakpoints should be in the format `value=key|Label`. For set default breakpoint `value=+key|Label` format.');
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldTextarea $f */
		$f = $modules->get('InputfieldTextarea');
		$f->name = 'aspectRatios';
		$f->label = $this->_('Aspect Ratios');
		$f->description = $this->_('Add aspect ratios for responsive images. One per line.');
		$f->notes = $this->_('Aspect ratios should be in the format `width:height=key|Label`. For set default aspect ratio `width:height=+key|Label` format.');
		$f->value = (string) ($data['aspectRatios'] ?: $defaults['aspectRatios']);
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldText $f */
		$f = $modules->get('InputfieldText');
		$f->name = 'columnWidths';
		$f->label = $this->_('Grid Columns');
		$f->description = $this->_('Comma-separated list of grid columns for responsive images.');
		$f->value = (string) ($data['columnWidths'] ?: $defaults['columnWidths']);
		$f->columnWidth = 50;
		$fs->add($f);

		/** @var InputfieldText $f */
		$f = $modules->get('InputfieldText');
		$f->name = 'factors';
		$f->label = $this->_('Responsive image resizing factors');
		$f->description = $this->_('Comma-separated list of responsive image resizing factors.');
		$f->value = (string) ($data['factors'] ?: $defaults['factors']);
		$f->columnWidth = 50;
		$fs->add($f);

		return $inputfields;
	}
}
