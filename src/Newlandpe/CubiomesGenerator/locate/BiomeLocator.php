<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\locate;

use Cubiomes\WorldGenerator;
use function round;
use function sqrt;

/** Outward spiral biome search backed directly by ext-cubiomes. */
final class BiomeLocator{

	public const DEFAULT_MAX_RADIUS = 6400;
	public const STEP = 32;

	public static function locate(
		WorldGenerator $native,
		int $dimension,
		string $biomeInput,
		int $originX,
		int $originZ,
		int $maxRadius = self::DEFAULT_MAX_RADIUS
	) : ?LocateResult{
		$entry = BiomeCatalog::resolve($biomeInput);
		if($entry === null || $entry["dimension"] !== $dimension){
			return null;
		}
		$targetId = $entry["id"];
		$yLevels = $entry["yLevels"];

		$bestX = 0;
		$bestZ = 0;
		$bestDistSq = null;

		for($r = 0; $r <= $maxRadius; $r += self::STEP){
			if($bestDistSq !== null && $r * $r >= $bestDistSq){
				break;
			}
			for($dx = -$r; $dx <= $r; $dx += self::STEP){
				$isEdgeX = $dx === -$r || $dx === $r;
				if($r === 0){
					$dzList = [0];
				}elseif($isEdgeX){
					$dzList = null;
				}else{
					$dzList = [-$r, $r];
				}

				if($dzList !== null){
					foreach($dzList as $dz){
						$wx = $originX + $dx;
						$wz = $originZ + $dz;
						$distSq = $dx * $dx + $dz * $dz;
						if($bestDistSq !== null && $distSq >= $bestDistSq){
							continue;
						}
						foreach($yLevels as $sy){
							if($native->getJavaBiomeAt($wx, $sy, $wz) === $targetId){
								$bestX = $wx;
								$bestZ = $wz;
								$bestDistSq = $distSq;
								break;
							}
						}
					}
				}else{
					for($dz = -$r; $dz <= $r; $dz += self::STEP){
						$wx = $originX + $dx;
						$wz = $originZ + $dz;
						$distSq = $dx * $dx + $dz * $dz;
						if($bestDistSq !== null && $distSq >= $bestDistSq){
							continue;
						}
						foreach($yLevels as $sy){
							if($native->getJavaBiomeAt($wx, $sy, $wz) === $targetId){
								$bestX = $wx;
								$bestZ = $wz;
								$bestDistSq = $distSq;
								break;
							}
						}
					}
				}
			}
		}

		if($bestDistSq === null){
			return null;
		}
		$y = ($entry["surface"] && $dimension === \Cubiomes\DIM_OVERWORLD)
			? $native->getSurfaceHeight($bestX, $bestZ)
			: null;
		return new LocateResult($entry["name"], $bestX, $y, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}
}
