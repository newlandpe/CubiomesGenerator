<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

/** Height limits shared by generation and placement. */
final class Dimension{

	public const SEA_LEVEL = 62;

	public const OVERWORLD_MIN_Y = -64;

	public const OVERWORLD_MAX_Y = 319;

	public const NETHER_END_MIN_Y = 0;

	public const NETHER_END_MAX_Y = 127;

	public static function minY(int $dimension) : int{
		return $dimension === \Cubiomes\DIM_OVERWORLD ? self::OVERWORLD_MIN_Y : self::NETHER_END_MIN_Y;
	}

	public static function maxY(int $dimension) : int{
		return $dimension === \Cubiomes\DIM_OVERWORLD ? self::OVERWORLD_MAX_Y : self::NETHER_END_MAX_Y;
	}
}
