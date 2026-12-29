<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\locate;

use Cubiomes\WorldGenerator;
use function ceil;
use function hash;
use function hexdec;
use function intdiv;
use function min;
use function round;
use function sqrt;
use function substr;

/** Outward spiral structure search backed directly by ext-cubiomes. */
final class StructureLocator{

	private const WARM_OCEAN = 44;
	private const CORAL_RARITY = 4;

	public static function locate(
		WorldGenerator $native,
		int $seed,
		int $dimension,
		string $structureInput,
		int $originX,
		int $originZ,
		?int $maxRadius = null
	) : ?LocateResult{
		$entry = StructureCatalog::resolve($structureInput, $dimension);
		if($entry === null){
			return null;
		}
		$radius = $maxRadius ?? $entry["maxRadius"];

		return match($entry["source"]){
			"stronghold" => self::locateStronghold($native, $entry["name"], $originX, $originZ),
			"end_gateway" => self::locateEndGateway($native, $entry["name"], $originX, $originZ, $radius),
			"fossil", "deep_fossil" => self::locateFossil($native, $entry["name"], $entry["nativeType"], $originX, $originZ, $radius),
			"coral" => self::locateCoral($native, $seed, $entry["name"], $originX, $originZ, $radius),
			"cubiomes" => self::locateCubiomes($native, $entry["name"], $entry["nativeType"], $entry["stepChunks"], $originX, $originZ, $radius),
		};
	}

