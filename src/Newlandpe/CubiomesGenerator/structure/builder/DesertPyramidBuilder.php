<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;
use pocketmine\math\Facing;
use pocketmine\utils\Random;

/**
 * Vanilla DesertPyramidPiece (21x25x21) with directional stairs, rotated towers,
 * exact 7x7 terracotta emblem, underground TNT chamber, and buried sand room.
 */
final class DesertPyramidBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = $native->getSurfaceHeight($x + 10, $z + 10);
		if($ground < self::SEA_LEVEL - 4){
			return [];
		}
		// chest positions (8,10),(10,8),(10,12),(12,10) are symmetric around (10,10)
		$rotation = $random->nextBoundedInt(4);

		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$sand = VanillaBlocks::SAND()->getStateId();
		$cutSandstone = self::state("minecraft:cut_sandstone", VanillaBlocks::SANDSTONE());
		$chiseled = self::state("minecraft:chiseled_sandstone", VanillaBlocks::SANDSTONE());
		$stairsNorth = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "north", "half" => "bottom"]);
		$stairsSouth = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "south", "half" => "bottom"]);
		$stairsEast = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "east", "half" => "bottom"]);
		$stairsWest = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "west", "half" => "bottom"]);
		$orange = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::ORANGE)->getStateId();
		$blue = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::BLUE)->getStateId();
		$tnt = self::state("minecraft:tnt", VanillaBlocks::SANDSTONE());
		$plate = self::state("minecraft:stone_pressure_plate", VanillaBlocks::AIR());
		$air = Block::EMPTY_STATE_ID;

		$floorY = 13;
		$c = new PieceCanvas(21, 25, 21);

		// underground treasure chamber (y = 0..floorY-1) with 3x3 TNT trap under stone pressure plate
		$c->fill(8, 0, 8, 12, $floorY - 1, 12, $cutSandstone);
		$c->fill(9, 2, 9, 11, $floorY - 1, 11, $air);
		$c->fill(9, 0, 9, 11, 0, 11, $tnt);
		$c->fill(9, 1, 9, 11, 1, 11, $sandstone);
		if($plate !== $air){
			$c->set(10, 2, 10, $plate);
		}
		// recessed chest alcoves on all 4 cardinal sides facing inward toward (10, 10)
		foreach([[8, 10, Facing::EAST], [10, 8, Facing::SOUTH], [10, 12, Facing::NORTH], [12, 10, Facing::WEST]] as [$cx, $cz, $cf]){
			$c->fill($cx, 2, $cz, $cx, 3, $cz, $air);
			$c->setTile($cx, 2, $cz, VanillaBlocks::CHEST()->setFacing($cf));
			$c->set($cx, 4, $cz, $chiseled);
		}

		// main floor platform
		$c->fill(0, $floorY - 1, 0, 20, $floorY, 20, $sandstone);

		// 1.20 buried archaeology room tucked in rear-right corner (sand-filled)
		$c->fill(13, $floorY - 4, 13, 18, $floorY - 1, 18, $cutSandstone);
		$c->fill(14, $floorY - 3, 14, 17, $floorY - 1, 17, $sand);
		$c->set(14, $floorY, 14, $sand);
		$c->set(15, $floorY, 14, $sand);
		$c->set(14, $floorY, 15, $stairsSouth);

		// stepped pyramid (step = 0..8, y = floorY+1..floorY+9)
		for($step = 0; $step < 9; ++$step){
			$y = $floorY + 1 + $step;
			$min = $step;
			$max = 20 - $step;
			$mat = ($step % 3 === 0) ? $cutSandstone : $sandstone;
			$c->fill($min, $y, $min, $max, $y, $max, $mat);
			$c->fill($min + 1, $y, $min + 1, $max - 1, $y, $max - 1, $air);
		}
		// 3x3 apex skylight ringed with cut sandstone
		$c->fill(8, $floorY + 9, 8, 12, $floorY + 9, 12, $cutSandstone);
		$c->fill(9, $floorY + 9, 9, 11, $floorY + 9, 11, $air);

		// 4 interior columns with terracotta/chiseled bands and connecting archways
		foreach([[8, 8], [12, 8], [8, 12], [12, 12]] as [$cx, $cz]){
			$c->fill($cx, $floorY + 1, $cz, $cx, $floorY + 6, $cz, $sandstone);
			$c->set($cx, $floorY + 3, $cz, $orange);
			$c->set($cx, $floorY + 5, $cz, $chiseled);
		}
		$c->fill(9, $floorY + 5, 8, 11, $floorY + 5, 8, $cutSandstone);
		$c->fill(9, $floorY + 5, 12, 11, $floorY + 5, 12, $cutSandstone);
		$c->fill(8, $floorY + 5, 9, 8, $floorY + 5, 11, $cutSandstone);
		$c->fill(12, $floorY + 5, 9, 12, $floorY + 5, 11, $cutSandstone);

		// twin front towers (height 10) with terracotta ankh motifs, directional stairs, and parapets
		$stairRing = [
			[1, 1, $stairsEast], [2, 1, $stairsEast], [3, 1, $stairsSouth],
			[3, 2, $stairsSouth], [3, 3, $stairsWest], [2, 3, $stairsWest],
			[1, 3, $stairsNorth], [1, 2, $stairsNorth],
		];
		foreach([0, 16] as $tx){
			$outerX = $tx === 0 ? 0 : 20;
			$c->fill($tx, $floorY, 0, $tx + 4, $floorY + 9, 4, $sandstone);
			$c->fill($tx + 1, $floorY + 1, 1, $tx + 3, $floorY + 9, 3, $air);
			// front ankh/cross motif (z = 0)
			$c->fill($tx + 2, $floorY + 3, 0, $tx + 2, $floorY + 7, 0, $orange);
			$c->fill($tx + 1, $floorY + 5, 0, $tx + 3, $floorY + 5, 0, $orange);
			$c->set($tx + 2, $floorY + 8, 0, $chiseled);
			// outer side ankh/cross motif (x = 0 or x = 20)
			$c->fill($outerX, $floorY + 3, 2, $outerX, $floorY + 7, 2, $orange);
			$c->fill($outerX, $floorY + 5, 1, $outerX, $floorY + 5, 3, $orange);
			$c->set($outerX, $floorY + 8, 2, $chiseled);
			// narrow slit windows
			$c->set($tx + 2, $floorY + 7, 0, $air);
			$c->set($outerX, $floorY + 7, 2, $air);
			// central spiral column and directional sandstone stairs ascending inside each tower
			$c->fill($tx + 2, $floorY + 1, 2, $tx + 2, $floorY + 8, 2, $sandstone);
			for($syOff = 1; $syOff <= 8; ++$syOff){
				[$sxOff, $szOff, $stairState] = $stairRing[($syOff - 1) % 8];
				$c->set($tx + $sxOff, $floorY + $syOff, $szOff, $stairState);
			}
			// ground doorway into main hall & upper gallery doorway
			$c->fill($tx + 2, $floorY + 1, 4, $tx + 2, $floorY + 3, 4, $air);
			$c->fill($tx + 2, $floorY + 5, 4, $tx + 2, $floorY + 6, 4, $air);
			// crenelated parapet roof (y = floorY + 10)
			$c->fillHollow($tx, $floorY + 9, 0, $tx + 4, $floorY + 9, 4, $cutSandstone, $air);
			foreach([[$tx, 0], [$tx + 2, 0], [$tx + 4, 0], [$tx, 2], [$tx + 4, 2], [$tx, 4], [$tx + 2, 4], [$tx + 4, 4]] as [$px, $pz]){
				$c->set($px, $floorY + 10, $pz, $cutSandstone);
			}
		}

		// front stepped entrance portico with arch stairs and terracotta accents
		$archWest = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "west", "half" => "top"]);
		$archEast = self::state("minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => "east", "half" => "top"]);
		$c->fill(8, $floorY + 1, 0, 12, $floorY + 5, 2, $cutSandstone);
		$c->fill(9, $floorY + 1, 0, 11, $floorY + 4, 2, $air);
		$c->set(9, $floorY + 4, 0, $archWest);
		$c->set(11, $floorY + 4, 0, $archEast);
		$c->set(8, $floorY + 4, 0, $orange);
		$c->set(12, $floorY + 4, 0, $orange);
		$c->fill(9, $floorY, 0, 11, $floorY, 0, $stairsSouth);
		$c->set(10, $floorY + 5, 0, $chiseled);

		// exact 7x7 orange + blue terracotta diamond mosaic on main floor (y = floorY)
		$c->set(10, $floorY, 10, $blue);
		for($i = 1; $i <= 3; ++$i){
			$c->set(10 - $i, $floorY, 10, $orange);
			$c->set(10 + $i, $floorY, 10, $orange);
			$c->set(10, $floorY, 10 - $i, $orange);
			$c->set(10, $floorY, 10 + $i, $orange);
		}
		foreach([[9, 9], [11, 9], [9, 11], [11, 11], [8, 9], [8, 11], [12, 9], [12, 11], [9, 8], [11, 8], [9, 12], [11, 12]] as [$ox, $oz]){
			$c->set($ox, $floorY, $oz, $cutSandstone);
		}
		foreach([[8, 8], [12, 8], [8, 12], [12, 12]] as [$ox, $oz]){
			$c->set($ox, $floorY, $oz, $orange);
		}

		$nativePieces = $native->getStructurePieces("desert_pyramid", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(
			$c->toTemplate($rotation),
			$x,
			$ground - $floorY,
			$z,
			PlacedPiece::CLEAR | PlacedPiece::FOUNDATION,
			$sandstone,
			$chests
		)];
	}
}
