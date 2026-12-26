<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

/**
 * Parsed Bedrock Dedicated Server minecraft:tree_feature definition with
 * block specs already resolved to PocketMine runtime state IDs.
 */
final readonly class TreeFeature{

	/**
	 * @param array<string, mixed>                  $trunkConfig
	 * @param array{y: int, x: int, z: int}         $trunkStates
	 * @param array<string, mixed>                  $canopyConfig
	 * @param list<array{stateId: int, weight: int}> $leafStates
	 * @param array<string, mixed>|null             $branchCanopyConfig
	 * @param list<array{stateId: int, weight: int}> $branchLeafStates
	 * @param array<string, mixed>|null             $rootsConfig
	 * @param array<string, mixed>|null             $baseClusterConfig
	 */
	public function __construct(
		public string $id,
		public string $trunkType,
		public array $trunkConfig,
		public array $trunkStates,
		public ?string $canopyType,
		public array $canopyConfig,
		public array $leafStates,
		public ?string $branchCanopyType,
		public ?array $branchCanopyConfig,
		public array $branchLeafStates,
		public ?int $baseState,
		public ?array $rootsConfig,
		public ?int $rootState,
		public ?int $muddyRootState,
		public ?int $mudState,
		public ?int $aboveRootState,
		public ?array $baseClusterConfig,
		public ?int $trunkDecorationState,
		public ?int $canopyDecorationState,
		public ?int $hangingBlockState,
		public bool $allowSubmerged,
		public bool $allowSnowSoil,
		public bool $allowMudSoil
	){}
}
