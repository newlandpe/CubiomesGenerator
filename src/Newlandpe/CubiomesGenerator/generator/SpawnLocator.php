<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use Cubiomes\WorldGenerator;
use pocketmine\math\Vector3;
use function max;

final class SpawnLocator{

	public static function find(int $seed, int $dimension = \Cubiomes\DIM_OVERWORLD) : Vector3{
		$native = new WorldGenerator($seed, BlockStateMap::create(), \Cubiomes\MC_1_21, $dimension);
		$spawn = $native->getSpawn();
		return new Vector3($spawn["x"], max($dimension === \Cubiomes\DIM_OVERWORLD ? 64 : 32, $spawn["y"] + 2), $spawn["z"]);
	}
}
