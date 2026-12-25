<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;
use pocketmine\utils\Random;
use function str_starts_with;

final class AbandonedCampBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = $native->getSurfaceHeight($x + 8, $z + 8);
		if($ground < self::SEA_LEVEL){
			return [];
		}
		$nativePieces = $native->getStructurePieces("abandoned_camp", $x, $z);
		$chests = [];
		foreach($nativePieces as $p){
			foreach($p["chests"] as $c){
				$chests[] = $c;
			}
		}

		$sx = 7;
		$sy = 4;
		$sz = 7;
		$log = VanillaBlocks::OAK_LOG()->getStateId();
		$wool = VanillaBlocks::WOOL()->setColor(DyeColor::BROWN)->getStateId();
		$campfire = self::state("minecraft:campfire", VanillaBlocks::COBBLESTONE(), ["lit" => "false"]);
		$blocks = [];
		$tiles = [];

		$blocks[self::idx(3, 0, 3, $sy, $sz)] = $campfire;
		$blocks[self::idx(1, 0, 3, $sy, $sz)] = $log;
		$blocks[self::idx(5, 0, 3, $sy, $sz)] = $log;
		self::fillBox($blocks, $sy, $sz, 1, 0, 0, 5, 2, 0, $wool);
		self::fillBox($blocks, $sy, $sz, 2, 2, 1, 4, 2, 1, $wool);

		$chestBlock = VanillaBlocks::CHEST();
		$barrelBlock = self::block("minecraft:barrel", $chestBlock);
		foreach($chests as $i => $c){
			$isBarrel = str_starts_with($c["lootTable"], "barrels/");
			$lx = ($i * 2) % $sx;
			$lz = $i < 3 ? 5 : 6;
			self::setTile($blocks, $tiles, $sy, $sz, $lx, 0, $lz, $isBarrel ? $barrelBlock : $chestBlock);
		}
		if($chests === []){
			self::setTile($blocks, $tiles, $sy, $sz, 2, 0, 5, $chestBlock);
		}
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x + 5, $ground + 1, $z + 5, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, VanillaBlocks::DIRT()->getStateId(), $chests)];
	}
}
