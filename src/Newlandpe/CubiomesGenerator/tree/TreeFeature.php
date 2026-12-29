<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

/**
 * Parsed Java Edition worldgen/configured_feature minecraft:tree definition
 * with block specs already resolved to PocketMine runtime state IDs.
 */
final readonly class TreeFeature{

	/**
	 * @param array<string, mixed>                   $trunkConfig
	 * @param array{y: int, x: int, z: int}          $trunkStates
	 * @param array<string, mixed>                   $foliageConfig
	 * @param list<array{stateId: int, weight: int}> $foliageStates
	 * @param array<string, mixed>|null              $rootConfig
	 * @param list<array<string, mixed>>             $decorators
	 */
	public function __construct(
		public string $id,
		public string $trunkType,
		public array $trunkConfig,
		public array $trunkStates,
		public string $foliageType,
		public array $foliageConfig,
		public array $foliageStates,
		public ?int $dirtState,
		public bool $forceDirt,
		public ?string $rootType,
		public ?array $rootConfig,
		public ?int $rootState,
		public ?int $muddyRootState,
		public ?int $aboveRootState,
		public array $decorators,
		public bool $allowSubmerged,
		public int $minLowerRadius = 0,
		public int $minUpperRadius = 1
	){}
}
