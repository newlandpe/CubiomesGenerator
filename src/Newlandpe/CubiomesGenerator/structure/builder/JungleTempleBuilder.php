<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

/**
 * Vanilla JunglePyramidPiece (12x14x15) with MossStoneSelector weathering,
 * 3-tier stepped battlements, directional stairs, dual tripwire traps,
 * lever/repeater puzzle wall, and vines. Kept at rotation=0 to preserve
 * exact cubiomes container loot offsets.
 */
final class JungleTempleBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = $native->getSurfaceHeight($x + 6, $z + 7);
		if($ground < self::SEA_LEVEL - 2){
			return [];
		}

		$cobble = VanillaBlocks::COBBLESTONE()->getStateId();
		$mossy = self::state("minecraft:mossy_cobblestone", VanillaBlocks::COBBLESTONE());
		$chiseled = self::state("minecraft:chiseled_stone_bricks", VanillaBlocks::COBBLESTONE());
		$stairsSouth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "south", "half" => "bottom"]);
		$stairsNorth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "north", "half" => "bottom"]);
		$stairsEast = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "east", "half" => "bottom"]);
		$wire = self::state("minecraft:redstone_wire", VanillaBlocks::AIR());
		$repeater = self::state("minecraft:repeater", VanillaBlocks::AIR(), ["facing" => "east", "delay" => "1"]);
		$tripwire = self::state("minecraft:tripwire", VanillaBlocks::AIR());
		$hookEast = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "east"]);
		$hookWest = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "west"]);
		$lever = self::state("minecraft:lever", VanillaBlocks::AIR(), ["face" => "wall", "facing" => "north"]);
		$vineNorth = self::state("minecraft:vine", VanillaBlocks::AIR(), ["north" => "true"]);
		$vineSouth = self::state("minecraft:vine", VanillaBlocks::AIR(), ["south" => "true"]);
		$vineEast = self::state("minecraft:vine", VanillaBlocks::AIR(), ["east" => "true"]);
		$vineWest = self::state("minecraft:vine", VanillaBlocks::AIR(), ["west" => "true"]);
		$air = Block::EMPTY_STATE_ID;

		$mossSelector = static fn() : int => $random->nextBoundedInt(10) < 4 ? $mossy : $cobble;

		$sx = 12;
		$sy = 14;
		$sz = 15;
		$floorY = 4;
		$c = new PieceCanvas($sx, $sy, $sz);

		// 3-tier stepped mossy cobblestone shell (base y=0..8, second y=9..11, roof y=12..13)
		$c->fillRandom(0, 0, 0, $sx - 1, $floorY + 4, $sz - 1, $mossSelector);
		$c->fillRandom(1, $floorY + 5, 1, $sx - 2, $floorY + 7, $sz - 2, $mossSelector);
		$c->fillRandom(2, $floorY + 8, 2, $sx - 3, $sy - 1, $sz - 3, $mossSelector);

		// hollow interior floors
		$c->fill(1, 1, 1, $sx - 2, 3, $sz - 2, $air);
		$c->fill(1, $floorY + 1, 1, $sx - 2, $floorY + 3, $sz - 2, $air);
		$c->fill(2, $floorY + 5, 2, $sx - 3, $floorY + 6, $sz - 3, $air);
		$c->fill(3, $floorY + 8, 3, $sx - 4, $sy - 2, $sz - 4, $air);

		// upper tier corner notches, battlements, and narrow arrow-slit windows
		foreach([[2, 2], [9, 2], [2, 12], [9, 12]] as [$bx, $bz]){
			$c->set($bx, $sy - 1, $bz, $air);
		}
		for($lx = 3; $lx <= 8; $lx += 2){
			$c->set($lx, $sy - 1, 2, $air);
			$c->set($lx, $sy - 1, 12, $air);
		}
		for($lz = 4; $lz <= 10; $lz += 2){
			$c->set(2, $sy - 1, $lz, $air);
			$c->set(9, $sy - 1, $lz, $air);
		}
		$c->set(5, $floorY + 6, 1, $air);
		$c->set(6, $floorY + 6, 1, $air);
		$c->set(5, $floorY + 6, 13, $air);
		$c->set(6, $floorY + 6, 13, $air);
		$c->set(1, $floorY + 6, 7, $air);
		$c->set(10, $floorY + 6, 7, $air);

		// front entrance stairs and doorway
		$c->fill(5, $floorY + 1, 0, 6, $floorY + 3, 1, $air);
		$c->set(5, $floorY, 0, $stairsSouth);
		$c->set(6, $floorY, 0, $stairsSouth);

		// interior staircase ascending from main floor to second tier (east side)
		for($i = 0; $i < 4; ++$i){
			$c->fill(9, $floorY + 1 + $i, 4 + $i, 10, $floorY + 3 + $i, 4 + $i, $air);
			$c->set(9, $floorY + 1 + $i, 4 + $i, $stairsNorth);
			$c->set(10, $floorY + 1 + $i, 4 + $i, $stairsNorth);
		}

		// interior staircase descending to basement (west-south side)
		for($i = 0; $i < 4; ++$i){
			$c->fill(1 + $i, $floorY - $i, 11, 1 + $i, $floorY + 2, 12, $air);
			$c->set(1 + $i, $floorY - $i, 11, $stairsEast);
		}

		// basement trap corridor partition wall
		$c->fillRandom(1, 1, 5, 8, 3, 5, $mossSelector);
		$c->fill(9, 1, 5, 10, 3, 5, $air);

		// lever puzzle wall (3 chiseled stone bricks + wall levers + rear redstone & repeater circuit)
		$c->fillRandom(2, 1, 13, 8, 3, 13, $mossSelector);
		foreach([3, 5, 7] as $lx){
			$c->set($lx, 2, 13, $chiseled);
			if($lever !== $air){
				$c->set($lx, 2, 12, $lever);
			}
			if($wire !== $air){
				$c->set($lx, 1, 14, $wire);
			}
		}
		if($wire !== $air){
			$c->set(4, 1, 14, $wire);
			$c->set(8, 1, 14, $wire);
		}
		if($repeater !== $air){
			$c->set(6, 1, 14, $repeater);
		}

		// dual tripwire traps wired to the 2 dispensers
		if($hookEast !== $air && $hookWest !== $air){
			$c->set(1, 1, 2, $hookEast);
			$c->set(3, 1, 2, $hookWest);
			$c->set(1, 1, 4, $hookEast);
			$c->set(9, 1, 4, $hookWest);
		}
		if($tripwire !== $air){
			$c->set(2, 1, 2, $tripwire);
			$c->fill(2, 1, 4, 8, 1, 4, $tripwire);
		}
		if($wire !== $air){
			$c->set(4, 2, 2, $wire);
			$c->set(10, 2, 4, $wire);
		}

		// vine accents disguising dispensers and weathering exterior walls
		if($vineNorth !== $air && $vineSouth !== $air && $vineEast !== $air && $vineWest !== $air){
			$c->set(4, 1, 3, $vineNorth);
			$c->set(10, 1, 3, $vineSouth);
			foreach([1, 4, 8] as $vx){
				$c->fill($vx, $floorY + 1, 0, $vx, $floorY + 3, 0, $vineSouth);
			}
			foreach([2, 6, 11] as $vz){
				$c->fill(0, $floorY + 1, $vz, 0, $floorY + 3, $vz, $vineEast);
				$c->fill($sx - 1, $floorY + 1, $vz, $sx - 1, $floorY + 3, $vz, $vineWest);
			}
		}

		// 2 arrow dispensers matching cubiomes jungle_temple_dispenser offsets (4, 2) and (10, 4)
		$chest = VanillaBlocks::CHEST();
		$dispenser = self::block("minecraft:dispenser", self::block("minecraft:barrel", $chest));
		$c->setTile(4, 1, 2, $dispenser);
		$c->setTile(10, 1, 4, $dispenser);
		// 2 treasure chests matching cubiomes jungle_temple offsets (9, 4) and (8, 11)
		$c->setTile(9, 1, 4, $chest);
		$c->setTile(8, 1, 11, $chest);

		$nativePieces = $native->getStructurePieces("jungle_temple", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(
			$c->toTemplate(0),
			$x,
			$ground - $floorY,
			$z,
			PlacedPiece::CLEAR | PlacedPiece::FOUNDATION,
			$cobble,
			$chests
		)];
	}
}
