<?php declare(strict_types=1);

namespace DG\Fio;

use Mcp\Server\Capability\Discovery\{DiscovererInterface, DiscoveryState};
use Mcp\Server\Capability\Registry\ToolReference;


/**
 * Keeps only tools marked as read-only. The others are never registered, so they are neither listed nor callable.
 */
final readonly class ReadOnlyDiscoverer implements DiscovererInterface
{
	public function __construct(
		private DiscovererInterface $discoverer,
	) {
	}


	/**
	 * @param  array<string>  $directories
	 * @param  array<string>  $excludeDirs
	 * @param  array<string>  $namePatterns
	 */
	public function discover(
		string $basePath,
		array $directories,
		array $excludeDirs = [],
		array $namePatterns = self::DEFAULT_NAME_PATERNS,
	): DiscoveryState
	{
		return new DiscoveryState(array_filter(
			$this->discoverer->discover($basePath, $directories, $excludeDirs, $namePatterns)->getTools(),
			static fn(ToolReference $ref) => $ref->tool->annotations?->readOnlyHint === true,
		));
	}
}
