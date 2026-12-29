<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;
use function min;

final class NetherFossilBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$variant = $this->native->getStructureVariant("nether_fossil", $x, $z);
		if($variant === null){
			return [];
		}
		$idx = 1 + ($variant["start"] % 14);
		$template = $this->template("nether_fossils/fossil_$idx");
		if($template === null){
			return [];
		}
		$rot = $variant["rotation"] & 3;
		$px = $x + $variant["x"];
		$pz = $z + $variant["z"];

		$def = $this->library?->datapack()?->structure("nether_fossil");
		$minY = $def !== null ? $def->startHeightMin : 32;
		$maxY = $def !== null && $def->startHeightMaxBelowTop ? (128 - $def->startHeightMax) : 108;
		$py = max($minY, min(min(108, $maxY), $variant["y"]));

		$flags = 0;
		$foundation = null;
		if($def !== null && ($def->terrainAdaptation === "beard_thin" || $def->terrainAdaptation === "beard_box")){
			$flags = PlacedPiece::FOUNDATION;
			$foundation = VanillaBlocks::SOUL_SAND()->getStateId();
		}
		return [new PlacedPiece($template->rotated($rot), $px, $py, $pz, $flags, $foundation)];
	}
}
