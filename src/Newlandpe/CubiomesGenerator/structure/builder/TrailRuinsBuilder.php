<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use pocketmine\utils\Random;

final class TrailRuinsBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$start = $this->pick($random, ["trail_ruins/tower/tower_1", "trail_ruins/tower/tower_2",
			"trail_ruins/tower/tower_3", "trail_ruins/tower/tower_4", "trail_ruins/tower/tower_5"]);
		return $this->buried($random, $start?->rotated($random->nextBoundedInt(4)), $x, $this->surface($x + 8, $z + 8) - 15, $z, 72, 7);
	}
}
