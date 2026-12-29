<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Chest;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;

final class PillagerOutpostBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$variant = $this->native->getStructureVariant("pillager_outpost", $x, $z);
		$rotOverride = $variant !== null ? ($variant["rotation"] & 3) : null;
		$foundation = VanillaBlocks::DIRT()->getStateId();
		$chests = $this->collectChests("pillager_outpost", $x, $z);

		$assembled = $this->assembleJigsawDefinition("pillager_outpost", $random, $x, $z, null, $rotOverride, null, $foundation, 48, true);
		if($assembled !== null && $assembled !== []){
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

		// Fallback when no Java datapack definition is present or assembly produced no solid pieces
		$tower = $this->template("pillageroutpost/watchtower");
		$datapack = $this->library?->datapack();
		if($tower !== null && $datapack !== null){
			$overgrown = $this->template("pillageroutpost/watchtower_overgrown");
			if($overgrown !== null){
				$overgrown = $datapack->applyProcessors($overgrown, "outpost_rot", $random);
				$tower = $tower->overlayNonAir($overgrown);
			}
		}

		$flags = PlacedPiece::BEARD_THIN | PlacedPiece::FOUNDATION;
		$pieces = $this->single($random, $tower, $x, $z, 0, $flags, true, $rotOverride, $chests);
		if($pieces === []){
			return [];
		}

		$features = ["feature_cage1", "feature_cage2", "feature_logs", "feature_targets", "feature_tent1", "feature_tent2"];
		//one feature in up to three of the four directions around the tower
		foreach([[-18, -4], [14, -4], [-4, -18], [-4, 14]] as $i => [$dx, $dz]){
			if($i === 3 || $random->nextBoundedInt(2) === 0){
				continue;
			}
			$feature = $this->template("pillageroutpost/" . $features[$random->nextBoundedInt(count($features))]);
			if($feature !== null){
				$fx = $x + 8 + $dx;
				$fz = $z + 8 + $dz;
				$pieces[] = new PlacedPiece($feature, $fx, max(self::SEA_LEVEL, $this->surface($fx + 4, $fz + 4)), $fz,
					$flags, $foundation);
			}
		}
		return $pieces;
	}
}
