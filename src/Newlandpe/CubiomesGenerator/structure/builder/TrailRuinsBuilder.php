<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;

final class TrailRuinsBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$assembled = $this->assembleJigsawDefinition("trail_ruins", $random, $x, $z);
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
