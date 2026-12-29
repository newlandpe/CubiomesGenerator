<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

/** Vanilla DesertWellFeature (5x7x5) with buried cross-shaped water basin and sandstone slabs. */
final class DesertWellBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$ground = $this->native->getSurfaceHeight($x + 2, $z + 2);
		if($ground < self::SEA_LEVEL){
			return [];
		}

		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$sand = VanillaBlocks::SAND()->getStateId();
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE(), ["type" => "bottom"]);
		$water = VanillaBlocks::WATER()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$c = new PieceCanvas(5, 7, 5);

		// buried base (y = 0..2) with central sand floor and cross-shaped water basin
		$c->fill(0, 0, 0, 4, 2, 4, $sandstone);
		$c->set(2, 0, 2, $sand);
		$c->set(2, 1, 2, $water);
		$c->set(2, 2, 2, $water);
		$c->set(1, 2, 2, $water);
		$c->set(3, 2, 2, $water);
		$c->set(2, 2, 1, $water);
		$c->set(2, 2, 3, $water);

		// rim walls (y = 3) with hollow interior and 4 slab entry steps
		$c->fillHollow(0, 3, 0, 4, 3, 4, $sandstone, $air);
		$c->set(2, 3, 0, $slab);
		$c->set(2, 3, 4, $slab);
		$c->set(0, 3, 2, $slab);
		$c->set(4, 3, 2, $slab);

		// 4 corner pillars (y = 3..5)
		foreach([[1, 1], [1, 3], [3, 1], [3, 3]] as [$cx, $cz]){
			$c->fill($cx, 3, $cz, $cx, 5, $cz, $sandstone);
		}

		// slab canopy roof with solid sandstone center (y = 6)
		$c->fill(1, 6, 1, 3, 6, 3, $slab);
		$c->set(2, 6, 2, $sandstone);

		return [new PlacedPiece($c->toTemplate(), $x, $ground - 2, $z, PlacedPiece::FOUNDATION, $sandstone)];
	}
}
