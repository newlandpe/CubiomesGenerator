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
		$startName = null;
		$start = null;
		if($variant !== null){
			$idx = max(1, min(3, $variant["start"]));
			$startName = "ancient_city/city_center/city_center_$idx";
			$start = $this->template($startName);
			if($start === null){
				$pool = $this->pool("ancient_city/city_center");
				if($pool !== []){
					$startName = $pool[$random->nextBoundedInt(count($pool))];
					$start = $this->template($startName);
				}
			}
			$rot = $variant["rotation"] & 3;
			//finders.c puts the city anchor (24 blocks above the floor) at y = -27
			$y = $variant["y"] - 24;
		}else{
			$pool = $this->pool("ancient_city/city_center");
			if($pool !== []){
				$startName = $pool[$random->nextBoundedInt(count($pool))];
				$start = $this->template($startName);
			}
			$rot = $random->nextBoundedInt(4);
			$y = -51;
		}
		if($start !== null && $startName !== null){
			$start = $this->applyStartProcessor($start, "ancient_city/city_center", $startName, $random);
		}
		$datapack = $this->library->datapack();
		$adaptation = $datapack?->terrainAdaptation("ancient_city") ?? "beard_box";
		if($adaptation === "beard_box" || $adaptation === "encapsulate"){
			$flags = PlacedPiece::CARVE_CAVERN | PlacedPiece::FOUNDATION;
			$foundation = VanillaBlocks::DEEPSLATE()->getStateId();
		}else{
			$flags = 0;
			$foundation = null;
		}
		return $this->buried($random, $start?->rotated($rot), $x, $y, $z, 116, 7, $flags, $foundation);
	}
}
