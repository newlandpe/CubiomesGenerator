<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

final class FossilBuilder extends TemplateStructureBuilder{

	public function __construct(?StructureLibrary $library, WorldGenerator $native, int $seed, private readonly bool $deep){
		parent::__construct($library, $native, $seed);
	}

	/**
	 * Buried bones with a few ores in them: coal near the surface, diamonds deep down.
	 */
	public function build(StructureRequest $request, Random $random) : array{
		$structure = $request->data;
		$deep = $this->deep;
		$x = $structure["x"];
		$z = $structure["z"];
		$ore = ($deep ? VanillaBlocks::DEEPSLATE_DIAMOND_ORE() : VanillaBlocks::COAL_ORE())->getStateId();

		if(isset($structure["fossilIndex"], $structure["y"], $structure["rotation"], $structure["sx"], $structure["sz"])){
			$idx = $structure["fossilIndex"];
			$name = $idx < 4 ? "fossil_spine_0" . ($idx + 1) : "fossil_skull_0" . ($idx - 3);
			$template = $this->template("fossils/$name");
			if($template === null){
				return [];
			}
			$blocks = [];
			$numOreBlocks = $structure["numOreBlocks"] ?? -1;
			if($numOreBlocks >= 0){
				$orePlaced = 0;
				foreach($template->blocks as $index => $id){
					$roll = $random->nextBoundedInt(100);
					if($roll < 10){
						continue;
					}
					if($orePlaced < $numOreBlocks && $roll < 19){
						$blocks[$index] = $ore;
						++$orePlaced;
					}else{
						$blocks[$index] = $id;
					}
				}
			}else{
				foreach($template->blocks as $index => $id){
					$roll = $random->nextBoundedInt(20);
					if($roll >= 2){
						$blocks[$index] = $roll < 4 ? $ore : $id;
					}
				}
			}
			$rot = $structure["rotation"] & 3;
			$bones = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))->rotated($rot);
			$px = ($rot === 1 || $rot === 2) ? $x - $structure["sx"] + 1 : $x;
			$pz = ($rot === 2 || $rot === 3) ? $z - $structure["sz"] + 1 : $z;
			return [new PlacedPiece($bones, $px, $structure["y"], $pz)];
		}

		$name = $random->nextBoundedInt(2) === 0 ? "fossil_skull_0" : "fossil_spine_0";
		$template = $this->template("fossils/$name" . (1 + $random->nextBoundedInt(4)));
		if($template === null){
			return [];
		}
		//BDS has the bones only: add the ores and let a few blocks go missing
		$blocks = [];
		foreach($template->blocks as $index => $id){
			$roll = $random->nextBoundedInt(20);
			if($roll >= 2){
				$blocks[$index] = $roll < 4 ? $ore : $id;
			}
		}
		$bones = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))
			->rotated($random->nextBoundedInt(4));
		$y = $deep ? -55 + $random->nextBoundedInt(40) : $this->surface($x + 8, $z + 8) - 15 - $random->nextBoundedInt(10);
		return [new PlacedPiece($bones, $x + $random->nextBoundedInt(8), $y, $z + $random->nextBoundedInt(8))];
	}
}
