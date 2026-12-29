<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\jigsaw\JigsawAssembler;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Chest;
use pocketmine\utils\Random;

final class BastionBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("bastion", $x, $z);
		$startIdx = $variant !== null ? $variant["start"] : $random->nextBoundedInt(4);
		$startName = match($startIdx){
			0 => "bastion/units/air_base",
			1 => "bastion/hoglin_stable/air_base",
			2 => "bastion/treasure/big_air_full",
			default => "bastion/bridge/starting_pieces/entrance_base",
		};
		$rot = $variant !== null ? ($variant["rotation"] & 3) : $random->nextBoundedInt(4);

		$assembled = $this->assembleJigsawDefinition("bastion_remnant", $random, $x, $z, $startName, $rot);
		if($assembled === null){
			$start = $this->template($startName);
			if($start === null){
				return [];
			}
			$start = $start->rotated($rot);
			$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 64, 6, false);
			$assembled = [];
			foreach($assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), 33, $z + 8 - ($start->sizeZ >> 1)) as $p){
				$assembled[] = $p + ["flags" => 0, "foundation" => null];
			}
		}
		if($assembled === []){
			return [];
		}

		$allChests = $this->collectChests("bastion", $x, $z);
		$assigned = [];
		$perPiece = [];
		foreach($assembled as $i => $p){
			$perPiece[$i] = [];
			foreach($allChests as $ci => $chest){
				if($chest["x"] >= $p["x"] && $chest["x"] < $p["x"] + $p["template"]->sizeX
					&& $chest["z"] >= $p["z"] && $chest["z"] < $p["z"] + $p["template"]->sizeZ){
					$perPiece[$i][] = $chest;
					$assigned[$ci] = true;
				}
			}
		}
		$unmatched = [];
		foreach($allChests as $ci => $chest){
			if(!isset($assigned[$ci])){
				$unmatched[] = $chest;
			}
		}
		if($unmatched !== []){
			foreach($assembled as $i => $p){
				$hasChest = false;
				foreach($p["template"]->tileBlocks as $block){
					if($block instanceof Chest){
						$hasChest = true;
						break;
					}
				}
				if($hasChest){
					foreach($unmatched as $chest){
						$perPiece[$i][] = $chest;
					}
					break;
				}
			}
		}

		$pieces = [];
		foreach($assembled as $i => $p){
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $p["flags"], $p["foundation"], $perPiece[$i]);
		}
		return $pieces;
	}
}
