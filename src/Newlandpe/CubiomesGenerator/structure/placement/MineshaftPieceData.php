<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

/** Saved fields needed to run one vanilla mineshaft piece against a chunk. */
final class MineshaftPieceData{
	/**
	 * @param list<array{int, int, int, int, int, int}> $entrances
	 * @param list<array{x: int, z: int, lootTable: string, lootSeed: int}> $chests
	 */
	public function __construct(
		public readonly int $startX,
		public readonly int $startZ,
		public readonly int $type,
		public readonly int $direction,
		public readonly int $minY,
		public readonly int $maxY,
		public readonly bool $mesa,
		public readonly bool $twoFloored,
		public readonly bool $rails,
		public readonly bool $spider,
		public readonly array $entrances = [],
		public readonly array $chests = []
	){ }
}
