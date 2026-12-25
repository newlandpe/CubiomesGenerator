<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

final class MonumentBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$sx = 58;
		$sy = 23;
		$sz = 58;
		$px = $x + 8 - 29;
		$pz = $z + 8 - 29;
		if(!self::withinReach($px, $pz, $sx, $sz, $x + 8, $z + 8, 48)){
			return [];
		}
		$prismarine = self::state("minecraft:prismarine", VanillaBlocks::STONE());
		$bricks = self::state("minecraft:prismarine_bricks", VanillaBlocks::STONE());
		$dark = self::state("minecraft:dark_prismarine", VanillaBlocks::DEEPSLATE());
		$lantern = self::state("minecraft:sea_lantern", VanillaBlocks::SANDSTONE());
		$gold = self::state("minecraft:gold_block", VanillaBlocks::SANDSTONE());
		$water = VanillaBlocks::WATER()->getStateId();

		$blocks = [];
		//outer stepped base
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 57, 3, 57, $prismarine);
		self::fillBox($blocks, $sy, $sz, 2, 1, 2, 55, 2, 55, $water);
		//twin front wings
		foreach([0, 42] as $wx){
			self::fillBox($blocks, $sy, $sz, $wx, 3, 0, $wx + 15, 11, 20, $bricks);
			self::fillBox($blocks, $sy, $sz, $wx + 2, 4, 2, $wx + 13, 10, 18, $water);
			self::fillBox($blocks, $sy, $sz, $wx, 11, 0, $wx + 15, 11, 20, $dark);
			$blocks[self::idx($wx + 7, 11, 2, $sy, $sz)] = $lantern;
		}
		//main stepped hall
		self::fillBox($blocks, $sy, $sz, 8, 4, 8, 49, 13, 49, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 10, 47, 12, 47, $water);
		self::fillBox($blocks, $sy, $sz, 8, 13, 8, 49, 13, 49, $dark);
		//interior baffled cross-walls with connecting archways
		self::fillBox($blocks, $sy, $sz, 20, 5, 10, 20, 12, 47, $bricks);
		self::fillBox($blocks, $sy, $sz, 37, 5, 10, 37, 12, 47, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 20, 47, 12, 20, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 37, 47, 12, 37, $bricks);
		self::fillBox($blocks, $sy, $sz, 20, 5, 27, 20, 9, 30, $water);
		self::fillBox($blocks, $sy, $sz, 37, 5, 27, 37, 9, 30, $water);
		self::fillBox($blocks, $sy, $sz, 27, 5, 20, 30, 9, 20, $water);
		self::fillBox($blocks, $sy, $sz, 27, 5, 37, 30, 9, 37, $water);
		//upper crown & sea-lantern colonnade
		self::fillBox($blocks, $sy, $sz, 18, 14, 18, 39, 18, 39, $prismarine);
		self::fillBox($blocks, $sy, $sz, 20, 14, 20, 37, 17, 37, $water);
		for($p = 18; $p <= 39; $p += 7){
			$blocks[self::idx($p, 16, 18, $sy, $sz)] = $lantern;
			$blocks[self::idx($p, 16, 39, $sy, $sz)] = $lantern;
			$blocks[self::idx(18, 16, $p, $sy, $sz)] = $lantern;
			$blocks[self::idx(39, 16, $p, $sy, $sz)] = $lantern;
		}
		//penthouse chamber
		self::fillBox($blocks, $sy, $sz, 24, 18, 24, 33, 22, 33, $dark);
		self::fillBox($blocks, $sy, $sz, 26, 19, 26, 31, 21, 31, $water);
		$blocks[self::idx(28, 22, 28, $sy, $sz)] = $lantern;
		$blocks[self::idx(29, 22, 29, $sy, $sz)] = $lantern;
		//central vault holding 8 gold blocks (2x2x2)
		self::fillBox($blocks, $sy, $sz, 25, 6, 25, 32, 13, 32, $dark);
		self::fillBox($blocks, $sy, $sz, 27, 8, 27, 30, 11, 30, $water);
		self::fillBox($blocks, $sy, $sz, 28, 9, 28, 29, 10, 29, $gold);
		//front portico archway
		self::fillBox($blocks, $sy, $sz, 26, 5, 7, 31, 10, 10, $water);
		$blocks[self::idx(26, 10, 8, $sy, $sz)] = $lantern;
		$blocks[self::idx(31, 10, 8, $sy, $sz)] = $lantern;

		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks), $px, 39, $pz, PlacedPiece::FLOOD)];
	}
}
