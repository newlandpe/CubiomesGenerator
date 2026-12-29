<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Flower;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\TallGrass;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function cos;
use function count;
use function floor;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;
use function round;
use function sin;

/**
 * Deterministic, chunk-clipped generator for vanilla Java Edition
 * worldgen/configured_feature minecraft:tree definitions.
 *
 * Every random draw runs unconditionally even when blocks fall outside the
 * target chunk so neighbouring chunks always agree on every crossing canopy,
 * branch, root, vine, and cocoa pod.
 */
final class JavaTreeGenerator{

	/** @var list<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST> */
	private const HORIZONTAL = [Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST];

	/** @var array<int, bool> */
	private array $leafReplaceable = [];
	/** @var array<int, bool> */
	private array $logReplaceable = [];
	/** @var array<int, bool> */
	private array $soilReplaceable = [];

	/** @var list<array{int, int, int}> */
	private array $logPositions = [];
	/** @var list<array{int, int, int}> */
	private array $leafPositions = [];
	private bool $trackLogs = false;
	private bool $trackLeaves = false;

	public function generate(
		TreeFeature $feature,
		Random $random,
		Chunk $chunk,
		int $chunkX,
		int $chunkZ,
		int $ox,
		int $groundY,
		int $oz,
		int $minY,
		int $maxY
	) : void{
		$this->logPositions = [];
		$this->leafPositions = [];
		$this->trackLogs = false;
		$this->trackLeaves = false;
		foreach($feature->decorators as $dec){
			$dt = $dec["type"] ?? null;
			if($dt === "trunk_vine" || $dt === "cocoa"){
				$this->trackLogs = true;
			}elseif($dt === "leave_vine" || $dt === "attached_to_leaves"){
				$this->trackLeaves = true;
			}
		}

		$baseY = $groundY + 1;
		if($feature->rootType === "mangrove_root_placer" && $feature->rootConfig !== null){
			$rootOffset = $this->evalIntProvider($feature->rootConfig["trunk_offset_y"] ?? 2, $random);
			$baseY = $groundY + 1 + $rootOffset;
			$this->placeMangroveRoots($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $baseY, $oz, $minY, $maxY);
		}
		if($baseY <= $minY || $baseY >= $maxY - 4){
			return;
		}

		$baseHeight = (int) ($feature->trunkConfig["base_height"] ?? 4);
		$randA = max(0, (int) ($feature->trunkConfig["height_rand_a"] ?? 0));
		$randB = max(0, (int) ($feature->trunkConfig["height_rand_b"] ?? 0));
		$height = $baseHeight + $random->nextBoundedInt($randA + 1) + $random->nextBoundedInt($randB + 1);
		if($baseY + $height + 4 > $maxY){
			return;
		}

		$isDouble = $feature->trunkType === "giant_trunk_placer"
			|| $feature->trunkType === "mega_jungle_trunk_placer"
			|| $feature->trunkType === "dark_oak_trunk_placer";
		$width = $isDouble ? 2 : 1;

		for($dx = 0; $dx < $width; ++$dx){
			for($dz = 0; $dz < $width; ++$dz){
				if($feature->dirtState !== null){
					$this->setSoil($chunk, $chunkX, $chunkZ, $ox + $dx, $groundY, $oz + $dz, $feature->dirtState, $minY, $maxY);
				}
				if($isDouble){
					$colX = $ox + $dx;
					$colZ = $oz + $dz;
					$inChunk = ($colX >> 4) === $chunkX && ($colZ >> 4) === $chunkZ;
					for($sy = -1; $sy >= -6; --$sy){
						$wy = $baseY + $sy;
						if($wy < $minY){
							break;
						}
						if($inChunk){
							$existing = $chunk->getBlockStateId($colX & 15, $wy, $colZ & 15);
							if(!$this->canReplaceLog($existing)){
								if($feature->dirtState !== null){
									$this->setSoil($chunk, $chunkX, $chunkZ, $colX, $wy, $colZ, $feature->dirtState, $minY, $maxY);
								}
								break;
							}
						}
						$this->setLog($chunk, $chunkX, $chunkZ, $colX, $wy, $colZ, $feature->trunkStates["y"], $minY, $maxY, false);
					}
				}
			}
		}

		$attachments = match($feature->trunkType){
			"giant_trunk_placer" => $this->placeGiantTrunk($feature, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"mega_jungle_trunk_placer" => $this->placeMegaJungleTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"dark_oak_trunk_placer" => $this->placeDarkOakTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"forking_trunk_placer" => $this->placeForkingTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"bending_trunk_placer" => $this->placeBendingTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"fancy_trunk_placer" => $this->placeFancyTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $baseHeight, $randA, $minY, $maxY),
			"cherry_trunk_placer" => $this->placeCherryTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			"upwards_branching_trunk_placer" => $this->placeUpwardsBranchingTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
			default => $this->placeStraightTrunk($feature, $chunk, $chunkX, $chunkZ, $ox, $baseY, $oz, $height, $minY, $maxY),
		};

		foreach($attachments as [$ax, $ay, $az, $radOff, $doubleTrunk]){
			$this->placeFoliage($feature, $random, $chunk, $chunkX, $chunkZ, $ax, $ay, $az, $radOff, $doubleTrunk, $height, $minY, $maxY);
		}

		$this->applyDecorators($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $baseY, $oz, $minY, $maxY);
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeStraightTrunk(TreeFeature $f, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}
		return [[$ox, $baseY + $height, $oz, 0, false]];
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeGiantTrunk(TreeFeature $f, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
			if($i < $height - 1){
				$this->setLog($c, $cx, $cz, $ox + 1, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
				$this->setLog($c, $cx, $cz, $ox + 1, $baseY + $i, $oz + 1, $f->trunkStates["y"], $minY, $maxY);
				$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz + 1, $f->trunkStates["y"], $minY, $maxY);
			}
		}
		return [[$ox, $baseY + $height, $oz, 0, true]];
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeMegaJungleTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$attachments = $this->placeGiantTrunk($f, $c, $cx, $cz, $ox, $baseY, $oz, $height, $minY, $maxY);

		for($i = $height - 2 - $r->nextBoundedInt(4); $i > (int) ($height / 2); $i -= 2 + $r->nextBoundedInt(4)){
			$angle = $r->nextFloat() * 6.2831853;
			$bx = $ox;
			$bz = $oz;
			$by = $baseY + $i;
			for($step = 0; $step < 5; ++$step){
				$bx = $ox + (int) (1.5 + cos($angle) * $step);
				$bz = $oz + (int) (1.5 + sin($angle) * $step);
				$by = $baseY + $i - 3 + (int) ($step / 2);
				$this->setLog($c, $cx, $cz, $bx, $by, $bz, $f->trunkStates["y"], $minY, $maxY);
			}
			$attachments[] = [$bx, $by + 1, $bz, -2, false];
		}

		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeDarkOakTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$dir = self::HORIZONTAL[$r->nextBoundedInt(4)];
		[$ddx, $ddz] = self::horizontalOffset($dir);
		$leanStart = $height - $r->nextBoundedInt(4);
		$leanSteps = 2 - $r->nextBoundedInt(3);

		$px = $ox;
		$pz = $oz;
		$topY = $baseY + $height - 1;
		for($i = 0; $i < $height; ++$i){
			if($i >= $leanStart && $leanSteps > 0){
				$px += $ddx;
				$pz += $ddz;
				--$leanSteps;
			}
			$ly = $baseY + $i;
			$this->setLog($c, $cx, $cz, $px, $ly, $pz, $f->trunkStates["y"], $minY, $maxY);
			$this->setLog($c, $cx, $cz, $px + 1, $ly, $pz, $f->trunkStates["y"], $minY, $maxY);
			$this->setLog($c, $cx, $cz, $px, $ly, $pz + 1, $f->trunkStates["y"], $minY, $maxY);
			$this->setLog($c, $cx, $cz, $px + 1, $ly, $pz + 1, $f->trunkStates["y"], $minY, $maxY);
		}

		$attachments = [[$px, $topY, $pz, 0, true]];
		for($bx = -1; $bx <= 2; ++$bx){
			for($bz = -1; $bz <= 2; ++$bz){
				if(($bx < 0 || $bx > 1 || $bz < 0 || $bz > 1) && $r->nextBoundedInt(3) <= 0){
					$branchLen = $r->nextBoundedInt(3) + 2;
					for($k = 0; $k < $branchLen; ++$k){
						$this->setLog($c, $cx, $cz, $ox + $bx, $topY - $k - 1, $oz + $bz, $f->trunkStates["y"], $minY, $maxY);
					}
					$attachments[] = [$ox + $bx, $topY, $oz + $bz, 0, false];
				}
			}
		}
		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeForkingTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$dir = self::HORIZONTAL[$r->nextBoundedInt(4)];
		[$ddx, $ddz] = self::horizontalOffset($dir);
		$leanStart = $height - $r->nextBoundedInt(4) - 1;
		$leanSteps = 3 - $r->nextBoundedInt(3);

		$px = $ox;
		$pz = $oz;
		$topY = $baseY;
		for($i = 0; $i < $height; ++$i){
			$ly = $baseY + $i;
			if($i >= $leanStart && $leanSteps > 0){
				$px += $ddx;
				$pz += $ddz;
				--$leanSteps;
			}
			$this->setLog($c, $cx, $cz, $px, $ly, $pz, $f->trunkStates["y"], $minY, $maxY);
			$topY = $ly;
		}
		$attachments = [[$px, $topY + 1, $pz, 1, false]];

		$altDir = self::HORIZONTAL[$r->nextBoundedInt(4)];
		if($altDir !== $dir){
			[$adx, $adz] = self::horizontalOffset($altDir);
			$forkStart = $leanStart - $r->nextBoundedInt(2) - 1;
			$forkSteps = 1 + $r->nextBoundedInt(3);
			$fx = $ox;
			$fz = $oz;
			$fy = $baseY + $forkStart;
			$placed = false;
			for($j = $forkStart; $j < $height && $forkSteps > 0; ++$j){
				if($j >= 1){
					$fx += $adx;
					$fz += $adz;
					$fy = $baseY + $j;
					$this->setLog($c, $cx, $cz, $fx, $fy, $fz, $f->trunkStates["y"], $minY, $maxY);
					$placed = true;
				}
				--$forkSteps;
			}
			if($placed){
				$attachments[] = [$fx, $fy + 1, $fz, 0, false];
			}
		}

		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeBendingTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$dir = self::HORIZONTAL[$r->nextBoundedInt(4)];
		[$ddx, $ddz] = self::horizontalOffset($dir);
		$maxIdx = $height - 1;
		$minHeightForLeaves = (int) ($f->trunkConfig["min_height_for_leaves"] ?? 3);

		$px = $ox;
		$pz = $oz;
		$py = $baseY;
		$attachments = [];
		for($i = 0; $i <= $maxIdx; ++$i){
			if($i + 1 >= $maxIdx + (int) ($r->nextBoundedInt(2))){
				$px += $ddx;
				$pz += $ddz;
			}
			$this->setLog($c, $cx, $cz, $px, $py, $pz, $f->trunkStates["y"], $minY, $maxY);
			if($i >= $minHeightForLeaves){
				$attachments[] = [$px, $py, $pz, 0, false];
			}
			++$py;
		}

		$bendLen = $this->evalIntProvider($f->trunkConfig["bend_length"] ?? 1, $r);
		for($j = 0; $j <= $bendLen; ++$j){
			$this->setLog($c, $cx, $cz, $px, $py, $pz, $f->trunkStates["y"], $minY, $maxY);
			$attachments[] = [$px, $py, $pz, 0, false];
			$px += $ddx;
			$pz += $ddz;
		}

		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeFancyTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $baseHeight, int $randA, int $minY, int $maxY) : array{
		$totalH = max(5, $baseHeight + $r->nextBoundedInt($randA + 1) + 2);
		if($baseY + $totalH + 4 > $maxY){
			$totalH = max(5, $maxY - $baseY - 4);
		}
		$trunkH = max(3, $totalH - 2);
		for($i = 0; $i < $trunkH; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}

		$attachments = [[$ox, $baseY + $totalH - 1, $oz, 0, false]];
		$clusterCount = 2 + $r->nextBoundedInt(4);
		$minBranchY = max(2, (int) floor($totalH * 0.3));
		$maxBranchY = max($minBranchY, $totalH - 2);
		$span = max(1, $maxBranchY - $minBranchY + 1);
		for($b = 0; $b < $clusterCount; ++$b){
			$relY = $minBranchY + $r->nextBoundedInt($span);
			$angle = $r->nextFloat() * 6.2831853;
			$dist = 1.5 + $r->nextFloat() * 2.5;
			$bx = $ox + (int) round(cos($angle) * $dist);
			$bz = $oz + (int) round(sin($angle) * $dist);
			$by = $baseY + $relY;
			$startY = min($baseY + $trunkH - 1, max($baseY + 1, $by - (int) round($dist * 0.381)));
			$this->placeLine($c, $cx, $cz, $ox, $startY, $oz, $bx, $by, $bz, $f->trunkStates, $minY, $maxY);
			$attachments[] = [$bx, $by, $bz, 0, false];
		}

		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeCherryTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$branchCount = $this->evalIntProvider($f->trunkConfig["branch_count"] ?? 2, $r);
		$placeCount = $branchCount === 3 ? 2 : max(1, min(2, $branchCount));
		$trunkCrown = $branchCount >= 3;

		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}

