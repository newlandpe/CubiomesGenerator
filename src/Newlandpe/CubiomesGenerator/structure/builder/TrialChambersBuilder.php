<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\jigsaw\JigsawAssembler;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;
use function count;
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
		$startName = null;
		if($variant !== null){
			$startIdx = 1 + ($variant["start"] & 1);
			$startName = "trial_chambers/corridor/end_$startIdx";
			$start = $this->template($startName);
			if($start === null){
				$pool = $this->pool("trial_chambers/corridor");
				if($pool !== []){
					$startName = $pool[$random->nextBoundedInt(count($pool))];
					$start = $this->template($startName);
				}
			}
			$rot = $variant["rotation"] & 3;
			$y = max(-45, min(-15, $variant["y"]));
		}else{
			$startName = "trial_chambers/corridor/end_1";
			$start = $this->template($startName);
			if($start === null){
				$pool = $this->pool("trial_chambers/corridor");
				if($pool !== []){
					$startName = $pool[$random->nextBoundedInt(count($pool))];
					$start = $this->template($startName);
				}
			}
			$rot = $random->nextBoundedInt(4);
			$y = -20;
		}
		if($startName !== null){
			$start = $this->applyStartProcessor($start, "trial_chambers/chamber/end", $startName, $random);
		}
		if($start === null){
			return [];
		}
		$start = $start->rotated($rot);
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 88, 6, false);
		$pieces = [];
		foreach($assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), $y, $z + 8 - ($start->sizeZ >> 1)) as $p){
			$chestLoot = [];
			foreach($p["template"]->tileBlocks as $index => $block){
				if(!$block instanceof \pocketmine\block\Chest && !$block instanceof \pocketmine\block\Barrel){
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
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], 0, null, $chestLoot);
		}
		return $pieces;
	}
}
