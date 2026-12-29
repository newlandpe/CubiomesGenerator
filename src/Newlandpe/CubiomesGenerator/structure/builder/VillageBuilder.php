<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\jigsaw\JigsawAssembler;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;

final class VillageBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if($this->library === null){
			return [];
		}
		$style = match($this->biome($x + 8, $z + 8)){
			2, 17, 130 => "desert",
			35, 36, 163, 164 => "savanna",
			12, 13, 26, 30, 31, 140 => "snowy",
			5, 19, 133 => "taiga",
			default => "plains",
		};
		$variant = $this->native->getStructureVariant("village", $x, $z);
		$start = null;
		$startName = null;
		if($variant !== null){
			$centerName = match($style){
				"plains" => $variant["start"] === 0 ? "plains_fountain_01" : "plains_meeting_point_{$variant["start"]}",
				default => "{$style}_meeting_point_{$variant["start"]}",
			};
			if($variant["abandoned"]){
				$startName = "village/$style/zombie/town_centers/$centerName";
				$start = $this->template($startName);
			}
			if($start === null){
				$startName = "village/$style/town_centers/$centerName";
				$start = $this->template($startName);
			}
		}
		if($start === null){
			$pool = [];
			if($variant !== null && $variant["abandoned"]){
				$pool = $this->pool("village/$style/zombie/town_centers");
			}
			if($pool === []){
				$pool = $this->pool("village/$style/town_centers");
			}
			if($pool !== []){
				$startName = $pool[$random->nextBoundedInt(count($pool))];
				$start = $this->template($startName);
			}
		}
		if($start === null){
			return [];
		}
		if($startName !== null){
			$start = $this->applyStartProcessor($start, "village/$style/town_centers", $startName, $random);
			if($start === null){
				return [];
			}
		}
		$rotation = $variant !== null ? ($variant["rotation"] & 3) : $random->nextBoundedInt(4);
		$start = $start->rotated($rotation);
		$px = $x + 8 - ($start->sizeX >> 1);
		$pz = $z + 8 - ($start->sizeZ >> 1);
		$y = max(self::SEA_LEVEL, $this->surface($x + 8, $z + 8));
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 88, 6, true);
		$foundation = ($style === "desert" ? VanillaBlocks::SANDSTONE() : VanillaBlocks::DIRT())->getStateId();

		$pieces = [];
		foreach($assembler->assemble($start, $px, $y, $pz) as $p){
			$flags = $p["terrain"] ? PlacedPiece::TERRAIN : PlacedPiece::CLEAR | PlacedPiece::FOUNDATION;
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $flags, $foundation);
		}
		return $pieces;
	}
}
