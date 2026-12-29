<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\jigsaw\JigsawAssembler;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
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
		$startNameOverride = null;
		if($variant !== null){
			$centerName = match($style){
				"plains" => $variant["start"] === 0 ? "plains_fountain_01" : "plains_meeting_point_{$variant["start"]}",
				default => "{$style}_meeting_point_{$variant["start"]}",
			};
			$startNameOverride = $variant["abandoned"]
				? "village/$style/zombie/town_centers/$centerName"
				: "village/$style/town_centers/$centerName";
			if($variant["abandoned"] && $this->template($startNameOverride) === null){
				$startNameOverride = "village/$style/town_centers/$centerName";
			}
		}
		$rotation = $variant !== null ? ($variant["rotation"] & 3) : null;
		$foundation = ($style === "desert" ? VanillaBlocks::SANDSTONE() : VanillaBlocks::DIRT())->getStateId();

		$assembled = $this->assembleJigsawDefinition("village_$style", $random, $x, $z, $startNameOverride, $rotation, null, $foundation);
		if($assembled !== null){
			$pieces = [];
			foreach($assembled as $p){
				$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"]);
			}
			return $pieces;
		}

		// BDS fallback when no Java datapack definition is present
		$start = $startNameOverride !== null ? $this->template($startNameOverride) : null;
		if($start === null){
			$pool = [];
			if($variant !== null && $variant["abandoned"]){
				$pool = $this->pool("village/$style/zombie/town_centers");
			}
			if($pool === []){
				$pool = $this->pool("village/$style/town_centers");
			}
			$start = $this->pick($random, $pool);
		}
		if($start === null){
			return [];
		}
		$start = $start->rotated($rotation ?? $random->nextBoundedInt(4));
		$px = $x + 8 - ($start->sizeX >> 1);
		$pz = $z + 8 - ($start->sizeZ >> 1);
		$y = max(self::SEA_LEVEL, $this->surface($x + 8, $z + 8));
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 88, 6, true);

		$pieces = [];
		foreach($assembler->assemble($start, $px, $y, $pz) as $p){
			$flags = $p["terrain"] ? PlacedPiece::TERRAIN : PlacedPiece::BEARD_THIN | PlacedPiece::FOUNDATION;
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $flags, $foundation);
		}
		return $pieces;
	}
}
