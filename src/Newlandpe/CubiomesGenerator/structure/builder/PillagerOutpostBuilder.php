<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Chest;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

final class PillagerOutpostBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$variant = $this->native->getStructureVariant("pillager_outpost", $x, $z);
		$rotOverride = $variant !== null ? ($variant["rotation"] & 3) : null;
		$foundation = VanillaBlocks::DIRT()->getStateId();
		$chests = $this->collectChests("pillager_outpost", $x, $z);

		$assembled = $this->assembleJigsawDefinition("pillager_outpost", $random, $x, $z, null, $rotOverride, null, $foundation, 48, true);
		if($assembled === null || $assembled === []){
			return [];
		}
		$pieces = [];
		$chestsAttached = false;
		foreach($assembled as $p){
			$pieceChests = [];
			if(!$chestsAttached && $chests !== []){
				foreach($p["template"]->tileBlocks as $block){
					if($block instanceof Chest){
						$pieceChests = $chests;
						$chestsAttached = true;
						break;
					}
				}
			}
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"], $pieceChests);
		}
		return $pieces;
	}
}
