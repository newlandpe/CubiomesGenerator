<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function ceil;
use function floor;

/**
 * Vanilla EndIslandFeature: inverted stepped end_stone cone shrinking from
 * radius 4..6 down to 0.5 with subtle per-layer drift.
 */
final class EndIslandBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		if($this->native->getSurfaceHeight($x + 8, $z + 8) >= 20){
			return [];
		}

		$endStone = VanillaBlocks::END_STONE()->getStateId();

		/** @var list<array{int, int, int}> $positions */
		$positions = [];
		$f = (float) ($random->nextBoundedInt(3) + 4);
		$minX = $minY = $minZ = 0;
		$maxX = $maxY = $maxZ = 0;
		$ox = 0;
		$oz = 0;

		for($ly = 0; $f > 0.5; --$ly){
			$rMin = (int) floor(-$f);
			$rMax = (int) ceil($f);
			$limit = ($f + 1.0) * ($f + 1.0);
			for($dx = $rMin; $dx <= $rMax; ++$dx){
				for($dz = $rMin; $dz <= $rMax; ++$dz){
					if((float) ($dx * $dx + $dz * $dz) <= $limit){
						$px = $ox + $dx;
						$pz = $oz + $dz;
						$positions[] = [$px, $ly, $pz];
						if($px < $minX) $minX = $px;
						if($px > $maxX) $maxX = $px;
						if($ly < $minY) $minY = $ly;
						if($ly > $maxY) $maxY = $ly;
						if($pz < $minZ) $minZ = $pz;
						if($pz > $maxZ) $maxZ = $pz;
					}
				}
			}
			$f -= (float) ($random->nextBoundedInt(2) + 0.5);
			$ox += $random->nextBoundedInt(3) - 1;
			$oz += $random->nextBoundedInt(3) - 1;
		}

		$sx = $maxX - $minX + 1;
		$sy = $maxY - $minY + 1;
		$sz = $maxZ - $minZ + 1;
		$c = new PieceCanvas($sx, $sy, $sz);
		foreach($positions as [$px, $py, $pz]){
			$c->set($px - $minX, $py - $minY, $pz - $minZ, $endStone);
		}

		$topY = 55 + $random->nextBoundedInt(16);
		return [new PlacedPiece(
			$c->toTemplate(),
			$x + 8 + $minX,
			$topY + $minY,
			$z + 8 + $minZ
		)];
	}
}
