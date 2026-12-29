<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;
use function min;

final class AncientCityBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("ancient_city", $x, $z);
		$startNameOverride = null;
		$rotOverride = null;
		$yOverride = null;
		if($variant !== null){
			$idx = max(1, min(3, $variant["start"]));
			$startNameOverride = "ancient_city/city_center/city_center_$idx";
			$rotOverride = $variant["rotation"] & 3;
			$yOverride = $variant["y"];
		}

		$assembled = $this->assembleJigsawDefinition("ancient_city", $random, $x, $z, $startNameOverride, $rotOverride, $yOverride);
		if($assembled !== null){
			$pieces = [];
			foreach($assembled as $p){
				$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"]);
			}
			return $pieces;
		}

		// BDS fallback when no Java datapack definition is present
		$startName = $startNameOverride;
		$start = null;
		if($startName !== null){
			$start = $this->template($startName);
		}
		if($start === null){
			$pool = $this->pool("ancient_city/city_center");
			if($pool !== []){
				$startName = $pool[$random->nextBoundedInt(count($pool))];
				$start = $this->template($startName);
			}
		}
		$rot = $rotOverride ?? $random->nextBoundedInt(4);
		$y = $yOverride !== null ? ($yOverride - 24) : -51;
		return $this->buried(
			$random,
			$start?->rotated($rot),
			$x,
			$y,
			$z,
			116,
			7,
			PlacedPiece::CARVE_CAVERN | PlacedPiece::FOUNDATION,
			VanillaBlocks::DEEPSLATE()->getStateId()
		);
	}
}
