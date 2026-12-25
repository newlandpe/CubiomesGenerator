<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;
use pocketmine\utils\Random;

final class DesertPyramidBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = $native->getSurfaceHeight($x + 10, $z + 10);
		if($ground < self::SEA_LEVEL - 4){
			return [];
		}
		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$cutSandstone = self::state("minecraft:cut_sandstone", VanillaBlocks::SANDSTONE());
		$chiseled = self::state("minecraft:chiseled_sandstone", VanillaBlocks::SANDSTONE());
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE());
		$orange = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::ORANGE)->getStateId();
		$blue = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::BLUE)->getStateId();
		$tnt = self::state("minecraft:tnt", VanillaBlocks::SANDSTONE());
		$plate = self::state("minecraft:stone_pressure_plate", VanillaBlocks::AIR());
		$air = Block::EMPTY_STATE_ID;

		$sx = 21;
		$sy = 25;
		$sz = 21;
		$floorY = 13;
		$blocks = [];
		$tiles = [];

		//underground treasure chamber + 3x3 TNT trap
		self::fillBox($blocks, $sy, $sz, 8, 0, 8, 12, $floorY, 12, $cutSandstone);
		self::fillBox($blocks, $sy, $sz, 9, 1, 9, 11, $floorY - 1, 11, $air);
		self::fillBox($blocks, $sy, $sz, 9, 0, 9, 11, 0, 11, $tnt);
		if($plate !== $air){
			$blocks[self::idx(10, 1, 10, $sy, $sz)] = $plate;
		}
		//main floor
		self::fillBox($blocks, $sy, $sz, 0, $floorY - 1, 0, 20, $floorY, 20, $sandstone);
		//stepped pyramid with cut sandstone trim
		for($step = 0; $step < 9; ++$step){
			$y = $floorY + 1 + $step;
			$min = $step;
			$max = 20 - $step;
			$mat = ($step % 3 === 0) ? $cutSandstone : $sandstone;
			self::fillBox($blocks, $sy, $sz, $min, $y, $min, $max, $y, $max, $mat);
			self::fillBox($blocks, $sy, $sz, $min + 1, $y, $min + 1, $max - 1, $y, $max - 1, $air);
		}
		//apex skylight opening
		self::fillBox($blocks, $sy, $sz, 9, $floorY + 9, 9, 11, $floorY + 9, 11, $air);
		//four interior columns with terracotta inlays
		foreach([[8, 8], [12, 8], [8, 12], [12, 12]] as [$cx, $cz]){
			self::fillBox($blocks, $sy, $sz, $cx, $floorY + 1, $cz, $cx, $floorY + 6, $cz, $cutSandstone);
			$blocks[self::idx($cx, $floorY + 3, $cz, $sy, $sz)] = $orange;
			$blocks[self::idx($cx, $floorY + 5, $cz, $sy, $sz)] = $chiseled;
		}
		//twin front towers with terracotta cross pattern and spiral staircases
		foreach([0, 16] as $tx){
			self::fillBox($blocks, $sy, $sz, $tx, $floorY, 0, $tx + 4, $floorY + 10, 4, $sandstone);
			self::fillBox($blocks, $sy, $sz, $tx, $floorY + 10, 0, $tx + 4, $floorY + 10, 4, $cutSandstone);
			self::fillBox($blocks, $sy, $sz, $tx + 1, $floorY + 1, 1, $tx + 3, $floorY + 9, 3, $air);
			//cross / ankh motif
			self::fillBox($blocks, $sy, $sz, $tx + 2, $floorY + 3, 0, $tx + 2, $floorY + 7, 0, $orange);
			self::fillBox($blocks, $sy, $sz, $tx + 1, $floorY + 5, 0, $tx + 3, $floorY + 5, 0, $orange);
			$blocks[self::idx($tx + 2, $floorY + 8, 0, $sy, $sz)] = $chiseled;
			//interior stair steps ascending inside tower
			$spiral = [[1, 1], [2, 1], [3, 1], [3, 2], [3, 3], [2, 3], [1, 3], [1, 2]];
			for($syOff = 1; $syOff <= 8; ++$syOff){
				[$sxOff, $szOff] = $spiral[($syOff - 1) % 8];
				$blocks[self::idx($tx + $sxOff, $floorY + $syOff, $szOff, $sy, $sz)] = $slab;
			}
			//ground doorway from main hall into each tower
			self::fillBox($blocks, $sy, $sz, $tx + 2, $floorY + 1, 4, $tx + 2, $floorY + 3, 4, $air);
		}
		//front entrance arch
		self::fillBox($blocks, $sy, $sz, 9, $floorY + 1, 0, 11, $floorY + 4, 2, $air);
		$blocks[self::idx(10, $floorY + 5, 0, $sy, $sz)] = $chiseled;
		//center floor emblem (drops into treasure chamber)
		$blocks[self::idx(10, $floorY, 10, $sy, $sz)] = $blue;
		foreach([[10, 9], [10, 11], [9, 10], [11, 10]] as [$ox, $oz]){
			$blocks[self::idx($ox, $floorY, $oz, $sy, $sz)] = $orange;
		}
		foreach([[9, 9], [11, 9], [9, 11], [11, 11]] as [$ox, $oz]){
			$blocks[self::idx($ox, $floorY, $oz, $sy, $sz)] = $cutSandstone;
		}

		//treasure chests matching exact cubiomes offsets
		$chest = VanillaBlocks::CHEST();
		foreach([[8, 10], [10, 8], [10, 12], [12, 10]] as [$cx, $cz]){
			self::setTile($blocks, $tiles, $sy, $sz, $cx, 1, $cz, $chest);
		}
		$nativePieces = $native->getStructurePieces("desert_pyramid", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - $floorY, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $sandstone, $chests)];
	}
}
