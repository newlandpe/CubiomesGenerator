<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

final class DesertWellBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = $native->getSurfaceHeight($x + 2, $z + 2);
		if($ground < self::SEA_LEVEL){
			return [];
		}
		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE());
		$water = VanillaBlocks::WATER()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$blocks = [];
		$sy = 6;
		$sz = 5;
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 4, 0, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 0, 1, 0, 4, 1, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, 3, 1, 3, $water);
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 3, 2, 3, $air);
		foreach([[2, 0], [2, 4], [0, 2], [4, 2]] as [$sx, $szPos]){
			$blocks[self::idx($sx, 2, $szPos, $sy, $sz)] = $slab;
		}
		foreach([[1, 1], [1, 3], [3, 1], [3, 3]] as [$cx, $cz]){
			self::fillBox($blocks, $sy, $sz, $cx, 2, $cz, $cx, 4, $cz, $sandstone);
		}
		self::fillBox($blocks, $sy, $sz, 1, 5, 1, 3, 5, 3, $slab);
		$blocks[self::idx(2, 5, 2, $sy, $sz)] = $sandstone;
		return [new PlacedPiece(new StructureTemplate(5, $sy, $sz, $blocks), $x, $ground - 1, $z)];
	}
}
