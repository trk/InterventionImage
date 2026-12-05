<?php

declare(strict_types=1);

namespace Totoglu\InterventionImage\Commands;

use ProcessWire\InterventionImage;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Totoglu\Console\Traits\InteractWithProcessWire;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\table;
use function ProcessWire\wire;

final class ImageQueueCommand extends Command
{
	use InteractWithProcessWire;

	protected function configure(): void
	{
		$this
			->setName('image:queue')
			->setDescription('Process or inspect delayed InterventionImage (.queue) variations.')
			->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Maximum number of queued variations to process in one run', '50')
			->addOption('page', 'p', InputOption::VALUE_REQUIRED, 'Restrict queue processing to a specific Page ID or path')
			->addOption('status', 's', InputOption::VALUE_NONE, 'List pending .queue files without processing them')
			->addOption('clear', 'c', InputOption::VALUE_NONE, 'Remove pending .queue files without generating variations')
			->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip interactive confirmation when clearing pending .queue files')
			->addOption('json', null, InputOption::VALUE_NONE, 'Output structured JSON');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$asJson = (bool) $input->getOption('json');
		$statusOnly = (bool) $input->getOption('status');
		$clearOnly = (bool) $input->getOption('clear');
		$force = (bool) $input->getOption('force');
		$modules = wire()->modules;

		if (!$modules->isInstalled('InterventionImage')) {
			$msg = 'InterventionImage module is not installed.';
			if ($asJson) {
				return $this->outputJsonError($output, 'MODULE_NOT_INSTALLED', $msg);
			}
			error($msg);
			return Command::FAILURE;
		}

		if ($statusOnly && $clearOnly) {
			$msg = 'Cannot combine --status and --clear options.';
			if ($asJson) {
				return $this->outputJsonError($output, 'INVALID_OPTIONS', $msg);
			}
			error($msg);
			return Command::FAILURE;
		}

		if (!$statusOnly && !empty(wire()->config->demo)) {
			$msg = 'Write operations are disabled in demo mode.';
			if ($asJson) {
				return $this->outputJsonError($output, 'DEMO_MODE', $msg);
			}
			error($msg);
			return Command::FAILURE;
		}

		if ($clearOnly && !$force) {
			if ($asJson) {
				return $this->outputJsonError($output, 'CONFIRMATION_REQUIRED', 'Clearing pending .queue files requires --force in JSON mode.');
			}
			if (!$this->canPrompt($input, $asJson)) {
				error('Confirmation required. Pass --force in non-interactive mode.');
				return Command::FAILURE;
			}
			if (!confirm('Remove all pending InterventionImage .queue files without generating variations?', default: false)) {
				info('Operation cancelled.');
				return Command::SUCCESS;
			}
		}

		/** @var InterventionImage $module */
		$module = $modules->get('InterventionImage');

		$pageFilter = $input->getOption('page');
		$pageArg = (is_string($pageFilter) && $pageFilter !== '') ? $pageFilter : null;
		$rawLimit = $input->getOption('limit');
		$limit = max(1, is_numeric($rawLimit) ? (int) $rawLimit : 50);

		try {
			$inspection = $module->inspectQueue($pageArg, $limit);
		} catch (\InvalidArgumentException $e) {
			if ($asJson) {
				return $this->outputJsonError($output, 'INVALID_ARGUMENT', $e->getMessage());
			}
			error($e->getMessage());
			return Command::FAILURE;
		}

		if ($inspection['total'] === 0) {
			if ($asJson) {
				return $this->outputJsonSuccess($output, [
					'action' => $statusOnly ? 'status' : ($clearOnly ? 'clear' : 'process'),
					'total' => 0,
					'items' => [],
				]);
			}
			info('No pending .queue variations found.');
			return Command::SUCCESS;
		}

		if ($statusOnly) {
			if ($asJson) {
				return $this->outputJsonSuccess($output, [
					'action' => 'status',
					'total' => $inspection['total'],
					'items' => $inspection['items'],
				]);
			}
			$rows = array_map(
				static fn(array $item): array => [
					$item['target'],
					$item['dimensions'],
					$item['source'],
				],
				$inspection['items']
			);
			table(['Target Variation', 'Dimensions', 'Source'], $rows);
			note("Total pending queue files: {$inspection['total']}");
			return Command::SUCCESS;
		}

		if ($clearOnly) {
			$counts = $module->clearVariations($pageArg, ['queue' => true]);
			if ($asJson) {
				return $this->outputJsonSuccess($output, [
					'action' => 'clear',
					'cleared' => $counts['queue'],
					'bytes' => $counts['bytes'],
				]);
			}
			info("Cleared {$counts['queue']} pending .queue file(s).");
			return Command::SUCCESS;
		}

		$result = $module->processQueue($pageArg, $limit);
		if ($asJson) {
			if ($result['failed'] > 0) {
				return $this->outputJsonError(
					$output,
					'QUEUE_PARTIAL_FAILURE',
					sprintf(
						'Processed %d queued variation(s) with %d failure(s) (%d remaining).',
						$result['processed'],
						$result['failed'],
						$result['remaining']
					)
				);
			}
			return $this->outputJsonSuccess($output, [
				'action' => 'process',
				'processed' => $result['processed'],
				'failed' => $result['failed'],
				'remaining' => $result['remaining'],
				'errors' => $result['errors'],
			]);
		}

		foreach ($result['errors'] as $errMessage) {
			error("Failed: {$errMessage}");
		}

		info("Processed {$result['processed']} queued variation(s) ({$result['failed']} failed, {$result['remaining']} remaining).");

		return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
	}
}