	private static function locateStronghold(WorldGenerator $native, string $name, int $originX, int $originZ) : ?LocateResult{
		$bestX = 0;
		$bestZ = 0;
		$bestDistSq = null;
		foreach($native->getStrongholds(128) as $sh){
			$dx = $sh["x"] - $originX;
			$dz = $sh["z"] - $originZ;
			$distSq = $dx * $dx + $dz * $dz;
			if($bestDistSq === null || $distSq < $bestDistSq){
				$bestX = $sh["x"];
				$bestZ = $sh["z"];
				$bestDistSq = $distSq;
			}
		}
		if($bestDistSq === null){
			return null;
		}
		return new LocateResult($name, $bestX, null, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}

	private static function locateEndGateway(WorldGenerator $native, string $name, int $originX, int $originZ, int $maxRadius) : ?LocateResult{
		$bestX = 0;
		$bestY = 75;
		$bestZ = 0;
		$bestDistSq = null;
		foreach($native->getFixedEndGateways() as $gw){
			$dx = $gw["x"] - $originX;
			$dz = $gw["z"] - $originZ;
			$distSq = $dx * $dx + $dz * $dz;
			if($bestDistSq === null || $distSq < $bestDistSq){
				$bestX = $gw["x"];
				$bestZ = $gw["z"];
				$bestDistSq = $distSq;
			}
		}

		$searchRadius = $bestDistSq !== null
			? min($maxRadius, (int) ceil(sqrt((float) $bestDistSq)))
			: $maxRadius;
		$step = 3;
		$maxChunks = intdiv($searchRadius, 16);
		$ocx = $originX >> 4;
		$ocz = $originZ >> 4;

		for($r = 0; $r <= $maxChunks; $r += $step){
			if($bestDistSq !== null && ($r - 2) * 16 > sqrt((float) $bestDistSq)){
				break;
			}
			self::visitRing($r, $step, static function(int $rcx, int $rcz) use ($native, $ocx, $ocz, $originX, $originZ, &$bestX, &$bestY, &$bestZ, &$bestDistSq) : void{
				foreach($native->getStructuresForChunk($ocx + $rcx, $ocz + $rcz) as $s){
					if($s["type"] !== "end_gateway"){
						continue;
					}
					$dx = $s["x"] - $originX;
					$dz = $s["z"] - $originZ;
					$distSq = $dx * $dx + $dz * $dz;
					if($bestDistSq === null || $distSq < $bestDistSq){
						$bestX = $s["x"];
						$bestY = null;
						$bestZ = $s["z"];
						$bestDistSq = $distSq;
					}
				}
			});
		}

		if($bestDistSq === null){
			return null;
		}
		return new LocateResult($name, $bestX, $bestY, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}

	private static function locateFossil(WorldGenerator $native, string $name, string $nativeType, int $originX, int $originZ, int $maxRadius) : ?LocateResult{
		$step = 3;
		$maxChunks = intdiv($maxRadius, 16);
		$ocx = $originX >> 4;
		$ocz = $originZ >> 4;
		$bestX = 0;
		$bestY = 0;
		$bestZ = 0;
		$bestDistSq = null;

		for($r = 0; $r <= $maxChunks; $r += $step){
			if($bestDistSq !== null && ($r - 1) * 16 > sqrt((float) $bestDistSq)){
				break;
			}
			self::visitRing($r, $step, static function(int $rcx, int $rcz) use ($native, $nativeType, $ocx, $ocz, $originX, $originZ, &$bestX, &$bestY, &$bestZ, &$bestDistSq) : void{
				foreach($native->getFossilsForChunk($ocx + $rcx, $ocz + $rcz) as $f){
					if($f["type"] !== $nativeType){
						continue;
					}
					$dx = $f["x"] - $originX;
					$dz = $f["z"] - $originZ;
					$distSq = $dx * $dx + $dz * $dz;
					if($bestDistSq === null || $distSq < $bestDistSq){
						$bestX = $f["x"];
						$bestY = $f["y"];
						$bestZ = $f["z"];
						$bestDistSq = $distSq;
					}
				}
			});
		}

		if($bestDistSq === null){
			return null;
		}
		return new LocateResult($name, $bestX, $bestY, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}

	private static function locateCoral(WorldGenerator $native, int $seed, string $name, int $originX, int $originZ, int $maxRadius) : ?LocateResult{
		$maxChunks = intdiv($maxRadius, 16);
		$ocx = $originX >> 4;
		$ocz = $originZ >> 4;
		$bestX = 0;
		$bestZ = 0;
		$bestDistSq = null;

		for($r = 0; $r <= $maxChunks; ++$r){
			if($bestDistSq !== null && ($r - 1) * 16 > sqrt((float) $bestDistSq)){
				break;
			}
			self::visitRing($r, 1, static function(int $rcx, int $rcz) use ($native, $seed, $ocx, $ocz, $originX, $originZ, &$bestX, &$bestZ, &$bestDistSq) : void{
				$cx = $ocx + $rcx;
				$cz = $ocz + $rcz;
				if(hexdec(substr(hash("xxh64", "$seed:feature:coral:$cx:$cz"), 0, 8)) % self::CORAL_RARITY !== 0){
					return;
				}
				$wx = ($cx << 4) + 8;
				$wz = ($cz << 4) + 8;
				$dx = $wx - $originX;
				$dz = $wz - $originZ;
				$distSq = $dx * $dx + $dz * $dz;
				if($bestDistSq !== null && $distSq >= $bestDistSq){
					return;
				}
				if($native->getJavaBiomeAt($wx, 63, $wz) === self::WARM_OCEAN){
					$bestX = $wx;
					$bestZ = $wz;
					$bestDistSq = $distSq;
				}
			});
		}

		if($bestDistSq === null){
			return null;
		}
		return new LocateResult($name, $bestX, 62, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}

	private static function locateCubiomes(
		WorldGenerator $native,
		string $name,
		string $nativeType,
		int $step,
		int $originX,
		int $originZ,
		int $maxRadius
	) : ?LocateResult{
		$maxChunks = intdiv($maxRadius, 16);
		$ocx = $originX >> 4;
		$ocz = $originZ >> 4;
		$margin = intdiv($step, 2) + 1;
		$bestX = 0;
		$bestZ = 0;
		$bestDistSq = null;

		for($r = 0; $r <= $maxChunks; $r += $step){
			if($bestDistSq !== null && ($r - $margin) * 16 > sqrt((float) $bestDistSq)){
				break;
			}
			self::visitRing($r, $step, static function(int $rcx, int $rcz) use ($native, $nativeType, $ocx, $ocz, $originX, $originZ, &$bestX, &$bestZ, &$bestDistSq) : void{
				foreach($native->getStructuresForChunk($ocx + $rcx, $ocz + $rcz) as $s){
					if($s["type"] !== $nativeType){
						continue;
					}
					$dx = $s["x"] - $originX;
					$dz = $s["z"] - $originZ;
					$distSq = $dx * $dx + $dz * $dz;
					if($bestDistSq === null || $distSq < $bestDistSq){
						$bestX = $s["x"];
						$bestZ = $s["z"];
						$bestDistSq = $distSq;
					}
				}
			});
		}

		if($bestDistSq === null){
			return null;
		}
		return new LocateResult($name, $bestX, null, $bestZ, (int) round(sqrt((float) $bestDistSq)));
	}

	/** @param \Closure(int, int) : void $fn */
	private static function visitRing(int $r, int $step, \Closure $fn) : void{
		if($r === 0){
			$fn(0, 0);
			return;
		}
		for($dx = -$r; $dx <= $r; $dx += $step){
			if($dx === -$r || $dx === $r){
				for($dz = -$r; $dz <= $r; $dz += $step){
					$fn($dx, $dz);
				}
			}else{
				$fn($dx, -$r);
				$fn($dx, $r);
			}
		}
	}
}
