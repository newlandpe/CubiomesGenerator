<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

/** Height limits shared by generation and placement. */
final class Dimension{

	public const SEA_LEVEL = 62;

	public static function minY(int $dimension) : int{
		return $dimension === \Cubiomes\DIM_OVERWORLD ? -64 : 0;
	}

	public static function maxY(int $dimension) : int{
		return $dimension === \Cubiomes\DIM_OVERWORLD ? 319 : 127;
	}
}