		$dirIdx = $r->nextBoundedInt(4);
		$attachments = [];
		for($b = 0; $b < $placeCount; ++$b){
			$dir = self::HORIZONTAL[($dirIdx + $b * 2) & 3];
			[$dx, $dz] = self::horizontalOffset($dir);
			$axisState = $dx !== 0 ? $f->trunkStates["x"] : $f->trunkStates["z"];

			$hLen = $this->evalIntProvider($f->trunkConfig["branch_horizontal_length"] ?? 3, $r);
			$startOff = $this->evalIntProvider($f->trunkConfig["branch_start_offset_from_top"] ?? -3, $r);
			$endOff = $this->evalIntProvider($f->trunkConfig["branch_end_offset_from_top"] ?? 0, $r);
			$by = $baseY + max(2, $height + $startOff);
			$targetY = $baseY + max(3, $height + $endOff);

			$bx = $ox;
			$bz = $oz;
			for($s = 1; $s <= $hLen; ++$s){
				$bx += $dx;
				$bz += $dz;
				$this->setLog($c, $cx, $cz, $bx, $by, $bz, $axisState, $minY, $maxY);
				if($by < $targetY && $s >= $hLen - 1){
					++$by;
					$this->setLog($c, $cx, $cz, $bx, $by, $bz, $f->trunkStates["y"], $minY, $maxY);
				}
			}
			while($by < $targetY){
				++$by;
				$this->setLog($c, $cx, $cz, $bx, $by, $bz, $f->trunkStates["y"], $minY, $maxY);
			}
			$attachments[] = [$bx, $by, $bz, 0, false];
		}

