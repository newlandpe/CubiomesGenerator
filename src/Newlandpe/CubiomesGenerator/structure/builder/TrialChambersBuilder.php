<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Barrel;
use pocketmine\block\Chest;
use pocketmine\utils\Random;
use function hash;
use function hexdec;
use function max;
use function min;
use function substr;

final class TrialChambersBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("trial_chambers", $x, $z);
		if($variant !== null){
			$startIdx = 1 + ($variant["start"] & 1);
			$startName = "trial_chambers/corridor/end_$startIdx";
			$rot = $variant["rotation"] & 3;
			$y = max(-45, min(-15, $variant["y"]));
		}else{
			$startName = null;
			$rot = null;
			$y = null;
		}

		$assembled = $this->assembleJigsawDefinition("trial_chambers", $random, $x, $z, $startName, $rot, $y);
		if($assembled === null || $assembled === []){
			return [];
		}

		$pieces = [];
		foreach($assembled as $p){
			$chestLoot = [];
			foreach($p["template"]->tileBlocks as $index => $block){
				if(!$block instanceof Chest && !$block instanceof Barrel){
					continue;
				}
				[$lx, $ly, $lz] = $p["template"]->position($index);
				$wx = $p["x"] + $lx;
				$wy = $p["y"] + $ly;
				$wz = $p["z"] + $lz;
				$seedHash = hash("xxh64", "$this->seed:trial_chambers:$wx:$wy:$wz");
				$roll = (int) hexdec(substr($seedHash, 0, 8)) % 100;
				$lootTable = match(true){
					$roll < 50 => "chests/trial_chambers/reward_common",
					$roll < 75 => "chests/trial_chambers/reward_rare",
					$roll < 90 => "chests/trial_chambers/reward",
					default => "chests/trial_chambers/reward_unique",
				};
				$lootSeed = (int) hexdec(substr($seedHash, 0, 15));
				$chestLoot[] = ["x" => $wx, "z" => $wz, "lootTable" => $lootTable, "lootSeed" => $lootSeed];
			}
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"], $chestLoot);
		}
		return $pieces;
	}
}
