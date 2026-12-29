<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\AmethystCluster;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use function sqrt;

/**
 * Vanilla GeodeFeature: organic multi-point inverse-distance shell with
 * smooth_basalt, calcite, amethyst_block, budding_amethyst, optional crack,
 * and directional amethyst clusters/buds on exposed budding faces.
 */
final class GeodeBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;

		$radius = 7;
		$size = $radius * 2 + 1;
		$c = new PieceCanvas($size, $size, $size);

		$basalt = self::state("minecraft:smooth_basalt", VanillaBlocks::BASALT());
		$calcite = VanillaBlocks::CALCITE()->getStateId();
		$amethyst = VanillaBlocks::AMETHYST()->getStateId();
		$budding = VanillaBlocks::BUDDING_AMETHYST()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$clusterStates = [
			AmethystCluster::STAGE_SMALL_BUD => [],
			AmethystCluster::STAGE_MEDIUM_BUD => [],
			AmethystCluster::STAGE_LARGE_BUD => [],
			AmethystCluster::STAGE_CLUSTER => [],
		];
		foreach(Facing::ALL as $face){
			foreach($clusterStates as $stage => $_){
				$clusterStates[$stage][$face] = VanillaBlocks::AMETHYST_CLUSTER()
					->setFacing($face)
					->setStage($stage)
					->getStateId();
			}
		}

		// 3-5 distribution points inside inner sphere (vanilla GeodeFeature)
		$pointCount = 3 + $random->nextBoundedInt(3);
		/** @var list<array{float, float, float}> $points */
		$points = [];
		for($i = 0; $i < $pointCount; ++$i){
			$points[] = [
				$radius + ($random->nextFloat() * 4.4 - 2.2),
				$radius + ($random->nextFloat() * 4.4 - 2.2),
				$radius + ($random->nextFloat() * 4.4 - 2.2),
			];
		}

		// 95% chance of a crack opening on one side
		$hasCrack = $random->nextBoundedInt(20) !== 0;
		$crackX = $radius + ($random->nextFloat() * 4.0 - 2.0);
		$crackY = $radius + ($random->nextFloat() * 4.0 - 2.0);
		$crackZ = $radius + ($random->nextFloat() * 4.0 - 2.0);

		// tuned inverse-distance thresholds proportional to point count
		$outerThresh = $pointCount * 0.165;
		$middleThresh = $pointCount * 0.215;
		$innerThresh = $pointCount * 0.27;
		$fillingThresh = $pointCount * 0.355;

		/** @var list<array{int, int, int}> $buddingPositions */
		$buddingPositions = [];

		for($lx = 0; $lx < $size; ++$lx){
			for($ly = 0; $ly < $size; ++$ly){
				for($lz = 0; $lz < $size; ++$lz){
					$sum = 0.0;
					foreach($points as [$px, $py, $pz]){
						$dx = $lx - $px;
						$dy = $ly - $py;
						$dz = $lz - $pz;
						$sum += 1.0 / (sqrt($dx * $dx + $dy * $dy + $dz * $dz) + 0.5);
					}
					// subtle deterministic positional jitter (±0.06)
					$sum += ($random->nextFloat() * 0.12 - 0.06);

					if($sum < $outerThresh){
						continue;
					}

					// check crack opening through the outer shells
					if($hasCrack){
						$cdx = $lx - $crackX;
						$cdy = $ly - $crackY;
						$cdz = $lz - $crackZ;
						$crackVal = 1.0 / (sqrt($cdx * $cdx + $cdy * $cdy + $cdz * $cdz) + 0.5);
						if($crackVal > 0.33){
							$c->set($lx, $ly, $lz, $air);
							continue;
						}
					}

					if($sum >= $fillingThresh){
						$c->set($lx, $ly, $lz, $air);
					}elseif($sum >= $innerThresh){
						if($random->nextBoundedInt(12) === 0){
							$c->set($lx, $ly, $lz, $budding);
							$buddingPositions[] = [$lx, $ly, $lz];
						}else{
							$c->set($lx, $ly, $lz, $amethyst);
						}
					}elseif($sum >= $middleThresh){
						$c->set($lx, $ly, $lz, $calcite);
					}else{
						$c->set($lx, $ly, $lz, $basalt);
					}
				}
			}
		}

		// grow directional buds & clusters on exposed budding_amethyst faces
		foreach($buddingPositions as [$bx, $by, $bz]){
			foreach(Facing::ALL as $face){
				[$ox, $oy, $oz] = Facing::OFFSET[$face];
				$nx = $bx + $ox;
				$ny = $by + $oy;
				$nz = $bz + $oz;
				if($c->get($nx, $ny, $nz) !== $air){
					continue;
				}
				if($random->nextBoundedInt(100) >= 35){
					continue;
				}
				$roll = $random->nextBoundedInt(10);
				$stage = match(true){
					$roll < 2 => AmethystCluster::STAGE_SMALL_BUD,
					$roll < 4 => AmethystCluster::STAGE_MEDIUM_BUD,
					$roll < 7 => AmethystCluster::STAGE_LARGE_BUD,
					default => AmethystCluster::STAGE_CLUSTER,
				};
				$c->set($nx, $ny, $nz, $clusterStates[$stage][$face]);
			}
		}

		$py = -48 + $random->nextBoundedInt(68);
		return [new PlacedPiece($c->toTemplate(), $x - $radius, $py, $z - $radius)];
	}
}
