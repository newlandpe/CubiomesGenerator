<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;
use function abs;
use function max;

final class EndCityBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if(!$this->native->isViableEndCityTerrain($x, $z)){
			return [];
		}
		$ground = max(50, $this->surface($x + 8, $z + 8));
		$nativePieces = $this->native->getStructurePieces("end_city", $x, $z, 256);
		if($nativePieces === []){
			return [];
		}
		$ox = $x + 8;
		$oz = $z + 8;
		$pieces = [];
		foreach($nativePieces as $p){
			$template = $this->template("end_city/{$p["name"]}");
			if($template === null){
				continue;
			}
			$rot = $p["rotation"] & 3;
			$template = $template->rotated($rot);
			$px = ($rot === 1 || $rot === 2) ? $p["x"] - $template->sizeX + 1 : $p["x"];
			$pz = ($rot === 2 || $rot === 3) ? $p["z"] - $template->sizeZ + 1 : $p["z"];
			$py = $ground + $p["y"];
			if(abs($px - $ox) > 96 || abs($px + $template->sizeX - $ox) > 96
				|| abs($pz - $oz) > 96 || abs($pz + $template->sizeZ - $oz) > 96){
				continue;
			}
			if($py < 1 || $py + $template->sizeY > 127){
				continue;
			}
			$pieces[] = new PlacedPiece($template, $px, $py, $pz, 0, null, $p["chests"]);
		}
		return $pieces;
	}
}
