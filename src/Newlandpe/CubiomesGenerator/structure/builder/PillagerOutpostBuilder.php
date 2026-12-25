<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;

final class PillagerOutpostBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$tower = $this->template("pillageroutpost/watchtower");
		$flags = PlacedPiece::CLEAR | PlacedPiece::FOUNDATION;
		$variant = $this->native->getStructureVariant("pillager_outpost", $x, $z);
		$pieces = $this->single(
			$random,
			$tower,
			$x,
			$z,
			0,
			$flags,
			true,
			$variant !== null ? ($variant["rotation"] & 3) : null,
			$this->collectChests("pillager_outpost", $x, $z)
		);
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
					$flags, VanillaBlocks::DIRT()->getStateId());
			}
		}
		return $pieces;
	}
}
