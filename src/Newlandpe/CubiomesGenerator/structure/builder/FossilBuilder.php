<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\utils\Random;

final class FossilBuilder extends TemplateStructureBuilder{

	public function __construct(?StructureLibrary $library, WorldGenerator $native, int $seed, private readonly bool $deep){
		parent::__construct($library, $native, $seed);
	}

	/**
	 * Buried bones with a few ores in them: coal near the surface, diamonds deep down.
	 * Uses Java fossil_rot + fossil_coal/fossil_diamonds processors when a datapack is present.
	 */
	public function build(StructureRequest $request, Random $random) : array{
		$structure = $request->data;
		$deep = $this->deep;
		$x = $structure["x"] ?? $request->x;
		$z = $structure["z"] ?? $request->z;
		$datapack = $this->library?->datapack();

		if(isset($structure["fossilIndex"], $structure["y"], $structure["rotation"], $structure["sx"], $structure["sz"])){
			$idx = $structure["fossilIndex"];
			$kind = $idx < 4 ? "spine" : "skull";
			$num = $idx < 4 ? ($idx + 1) : ($idx - 3);
			$rot = $structure["rotation"] & 3;
			$px = ($rot === 1 || $rot === 2) ? $x - $structure["sx"] + 1 : $x;
			$pz = ($rot === 2 || $rot === 3) ? $z - $structure["sz"] + 1 : $z;

			if($datapack === null){
				return [];
			}
			$bones = $this->template("fossil/{$kind}_$num");
			if($bones === null){
				return [];
			}
			$bones = $datapack->applyProcessors($bones, "fossil_rot", $random);
			$ores = $this->template("fossil/{$kind}_{$num}_coal");
			if($ores !== null){
				$ores = $datapack->applyProcessors($ores, $deep ? "fossil_diamonds" : "fossil_coal", $random);
				$bones = $bones->overlayNonAir($ores);
			}
			return [new PlacedPiece($bones->rotated($rot), $px, $structure["y"], $pz)];
		}

		$kind = $random->nextBoundedInt(2) === 0 ? "skull" : "spine";
		$num = 1 + $random->nextBoundedInt(4);
		$y = $deep ? -55 + $random->nextBoundedInt(40) : $this->surface($x + 8, $z + 8) - 15 - $random->nextBoundedInt(10);

		if($datapack === null){
			return [];
		}
		$bones = $this->template("fossil/{$kind}_$num");
		if($bones === null){
			return [];
		}
		$bones = $datapack->applyProcessors($bones, "fossil_rot", $random);
		$ores = $this->template("fossil/{$kind}_{$num}_coal");
		if($ores !== null){
			$ores = $datapack->applyProcessors($ores, $deep ? "fossil_diamonds" : "fossil_coal", $random);
			$bones = $bones->overlayNonAir($ores);
		}
		return [new PlacedPiece($bones->rotated($random->nextBoundedInt(4)), $x + $random->nextBoundedInt(8), $y, $z + $random->nextBoundedInt(8))];
	}
}
