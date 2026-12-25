<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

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
		$stairsSouth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "south"]);
		$stairsNorth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "north"]);
		$wire = self::state("minecraft:redstone_wire", VanillaBlocks::AIR());
		$tripwire = self::state("minecraft:tripwire", VanillaBlocks::AIR());
		$hookEast = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "east"]);
		$hookWest = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "west"]);
		$lever = self::state("minecraft:lever", VanillaBlocks::AIR(), ["face" => "wall", "facing" => "north"]);
		$air = Block::EMPTY_STATE_ID;

		$sx = 12;
		$sy = 14;
		$sz = 15;
		$floorY = 4;
		$blocks = [];
		$tiles = [];

		//outer shell (basement 0..3, main hall 4..8, upper tier 9..13)
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, $floorY + 4, $sz - 1, $cobble);
		self::fillBox($blocks, $sy, $sz, 1, $floorY + 5, 1, $sx - 2, $floorY + 7, $sz - 2, $cobble);
		self::fillBox($blocks, $sy, $sz, 2, $floorY + 8, 2, $sx - 3, $sy - 1, $sz - 3, $cobble);
		//interior hollows
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, $sx - 2, 3, $sz - 2, $air);
		self::fillBox($blocks, $sy, $sz, 1, $floorY + 1, 1, $sx - 2, $floorY + 3, $sz - 2, $air);
		self::fillBox($blocks, $sy, $sz, 2, $floorY + 5, 2, $sx - 3, $floorY + 6, $sz - 3, $air);
		self::fillBox($blocks, $sy, $sz, 3, $floorY + 8, 3, $sx - 4, $sy - 2, $sz - 4, $air);

		//mossy exterior weathering
		for($lx = 0; $lx < $sx; ++$lx){
			for($lz = 0; $lz < $sz; ++$lz){
				if((($lx * 3 + $lz) & 3) === 0){
					$blocks[self::idx($lx, 0, $lz, $sy, $sz)] = $mossy;
					$blocks[self::idx($lx, $floorY, $lz, $sy, $sz)] = $mossy;
				}
			}
		}
		//entrance stairs & doorway
		self::fillBox($blocks, $sy, $sz, 5, $floorY + 1, 0, 6, $floorY + 3, 1, $air);
		$blocks[self::idx(5, $floorY, 0, $sy, $sz)] = $stairsSouth;
		$blocks[self::idx(6, $floorY, 0, $sy, $sz)] = $stairsSouth;
		//staircase descending to basement
		for($i = 0; $i < 4; ++$i){
			self::fillBox($blocks, $sy, $sz, 1 + $i, $floorY, 11, 1 + $i, $floorY + 2, 12, $air);
			$blocks[self::idx(1 + $i, $floorY - $i, 11, $sy, $sz)] = $stairsNorth;
		}
		//chiseled puzzle wall with 3 levers
		foreach([3, 5, 7] as $lx){
			$blocks[self::idx($lx, 2, 13, $sy, $sz)] = $chiseled;
			if($lever !== $air){
				$blocks[self::idx($lx, 2, 12, $sy, $sz)] = $lever;
			}
			if($wire !== $air){
				$blocks[self::idx($lx, 1, 14, $sy, $sz)] = $wire;
			}
		}
		//tripwire corridor in basement
		if($hookEast !== $air && $hookWest !== $air){
			$blocks[self::idx(1, 1, 2, $sy, $sz)] = $hookEast;
			$blocks[self::idx(3, 1, 2, $sy, $sz)] = $hookWest;
			$blocks[self::idx(1, 1, 4, $sy, $sz)] = $hookEast;
			$blocks[self::idx(9, 1, 4, $sy, $sz)] = $hookWest;
		}
		if($tripwire !== $air){
			$blocks[self::idx(2, 1, 2, $sy, $sz)] = $tripwire;
			self::fillBox($blocks, $sy, $sz, 2, 1, 4, 8, 1, 4, $tripwire);
		}

		//2 arrow dispensers matching cubiomes jungle_temple_dispenser offsets (4, 2) and (10, 4)
		$chest = VanillaBlocks::CHEST();
		$dispenser = self::block("minecraft:dispenser", self::block("minecraft:barrel", $chest));
		self::setTile($blocks, $tiles, $sy, $sz, 4, 1, 2, $dispenser);
		self::setTile($blocks, $tiles, $sy, $sz, 10, 1, 4, $dispenser);
		//2 treasure chests matching cubiomes jungle_temple offsets (9, 4) and (8, 11)
		self::setTile($blocks, $tiles, $sy, $sz, 9, 1, 4, $chest);
		self::setTile($blocks, $tiles, $sy, $sz, 8, 1, 11, $chest);

		$nativePieces = $native->getStructurePieces("jungle_temple", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - $floorY, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $cobble, $chests)];
	}
}
