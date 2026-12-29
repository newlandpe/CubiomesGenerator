<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;
use function array_values;
use function is_bool;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function substr;

final class ShipwreckBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$beached = $this->surface($x + 8, $z + 8) >= self::SEA_LEVEL - 2;
		$defRaw = $this->library?->datapack()?->structure($beached ? "shipwreck_beached" : "shipwreck")?->raw;
		if(isset($defRaw["is_beached"]) && is_bool($defRaw["is_beached"])){
			$beached = $defRaw["is_beached"];
		}
		$variant = $this->native->getStructureVariant("shipwreck", $x, $z);
		$rotation = $variant !== null ? ($variant["rotation"] & 3) : null;
		$nativePieces = $this->native->getStructurePieces("shipwreck", $x, $z);
		$template = null;
		$chests = [];
		if($nativePieces !== []){
			$pieceName = $nativePieces[0]["name"];
			$chests = $nativePieces[0]["chests"];
			if(str_starts_with($pieceName, "shipwreck/")){
				$short = substr($pieceName, 10);
				$template = $this->template("shipwreck/$short")
					?? $this->template("shipwreck/" . str_replace("_", "", $short));
			}
		}
		if($template === null){
			$ships = $this->pool("shipwreck");
			if($beached){
				$ships = array_values(array_filter($ships, static fn(string $n) => !str_contains($n, "upsidedown")));
			}
			$template = $this->pick($random, $ships);
		}
		return $this->single($random, $template, $x, $z, $beached ? 3 : 1, PlacedPiece::FLOOD, false, $rotation, $chests);
	}
}
