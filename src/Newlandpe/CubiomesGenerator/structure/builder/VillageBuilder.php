<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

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
		if($assembled === null){
			return [];
		}
		$pieces = [];
		foreach($assembled as $p){
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"]);
		}
		return $pieces;
	}
}
