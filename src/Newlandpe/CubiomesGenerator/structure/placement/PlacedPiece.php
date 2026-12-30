<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;

/** A rotated template at its position in the world. */
final class PlacedPiece{

	/** stands on the surface: clear the terrain above it */
	public const CLEAR = 1;
	/** fill the gap between its floor and lower terrain */
	public const FOUNDATION = 2;
	/** every column follows the terrain (village streets); y is ignored */
	public const TERRAIN = 4;
	/** sits in water: empty space below sea level becomes water */
	public const FLOOD = 8;
	/** do not overwrite existing world blocks with air from the template */
	public const KEEP_AIR = 16;
	/** carve an underground cavern around the piece (vanilla beard_box) */
	public const CARVE_CAVERN = 32;
	/** surface beard adaptation: clear interior/headroom with beveled slope and tapered mound (vanilla beard_thin) */
	public const BEARD_THIN = 64;

	public const CAVERN_MARGIN = 6;
	public const BEARD_MARGIN = 4;

	/**
	 * @param list<array{x: int, z: int, lootTable: string, lootSeed: int}> $chestLoot
	 * @param list<array{int, int}> $fillDownColumns local x/z columns filled from y - 1 down to solid terrain
	 */
	public function __construct(
		public readonly StructureTemplate $template,
		public readonly int $x,
		public readonly int $y,
		public readonly int $z,
		public readonly int $flags = 0,
		public readonly ?int $foundation = null, //block state ID
		public readonly array $chestLoot = [],
		public readonly ?MineshaftPieceData $mineshaftData = null,
		public readonly array $fillDownColumns = []
	){}

	public function intersectsChunk(int $chunkX, int $chunkZ) : bool{
		$pad = ($this->flags & self::CARVE_CAVERN) !== 0
			? self::CAVERN_MARGIN
			: (($this->flags & self::BEARD_THIN) !== 0 ? self::BEARD_MARGIN : 0);
		$minX = $chunkX << 4;
		$minZ = $chunkZ << 4;
		return $this->x - $pad <= $minX + 15 && $this->x + $this->template->sizeX + $pad > $minX
			&& $this->z - $pad <= $minZ + 15 && $this->z + $this->template->sizeZ + $pad > $minZ;
	}
}
