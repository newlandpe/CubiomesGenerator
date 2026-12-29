<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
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
		if($variant !== null){
			$idx = max(1, min(3, $variant["start"]));
			$start = $this->template("ancient_city/city_center/city_center_$idx")
				?? $this->pick($random, $this->pool("ancient_city/city_center"));
			$rot = $variant["rotation"] & 3;
			//finders.c puts the city anchor (24 blocks above the floor) at y = -27
			$y = $variant["y"] - 24;
		}else{
			$start = $this->pick($random, $this->pool("ancient_city/city_center"));
			$rot = $random->nextBoundedInt(4);
			$y = -51;
		}
		$datapack = $this->library->datapack();
		if($start !== null && $datapack !== null){
			$start = $datapack->applyProcessors($start, "ancient_city_start_degradation", $random);
		}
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
