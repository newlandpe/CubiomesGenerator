<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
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
		$py = max(32, min(108, $variant["y"]));
		return [new PlacedPiece($template->rotated($rot), $px, $py, $pz)];
	}
}