		if($trunkCrown){
			$attachments[] = [$ox, $baseY + $height - 1, $oz, 0, false];
		}

		return $attachments;
	}

	/** @return list<array{int, int, int, int, bool}> */
	private function placeUpwardsBranchingTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $baseY, int $oz, int $height, int $minY, int $maxY) : array{
		$branchProb = $this->toFloat($f->trunkConfig["place_branch_per_log_probability"] ?? 0.5, 0.5);
		$attachments = [];
		for($i = 0; $i < $height; ++$i){
			$ly = $baseY + $i;
			$this->setLog($c, $cx, $cz, $ox, $ly, $oz, $f->trunkStates["y"], $minY, $maxY);
			if($i > 0 && $r->nextFloat() < $branchProb){
				$dir = self::HORIZONTAL[$r->nextBoundedInt(4)];
				[$dx, $dz] = self::horizontalOffset($dir);
				$branchLen = $this->evalIntProvider($f->trunkConfig["extra_branch_length"] ?? 1, $r);
				$branchSteps = $this->evalIntProvider($f->trunkConfig["extra_branch_steps"] ?? 3, $r);
				$bx = $ox + $dx;
				$bz = $oz + $dz;
				$by = $ly;
				$lastX = $ox;
				$lastY = $ly;
				$lastZ = $oz;
				$placedBranch = false;
				for($s = 0; $s < $branchSteps; ++$s){
					$this->setLog($c, $cx, $cz, $bx, $by, $bz, $f->trunkStates["y"], $minY, $maxY);
					$lastX = $bx;
					$lastY = $by;
					$lastZ = $bz;
					$placedBranch = true;
					++$by;
					if($s < $branchLen){
						$bx += $dx;
						$bz += $dz;
					}
				}
				if($placedBranch){
					$attachments[] = [$lastX, $lastY + 1, $lastZ, 0, false];
				}
			}
		}
		$attachments[] = [$ox, $baseY + $height, $oz, 0, false];
		return $attachments;
	}

	private function placeMangroveRoots(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $baseY, int $oz, int $minY, int $maxY) : void{
		if($f->rootState === null || $f->rootConfig === null){
			return;
		}
		$muddy = $f->muddyRootState ?? $f->rootState;
		$above = $f->aboveRootState;
		$aboveCfg = $f->rootConfig["above_root_placement"] ?? null;
		$aboveChance = is_array($aboveCfg) ? $this->toFloat($aboveCfg["above_root_placement_chance"] ?? 0.5, 0.5) : 0.5;
		$dirOffset = $r->nextBoundedInt(4);

		for($i = 0; $i < 4; ++$i){
			$dir = self::HORIZONTAL[($dirOffset + $i) & 3];
			[$dx, $dz] = self::horizontalOffset($dir);
			$reach = 2 + $r->nextBoundedInt(2);
			$rx = $ox;
			$rz = $oz;
			$ry = $baseY;
			for($step = 0; $step < $reach; ++$step){
				$rx += $dx;
				$rz += $dz;
				$this->setRoot($c, $cx, $cz, $rx, $ry, $rz, $f->rootState, false, $minY, $maxY);
				if($above !== null && $r->nextFloat() < $aboveChance){
					$this->setDecor($c, $cx, $cz, $rx, $ry + 1, $rz, $above, $minY, $maxY);
				}
				if($step + 1 < $reach && $r->nextBoundedInt(2) === 0){
					--$ry;
				}
			}
			while($ry >= $groundY - 1 && $ry > $minY){
				$this->setRoot($c, $cx, $cz, $rx, $ry, $rz, $ry <= $groundY ? $muddy : $f->rootState, $ry <= $groundY, $minY, $maxY);
				--$ry;
			}
		}

		for($ry = $baseY - 1; $ry >= $groundY && $ry > $minY; --$ry){
			$this->setRoot($c, $cx, $cz, $ox, $ry, $oz, $ry === $groundY ? $muddy : $f->rootState, $ry <= $groundY, $minY, $maxY);
		}
	}

	private function placeFoliage(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ax, int $ay, int $az, int $radOff, bool $doubleTrunk, int $treeHeight, int $minY, int $maxY) : void{
		$cfg = $f->foliageConfig;
		$baseRadius = $this->evalIntProvider($cfg["radius"] ?? 2, $r);
		$offset = $this->evalIntProvider($cfg["offset"] ?? 0, $r);
		$doubleOff = $doubleTrunk ? 1 : 0;

		switch($f->foliageType){
			case "blob_foliage_placer":
				$folH = max(1, $this->evalIntProvider($cfg["height"] ?? 3, $r));
				for($dy = $offset; $dy >= $offset - $folH; --$dy){
					$layerR = max($baseRadius + $radOff - 1 - (int) floor($dy / 2), 0);
					$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $dy, $az, $layerR, $doubleOff, $minY, $maxY,
						static fn(int $dx, int $dz) : bool => $dx === $layerR && $dz === $layerR && ($r->nextBoundedInt(2) === 0 || $dy === 0));
				}
				break;

			case "bush_foliage_placer":
				$folH = max(1, $this->evalIntProvider($cfg["height"] ?? 2, $r));
				for($dy = $offset; $dy >= $offset - $folH; --$dy){
					$layerR = max(0, $baseRadius + $radOff - 1 - $dy);
					$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $dy, $az, $layerR, $doubleOff, $minY, $maxY,
						static fn(int $dx, int $dz) : bool => $dx === $layerR && $dz === $layerR && $r->nextBoundedInt(2) === 0);
				}
				break;

			case "fancy_foliage_placer":
				$folH = max(2, $this->evalIntProvider($cfg["height"] ?? 4, $r));
				$topOff = intdiv($folH, 2);
				$botOff = $topOff - $folH;
				for($dy = $topOff; $dy >= $botOff; --$dy){
					$layerR = $baseRadius + (($dy !== $topOff && $dy !== $botOff) ? 1 : 0);
					for($dx = -$layerR; $dx <= $layerR; ++$dx){
						for($dz = -$layerR; $dz <= $layerR; ++$dz){
							if($dx * $dx + $dz * $dz <= ($layerR + 0.35) * ($layerR + 0.35)){
								$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $dy, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
							}
						}
					}
				}
				break;

			case "spruce_foliage_placer":
				$trunkH = $this->evalIntProvider($cfg["trunk_height"] ?? 1, $r);
				$folH = max(2, $treeHeight - $trunkH);
				$rad = $r->nextBoundedInt(2);
				$stepMax = 1;
				$minRad = 0;
				for($dy = $offset; $dy >= -$folH; --$dy){
					$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $dy, $az, $rad, $doubleOff, $minY, $maxY,
						static fn(int $dx, int $dz) : bool => $rad > 0 && $dx === $rad && $dz === $rad);
					if($rad >= $stepMax){
						$rad = $minRad;
						$minRad = 1;
						$stepMax = min($baseRadius + $radOff, $stepMax + 1);
					}else{
						++$rad;
					}
				}
				break;

			case "pine_foliage_placer":
				$folH = max(2, $this->evalIntProvider($cfg["height"] ?? 3, $r));
				$rad = 0;
				for($dy = $offset; $dy >= $offset - $folH; --$dy){
					$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $dy, $az, $rad, $doubleOff, $minY, $maxY,
						static fn(int $dx, int $dz) : bool => $rad > 0 && $dx === $rad && $dz === $rad);
					if($rad >= 1 && $dy === $offset - $folH + 1){
						--$rad;
					}elseif($rad < $baseRadius + $radOff){
						++$rad;
					}
				}
				break;

			case "mega_pine_foliage_placer":
				$crownH = max(3, $this->evalIntProvider($cfg["crown_height"] ?? 7, $r));
				$prevRad = 0;
				for($ly = $ay - $crownH + $offset; $ly <= $ay + $offset; ++$ly){
					$dist = $ay - $ly;
					$rad = $baseRadius + $radOff + (int) floor(($dist / max(1, $crownH)) * 3.5);
					if($dist > 0 && $rad === $prevRad && ($ly & 1) === 0){
						++$rad;
					}
					$rad = max(0, min(4, $rad));
					$prevRad = $rad;
					for($dx = -$rad; $dx <= $rad + $doubleOff; ++$dx){
						for($dz = -$rad; $dz <= $rad + $doubleOff; ++$dz){
							$ox = $dx < 0 ? -$dx : ($dx > $doubleOff ? $dx - $doubleOff : 0);
							$oz = $dz < 0 ? -$dz : ($dz > $doubleOff ? $dz - $doubleOff : 0);
							if($ox * $ox + $oz * $oz <= $rad * $rad + 1){
								$this->setLeaf($c, $cx, $cz, $ax + $dx, $ly, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
							}
						}
					}
				}
				break;

			case "jungle_foliage_placer":
				$folH = max(1, $this->evalIntProvider($cfg["height"] ?? 2, $r));
				$layers = $folH + ($doubleTrunk ? 1 : 2);
				for($dy = $offset; $dy >= $offset - $layers; --$dy){
					$layerR = max(1, $baseRadius + $radOff + 1 - $dy);
					for($dx = -$layerR; $dx <= $layerR + $doubleOff; ++$dx){
						for($dz = -$layerR; $dz <= $layerR + $doubleOff; ++$dz){
							$adx = $dx < 0 ? -$dx : ($dx > $doubleOff ? $dx - $doubleOff : 0);
							$adz = $dz < 0 ? -$dz : ($dz > $doubleOff ? $dz - $doubleOff : 0);
							if($adx + $adz <= $layerR * 2 - 1 && $adx * $adx + $adz * $adz <= ($layerR + 0.5) * ($layerR + 0.5)){
								$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $dy, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
							}
						}
					}
				}
				break;

			case "acacia_foliage_placer":
				$rad = max(1, $baseRadius + $radOff);
				$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset, $az, $rad, $doubleOff, $minY, $maxY,
					static fn(int $dx, int $dz) : bool => $dx === $rad && $dz === $rad);
				$this->placeLeafRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset + 1, $az, max(1, $rad - 1), $doubleOff, $minY, $maxY,
					static fn(int $dx, int $dz) : bool => $dx === max(1, $rad - 1) && $dz === max(1, $rad - 1));
				break;

			case "dark_oak_foliage_placer":
				if($doubleTrunk){
					$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset - 1, $az, 2, $minY, $maxY);
					$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset, $az, 3, $minY, $maxY);
					$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset + 1, $az, 2, $minY, $maxY);
					if($r->nextBoundedInt(2) === 0){
						$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset + 2, $az, 1, $minY, $maxY);
					}
				}else{
					$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset, $az, 2, $minY, $maxY);
					$this->placeDarkOakRow($f, $r, $c, $cx, $cz, $ax, $ay + $offset + 1, $az, 1, $minY, $maxY);
				}
				break;

			case "cherry_foliage_placer":
				$folH = max(3, $this->evalIntProvider($cfg["height"] ?? 5, $r));
				$rad = max(2, $baseRadius + $radOff);
				$wideHole = $this->toFloat($cfg["wide_bottom_layer_hole_chance"] ?? 0.25, 0.25);
				$cornerHole = $this->toFloat($cfg["corner_hole_chance"] ?? 0.25, 0.25);
				$hangChance = $this->toFloat($cfg["hanging_leaves_chance"] ?? 0.1667, 0.1667);
				$extChance = $this->toFloat($cfg["hanging_leaves_extension_chance"] ?? 0.3333, 0.3333);

				for($dy = 0; $dy < $folH; ++$dy){
					$layerR = match(true){
						$dy === $folH - 1 => 1,
						$dy === $folH - 2 => $rad - 1,
						default => $rad,
					};
					for($dx = -$layerR; $dx <= $layerR; ++$dx){
						for($dz = -$layerR; $dz <= $layerR; ++$dz){
							$adx = abs($dx);
							$adz = abs($dz);
							$corner = $adx === $layerR && $adz === $layerR;
							$edge = $adx === $layerR || $adz === $layerR;
							if($dy === 0 && $corner){
								continue;
							}
							if(($corner && $r->nextFloat() < $cornerHole) || ($dy === 0 && $edge && $r->nextFloat() < $wideHole)){
								continue;
							}
							$state = $this->pickLeaf($f->foliageStates, $r);
							$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $offset + $dy, $az + $dz, $state, $minY, $maxY);
							if($dy === 0 && $r->nextFloat() < $hangChance){
								$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $offset - 1, $az + $dz, $state, $minY, $maxY);
								if($r->nextFloat() < $extChance){
									$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $offset - 2, $az + $dz, $state, $minY, $maxY);
								}
							}
						}
					}
				}
				break;

			case "random_spread_foliage_placer":
				$folH = max(1, $this->evalIntProvider($cfg["foliage_height"] ?? 2, $r));
				$attempts = max(10, (int) ($cfg["leaf_placement_attempts"] ?? 50));
				/** @var list<array{int, int, int}> $placed */
				$placed = [];
				/** @var array<string, true> $seen */
				$seen = [];
				for($dy = 0; $dy <= 1; ++$dy){
					for($dx = -1; $dx <= 1; ++$dx){
						for($dz = -1; $dz <= 1; ++$dz){
							if(abs($dx) === 1 && abs($dz) === 1 && $r->nextBoundedInt(2) === 0){
								continue;
							}
							$this->setLeaf($c, $cx, $cz, $ax + $dx, $ay + $offset + $dy, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
							$placed[] = [$dx, $dy, $dz];
							$seen["$dx:$dy:$dz"] = true;
						}
					}
				}
				$dirs = [[1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, 1], [0, 0, -1]];
				for($i = 0; $i < $attempts; ++$i){
					[$bx, $by, $bz] = $placed[$r->nextBoundedInt(count($placed))];
					[$sdx, $sdy, $sdz] = $dirs[$r->nextBoundedInt(6)];
					$nx = $bx + $sdx;
					$ny = $by + $sdy;
					$nz = $bz + $sdz;
					if(abs($nx) > $baseRadius || abs($nz) > $baseRadius || $ny < 0 || $ny > $folH){
						continue;
					}
					$this->setLeaf($c, $cx, $cz, $ax + $nx, $ay + $offset + $ny, $az + $nz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
					$key = "$nx:$ny:$nz";
					if(!isset($seen[$key])){
						$seen[$key] = true;
						$placed[] = [$nx, $ny, $nz];
					}
				}
				break;
		}
	}

	/** @param \Closure(int, int) : bool $skip */
	private function placeLeafRow(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ax, int $ly, int $az, int $rad, int $doubleOff, int $minY, int $maxY, \Closure $skip) : void{
		for($dx = -$rad; $dx <= $rad + $doubleOff; ++$dx){
			for($dz = -$rad; $dz <= $rad + $doubleOff; ++$dz){
				$adx = $dx < 0 ? -$dx : ($dx > $doubleOff ? $dx - $doubleOff : 0);
				$adz = $dz < 0 ? -$dz : ($dz > $doubleOff ? $dz - $doubleOff : 0);
				if($skip($adx, $adz)){
					continue;
				}
				$this->setLeaf($c, $cx, $cz, $ax + $dx, $ly, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
			}
		}
	}

	private function placeDarkOakRow(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ax, int $ly, int $az, int $rad, int $minY, int $maxY) : void{
		for($dx = -$rad; $dx <= $rad + 1; ++$dx){
			for($dz = -$rad; $dz <= $rad + 1; ++$dz){
				$adx = $dx < 0 ? -$dx : ($dx > 1 ? $dx - 1 : 0);
				$adz = $dz < 0 ? -$dz : ($dz > 1 ? $dz - 1 : 0);
				if($rad >= 3 && $adx === $rad && $adz === $rad){
					continue;
				}
				$this->setLeaf($c, $cx, $cz, $ax + $dx, $ly, $az + $dz, $this->pickLeaf($f->foliageStates, $r), $minY, $maxY);
			}
		}
	}

	private function applyDecorators(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $baseY, int $oz, int $minY, int $maxY) : void{
		$vines = null;
		foreach($f->decorators as $dec){
			$type = $dec["type"] ?? null;
			if(!is_string($type)){
				continue;
			}
			switch($type){
				case "alter_ground":
					$stateId = $dec["stateId"] ?? null;
					if(is_int($stateId)){
						$centers = [[-2, -2], [2, -2], [-2, 2], [2, 2]];
						foreach($centers as [$cdx, $cdz]){
							$this->placeGroundCircle($c, $cx, $cz, $ox + $cdx, $groundY, $oz + $cdz, $stateId, $r, $minY, $maxY);
						}
						for($i = 0; $i < 5; ++$i){
							$n = $r->nextBoundedInt(64);
							$px = $n % 8;
							$pz = intdiv($n, 8);
							if($px === 0 || $px === 7 || $pz === 0 || $pz === 7){
								$this->placeGroundCircle($c, $cx, $cz, $ox - 3 + $px, $groundY, $oz - 3 + $pz, $stateId, $r, $minY, $maxY);
							}
						}
					}
					break;

				case "trunk_vine":
					$vines ??= JavaTreeLoader::vineStates();
					foreach($this->logPositions as [$lx, $ly, $lz]){
						foreach(self::HORIZONTAL as $outward){
							if($r->nextBoundedInt(3) === 0){
								[$dx, $dz] = self::horizontalOffset($outward);
								$face = self::oppositeHorizontal($outward);
								$this->setDecor($c, $cx, $cz, $lx + $dx, $ly, $lz + $dz, $vines[$face], $minY, $maxY);
							}
						}
					}
					break;

				case "leave_vine":
					$vines ??= JavaTreeLoader::vineStates();
					$prob = $this->toFloat($dec["probability"] ?? 0.25, 0.25);
					foreach($this->leafPositions as [$lx, $ly, $lz]){
						foreach(self::HORIZONTAL as $outward){
							if($r->nextFloat() < $prob){
								[$dx, $dz] = self::horizontalOffset($outward);
								$face = self::oppositeHorizontal($outward);
								$vineState = $vines[$face];
								for($k = 0; $k < 4; ++$k){
									$this->setDecor($c, $cx, $cz, $lx + $dx, $ly - $k, $lz + $dz, $vineState, $minY, $maxY);
								}
							}
						}
					}
					break;

				case "cocoa":
					$prob = $this->toFloat($dec["probability"] ?? 0.2, 0.2);
					if($r->nextFloat() < $prob){
						foreach($this->logPositions as [$lx, $ly, $lz]){
							if($ly - $baseY <= 2){
								foreach(self::HORIZONTAL as $outward){
									if($r->nextBoundedInt(4) === 0){
										[$dx, $dz] = self::horizontalOffset($outward);
										$age = $r->nextBoundedInt(3);
										$this->setDecor($c, $cx, $cz, $lx + $dx, $ly, $lz + $dz, JavaTreeLoader::cocoaState($outward, $age), $minY, $maxY);
									}
								}
							}
						}
					}
					break;

				case "attached_to_leaves":
					$stateId = $dec["stateId"] ?? null;
					if(is_int($stateId)){
						$prob = $this->toFloat($dec["probability"] ?? 0.14, 0.14);
						foreach($this->leafPositions as [$lx, $ly, $lz]){
							if($r->nextFloat() < $prob){
								$this->setDecor($c, $cx, $cz, $lx, $ly - 1, $lz, $stateId, $minY, $maxY);
							}
						}
					}
					break;
			}
		}
	}

	private function placeGroundCircle(Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $stateId, Random $r, int $minY, int $maxY) : void{
		for($dx = -2; $dx <= 2; ++$dx){
			for($dz = -2; $dz <= 2; ++$dz){
				if(abs($dx) !== 2 || abs($dz) !== 2){
					$this->setSoil($c, $cx, $cz, $ox + $dx, $groundY, $oz + $dz, $stateId, $minY, $maxY);
				}
			}
		}
		if($r->nextBoundedInt(3) === 0){
			$this->setSoil($c, $cx, $cz, $ox, $groundY, $oz, $stateId, $minY, $maxY);
		}
	}

	/** @param array{y: int, x: int, z: int} $states */
	private function placeLine(Chunk $c, int $cx, int $cz, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, array $states, int $minY, int $maxY) : void{
		$dx = $x1 - $x0;
		$dy = $y1 - $y0;
		$dz = $z1 - $z0;
		$steps = max(abs($dx), abs($dy), abs($dz));
		if($steps === 0){
			$this->setLog($c, $cx, $cz, $x0, $y0, $z0, $states["y"], $minY, $maxY);
			return;
		}
		$axisState = abs($dx) > abs($dy) && abs($dx) >= abs($dz)
			? $states["x"]
			: (abs($dz) > abs($dy) ? $states["z"] : $states["y"]);
		for($i = 0; $i <= $steps; ++$i){
			$t = $i / $steps;
			$this->setLog(
				$c,
				$cx,
				$cz,
				$x0 + (int) round($dx * $t),
				$y0 + (int) round($dy * $t),
				$z0 + (int) round($dz * $t),
				$axisState,
				$minY,
				$maxY
			);
		}
	}

	/** @param list<array{stateId: int, weight: int}> $leaves */
	private function pickLeaf(array $leaves, Random $r) : int{
		if(count($leaves) === 1){
			return $leaves[0]["stateId"];
		}
		$total = 0;
		foreach($leaves as $entry){
			$total += $entry["weight"];
		}
		$pick = $r->nextBoundedInt(max(1, $total));
		foreach($leaves as $entry){
			$pick -= $entry["weight"];
			if($pick < 0){
				return $entry["stateId"];
			}
		}
		return $leaves[0]["stateId"];
	}

	private function evalIntProvider(mixed $spec, Random $r) : int{
		if(is_int($spec)){
			return $spec;
		}
		if(!is_array($spec)){
			return 0;
		}
		$type = isset($spec["type"]) && is_string($spec["type"]) ? $spec["type"] : "";
		if(($type === "minecraft:weighted_list" || $type === "weighted_list") && isset($spec["distribution"]) && is_array($spec["distribution"])){
			$total = 0;
			foreach($spec["distribution"] as $entry){
				if(is_array($entry)){
					$total += max(1, (int) ($entry["weight"] ?? 1));
				}
			}
			$pick = $r->nextBoundedInt(max(1, $total));
			foreach($spec["distribution"] as $entry){
				if(is_array($entry)){
					$pick -= max(1, (int) ($entry["weight"] ?? 1));
					if($pick < 0){
						return $this->evalIntProvider($entry["data"] ?? 0, $r);
					}
				}
			}
			return 0;
		}
		if(isset($spec["min_inclusive"], $spec["max_inclusive"])){
			$min = (int) $spec["min_inclusive"];
			$max = (int) $spec["max_inclusive"];
			return $max <= $min ? $min : $min + $r->nextBoundedInt($max - $min + 1);
		}
		if(isset($spec["value"]) && is_int($spec["value"])){
			return $spec["value"];
		}
		return 0;
	}

	private function toFloat(mixed $value, float $default) : float{
		if(is_float($value) || is_int($value)){
			return (float) $value;
		}
		return $default;
	}

	private function setLog(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, int $minY, int $maxY, bool $track = true) : void{
		if($track && $this->trackLogs){
			$this->logPositions[] = [$wx, $wy, $wz];
		}
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceLog($c->getBlockStateId($lx, $wy, $lz))){
			$c->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function setLeaf(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, int $minY, int $maxY) : void{
		if($this->trackLeaves){
			$this->leafPositions[] = [$wx, $wy, $wz];
		}
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceLeaf($c->getBlockStateId($lx, $wy, $lz))){
			$c->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function setRoot(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, bool $intoSoil, int $minY, int $maxY) : void{
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		$existing = $c->getBlockStateId($lx, $wy, $lz);
		if($this->canReplaceLog($existing) || ($intoSoil && $this->canReplaceSoil($existing))){
			$c->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function setDecor(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, int $minY, int $maxY) : void{
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceLeaf($c->getBlockStateId($lx, $wy, $lz))){
			$c->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function setSoil(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, int $minY, int $maxY) : void{
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceSoil($c->getBlockStateId($lx, $wy, $lz))){
			$c->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function canReplaceLeaf(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return true;
		}
		if(!isset($this->leafReplaceable[$stateId])){
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->leafReplaceable[$stateId] = $block->canBeReplaced()
				|| $block instanceof TallGrass
				|| $block instanceof Flower
				|| $block->getTypeId() === BlockTypeIds::SNOW_LAYER
				|| $block->getTypeId() === BlockTypeIds::DEAD_BUSH;
		}
		return $this->leafReplaceable[$stateId];
	}

	private function canReplaceLog(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return true;
		}
		if(!isset($this->logReplaceable[$stateId])){
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->logReplaceable[$stateId] = $this->canReplaceLeaf($stateId)
				|| $block instanceof Leaves
				|| $block instanceof Liquid;
		}
		return $this->logReplaceable[$stateId];
	}

	private function canReplaceSoil(int $stateId) : bool{
		if(!isset($this->soilReplaceable[$stateId])){
			$id = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->getTypeId();
			$this->soilReplaceable[$stateId] = $id === BlockTypeIds::GRASS
				|| $id === BlockTypeIds::DIRT
				|| $id === BlockTypeIds::PODZOL
				|| $id === BlockTypeIds::MYCELIUM
				|| $id === BlockTypeIds::MUD;
		}
		return $this->soilReplaceable[$stateId];
	}

	/**
	 * @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST $face
	 * @return array{int, int}
	 */
	private static function horizontalOffset(int $face) : array{
		return match($face){
			Facing::NORTH => [0, -1],
			Facing::EAST => [1, 0],
			Facing::SOUTH => [0, 1],
			Facing::WEST => [-1, 0],
		};
	}

	/**
	 * @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST $face
	 * @return Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST
	 */
	private static function oppositeHorizontal(int $face) : int{
		return match($face){
			Facing::NORTH => Facing::SOUTH,
			Facing::SOUTH => Facing::NORTH,
			Facing::EAST => Facing::WEST,
			Facing::WEST => Facing::EAST,
		};
	}
}
