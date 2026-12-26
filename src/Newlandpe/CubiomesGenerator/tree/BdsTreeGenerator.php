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
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function count;
use function floor;
use function is_array;
use function is_float;
use function is_int;
use function max;
use function min;
use function round;
use function sqrt;

/**
 * Deterministic, chunk-clipped generator for Bedrock Dedicated Server
 * minecraft:tree_feature definitions.
 *
 * Every random draw runs unconditionally even when a block falls outside the
 * target chunk so neighbouring chunks always agree on every crossing canopy,
 * branch and root.
 */
final class BdsTreeGenerator{

	private const DIRS = [[1, 0], [-1, 0], [0, 1], [0, -1]];
	private const DIR_FACES = [Facing::WEST, Facing::EAST, Facing::NORTH, Facing::SOUTH];

	/** @var array<int, bool> */
	private array $leafReplaceable = [];
	/** @var array<int, bool> */
	private array $logReplaceable = [];
	/** @var array<int, bool> */
	private array $soilReplaceable = [];

	private readonly int $podzolState;
	private readonly int $brownMushroomState;
	private readonly int $redMushroomState;

	public function __construct(){
		$this->podzolState = VanillaBlocks::PODZOL()->getStateId();
		$this->brownMushroomState = VanillaBlocks::BROWN_MUSHROOM()->getStateId();
		$this->redMushroomState = VanillaBlocks::RED_MUSHROOM()->getStateId();
	}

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
		$y = $groundY + 1;
		if($y <= $minY || $y >= $maxY - 4){
			return;
		}
		match($feature->trunkType){
			"fallen_trunk" => $this->placeFallenTrunk($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"fancy_trunk" => $this->placeFancyTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"acacia_trunk" => $this->placeAcaciaOrRoofedTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"mega_trunk" => $this->placeMegaTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"cherry_trunk" => $this->placeCherryTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"mangrove_trunk" => $this->placeMangroveTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			"poplar_trunk" => $this->placePoplarTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
			default => $this->placeStandardTree($feature, $random, $chunk, $chunkX, $chunkZ, $ox, $groundY, $oz, $minY, $maxY),
		};
	}

	private function placeStandardTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$height = $this->evalInt($f->trunkConfig["trunk_height"] ?? 5, $r);
		if(isset($f->trunkConfig["height_modifier"])){
			$height = max(2, $height + $this->evalInt($f->trunkConfig["height_modifier"], $r));
		}
		if($y + $height + 2 > $maxY){
			return;
		}
		if($f->baseState !== null){
			$this->setSoil($c, $cx, $cz, $ox, $groundY, $oz, $f->baseState, $minY, $maxY);
		}
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $y + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}
		if($f->trunkDecorationState !== null && $this->isVine($f->trunkDecorationState)){
			$this->decorateTrunkVines($r, $c, $cx, $cz, $ox, $y, $oz, $height, $f->trunkConfig["trunk_decoration"] ?? [], $minY, $maxY);
		}
		if($f->canopyType !== null){
			$this->placeCanopy($f, $f->canopyType, $f->canopyConfig, $f->leafStates, $r, $c, $cx, $cz, $ox, $y + $height, $oz, $height, 1, $minY, $maxY);
		}
	}

	private function placeFancyTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$thCfg = $f->trunkConfig["trunk_height"] ?? [];
		$base = is_array($thCfg) ? (int) ($thCfg["base"] ?? 5) : 5;
		$variance = is_array($thCfg) ? (int) ($thCfg["variance"] ?? 12) : 12;
		$scale = is_array($thCfg) ? (float) ($thCfg["scale"] ?? 0.618) : 0.618;
		$totalHeight = $base + $r->nextBoundedInt(max(1, $variance));
		$trunkHeight = max(2, (int) floor($totalHeight * $scale));
		if($y + $totalHeight + 2 > $maxY){
			return;
		}
		if($f->baseState !== null){
			$this->setSoil($c, $cx, $cz, $ox, $groundY, $oz, $f->baseState, $minY, $maxY);
		}
		for($i = 0; $i < $trunkHeight; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $y + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}

		$radius = (int) ($f->canopyConfig["radius"] ?? 3);
		$blobHeight = (int) ($f->canopyConfig["height"] ?? 4);
		$branchCfg = $f->trunkConfig["branches"] ?? [];
		$slope = (float) ($branchCfg["slope"] ?? 0.381);
		$minAlt = (float) ($branchCfg["min_altitude_factor"] ?? 0.2);

		// Main crown cluster
		$clusters = [[$ox, $y + $totalHeight, $oz]];
		$clusterCount = 2 + $r->nextBoundedInt(4);
		$minBranchY = (int) floor($totalHeight * $minAlt);
		for($i = 0; $i < $clusterCount; ++$i){
			$relY = $minBranchY + $r->nextBoundedInt(max(1, $totalHeight - $minBranchY - 1));
			$angle = ($r->nextFloat() * 6.2831853);
			$dist = 1.5 + $r->nextFloat() * ($radius + 0.5);
			$bx = $ox + (int) round(cos($angle) * $dist);
			$bz = $oz + (int) round(sin($angle) * $dist);
			$by = $y + $relY;
			$startY = max($y + 1, $by - (int) round($dist * $slope));
			$this->placeLine($c, $cx, $cz, $ox, $startY, $oz, $bx, $by, $bz, $f->trunkStates, $minY, $maxY);
			$clusters[] = [$bx, $by, $bz];
		}

		foreach($clusters as [$lx, $ly, $lz]){
			$this->placeFancyBlob($f->leafStates, $r, $c, $cx, $cz, $lx, $ly, $lz, $radius, $blobHeight, $minY, $maxY);
		}
	}

	private function placeAcaciaOrRoofedTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$width = max(1, (int) ($f->trunkConfig["trunk_width"] ?? 1));
		$height = $this->evalCompoundHeight($f->trunkConfig["trunk_height"] ?? 5, $r);
		if($y + $height + 6 > $maxY){
			return;
		}
		for($dx = 0; $dx < $width; ++$dx){
			for($dz = 0; $dz < $width; ++$dz){
				if($f->baseState !== null){
					$this->setSoil($c, $cx, $cz, $ox + $dx, $groundY, $oz + $dz, $f->baseState, $minY, $maxY);
				}
				if($width >= 2){
					// Anchor corners on downhill slopes
					for($sy = -2; $sy < 0; ++$sy){
						$this->setLog($c, $cx, $cz, $ox + $dx, $y + $sy, $oz + $dz, $f->trunkStates["y"], $minY, $maxY);
					}
				}
			}
		}

		$leanCfg = $f->trunkConfig["trunk_lean"] ?? [];
		$leanDir = $r->nextBoundedInt(4);
		$leanHeight = isset($leanCfg["lean_height"]) ? $this->evalInt($leanCfg["lean_height"], $r) : $height;
		$leanSteps = isset($leanCfg["lean_steps"]) ? $this->evalInt($leanCfg["lean_steps"], $r) : 0;
		$leanX = 0;
		$leanZ = 0;
		$stepsDone = 0;
		for($i = 0; $i < $height; ++$i){
			if($i >= $leanHeight && $stepsDone < $leanSteps){
				$leanX += self::DIRS[$leanDir][0];
				$leanZ += self::DIRS[$leanDir][1];
				++$stepsDone;
			}
			for($dx = 0; $dx < $width; ++$dx){
				for($dz = 0; $dz < $width; ++$dz){
					$this->setLog($c, $cx, $cz, $ox + $leanX + $dx, $y + $i, $oz + $leanZ + $dz, $f->trunkStates["y"], $minY, $maxY);
				}
			}
		}
		$topX = $ox + $leanX;
		$topY = $y + $height;
		$topZ = $oz + $leanZ;

		// Optional branches with mini-canopies (acacia / dark oak / pale oak)
		$branchCfg = $f->trunkConfig["branches"] ?? null;
		if(is_array($branchCfg) && $this->rollChance($branchCfg["branch_chance"] ?? 100.0, $r)){
			$bDir = ($leanDir + 1 + $r->nextBoundedInt(3)) & 3;
			$bLen = $this->evalInt($branchCfg["branch_length"] ?? 2, $r);
			$bPos = $this->evalInt($branchCfg["branch_position"] ?? 1, $r);
			$bx = $ox;
			$bz = $oz;
			$by = $y + max(1, $height - $bPos);
			for($s = 1; $s <= $bLen; ++$s){
				$bx += self::DIRS[$bDir][0];
				$bz += self::DIRS[$bDir][1];
				if($s > 1 && $r->nextBoundedInt(2) === 0){
					++$by;
				}
				$this->setLog($c, $cx, $cz, $bx, $by, $bz, $f->trunkStates["y"], $minY, $maxY);
			}
			if($f->branchCanopyType !== null && $f->branchCanopyConfig !== null && $f->branchLeafStates !== []){
				$this->placeCanopy($f, $f->branchCanopyType, $f->branchCanopyConfig, $f->branchLeafStates, $r, $c, $cx, $cz, $bx, $by + 1, $bz, $height, 1, $minY, $maxY);
			}
		}

		if($f->canopyType !== null){
			$this->placeCanopy($f, $f->canopyType, $f->canopyConfig, $f->leafStates, $r, $c, $cx, $cz, $topX, $topY, $topZ, $height, $width, $minY, $maxY);
		}
	}

	private function placeMegaTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$width = max(2, (int) ($f->trunkConfig["trunk_width"] ?? 2));
		$height = $this->evalCompoundHeight($f->trunkConfig["trunk_height"] ?? 14, $r);
		if($y + $height + 4 > $maxY){
			return;
		}
		for($dx = 0; $dx < $width; ++$dx){
			for($dz = 0; $dz < $width; ++$dz){
				if($f->baseState !== null){
					$this->setSoil($c, $cx, $cz, $ox + $dx, $groundY, $oz + $dz, $f->baseState, $minY, $maxY);
				}
				for($sy = -2; $sy < $height; ++$sy){
					$this->setLog($c, $cx, $cz, $ox + $dx, $y + $sy, $oz + $dz, $f->trunkStates["y"], $minY, $maxY);
				}
			}
		}
		// Podzol cluster around mega spruce / mega pine
		if($f->baseClusterConfig !== null){
			$clusters = (int) ($f->baseClusterConfig["num_clusters"] ?? 5);
			$radius = (int) ($f->baseClusterConfig["cluster_radius"] ?? 2);
			$soil = $f->baseState ?? $this->podzolState;
			for($i = 0; $i < $clusters; ++$i){
				$px = $ox + $r->nextBoundedInt(7) - 3;
				$pz = $oz + $r->nextBoundedInt(7) - 3;
				for($dx = -$radius; $dx <= $radius; ++$dx){
					for($dz = -$radius; $dz <= $radius; ++$dz){
						if($dx * $dx + $dz * $dz <= $radius * $radius + 1){
							$this->setSoil($c, $cx, $cz, $px + $dx, $groundY, $pz + $dz, $soil, $minY, $maxY);
						}
					}
				}
			}
		}
		// Side branches for mega jungle
		$branchCfg = $f->trunkConfig["branches"] ?? null;
		if(is_array($branchCfg)){
			$altMin = (float) ($branchCfg["branch_altitude_factor"]["min"] ?? 0.5);
			$altMax = (float) ($branchCfg["branch_altitude_factor"]["max"] ?? 1.0);
			$len = (int) ($branchCfg["branch_length"] ?? 5);
			$slope = (float) ($branchCfg["branch_slope"] ?? 0.5);
			$by = (int) floor($height * $altMin);
			$endY = (int) floor($height * $altMax);
			while($by < $endY){
				$angle = $r->nextFloat() * 6.2831853;
				$bx = $ox + (int) round(cos($angle) * $len);
				$bz = $oz + (int) round(sin($angle) * $len);
				$tipY = $y + $by + (int) round($len * $slope);
				$this->placeLine($c, $cx, $cz, $ox, $y + $by, $oz, $bx, $tipY, $bz, $f->trunkStates, $minY, $maxY);
				if($f->branchCanopyType !== null && $f->branchCanopyConfig !== null && $f->branchLeafStates !== []){
					$this->placeCanopy($f, $f->branchCanopyType, $f->branchCanopyConfig, $f->branchLeafStates, $r, $c, $cx, $cz, $bx, $tipY + 1, $bz, $height, 1, $minY, $maxY);
				}
				$by += max(2, $this->evalInt($branchCfg["branch_interval"] ?? 3, $r));
			}
		}
		if($f->trunkDecorationState !== null && $this->isVine($f->trunkDecorationState)){
			$this->decorateTrunkVines($r, $c, $cx, $cz, $ox, $y, $oz, $height, $f->trunkConfig["trunk_decoration"] ?? [], $minY, $maxY, $width);
		}
		if($f->canopyType !== null){
			$this->placeCanopy($f, $f->canopyType, $f->canopyConfig, $f->leafStates, $r, $c, $cx, $cz, $ox, $y + $height, $oz, $height, $width, $minY, $maxY);
		}
	}

	private function placeCherryTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$height = $this->evalCompoundHeight($f->trunkConfig["trunk_height"] ?? 7, $r);
		if($y + $height + 5 > $maxY){
			return;
		}
		if($f->baseState !== null){
			$this->setSoil($c, $cx, $cz, $ox, $groundY, $oz, $f->baseState, $minY, $maxY);
		}
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $y + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}

		$branchCfg = $f->trunkConfig["branches"] ?? [];
		$weights = $branchCfg["tree_type_weights"] ?? [];
		$wOne = (int) ($weights["one_branch"] ?? 10);
		$wTwo = (int) ($weights["two_branches"] ?? 10);
		$wTwoTrunk = (int) ($weights["two_branches_and_trunk"] ?? 10);
		$pick = $r->nextBoundedInt(max(1, $wOne + $wTwo + $wTwoTrunk));
		$branchCount = $pick < $wOne ? 1 : 2;
		$mainCanopy = $pick >= $wOne + $wTwo;
		$dir = $r->nextBoundedInt(4);
		$canopyType = $f->branchCanopyType ?? $f->canopyType;
		$canopyCfg = $f->branchCanopyConfig ?? $f->canopyConfig;
		$leaves = $f->branchLeafStates !== [] ? $f->branchLeafStates : $f->leafStates;

		for($b = 0; $b < $branchCount; ++$b){
			$d = ($dir + $b * 2) & 3;
			$dx = self::DIRS[$d][0];
			$dz = self::DIRS[$d][1];
			$hLen = $this->evalInt($branchCfg["branch_horizontal_length"] ?? 3, $r);
			$startOff = $this->evalInt($branchCfg["branch_start_offset_from_top"] ?? -3, $r);
			$endOff = $this->evalInt($branchCfg["branch_end_offset_from_top"] ?? 0, $r);
			$by = $y + max(2, $height + $startOff);
			$targetY = $y + max(3, $height + $endOff);
			$axisState = $dx !== 0 ? $f->trunkStates["x"] : $f->trunkStates["z"];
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
			if($canopyType !== null && $leaves !== []){
				$this->placeCherryCanopy($leaves, $canopyCfg, $r, $c, $cx, $cz, $bx, $by, $bz, $minY, $maxY);
			}
		}
		if($mainCanopy && $f->canopyType !== null && $f->leafStates !== []){
			$this->placeCherryCanopy($f->leafStates, $f->canopyConfig, $r, $c, $cx, $cz, $ox, $y + $height - 1, $oz, $minY, $maxY);
		}
	}

	private function placeMangroveTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$rootsCfg = $f->rootsConfig ?? [];
		$rootOffset = $this->evalInt($rootsCfg["y_offset"] ?? 2, $r);
		$baseY = $groundY + 1 + $rootOffset;
		$thCfg = $f->trunkConfig["trunk_height"] ?? [];
		$height = is_array($thCfg)
			? (int) ($thCfg["base"] ?? 2) + $r->nextBoundedInt(max(1, ((int) ($thCfg["height_rand_a"] ?? 1)) + 1)) + $r->nextBoundedInt(max(1, ((int) ($thCfg["height_rand_b"] ?? 4)) + 1))
			: $this->evalInt($thCfg, $r);
		if($baseY + $height + 4 > $maxY){
			return;
		}
		// Prop roots curving outward and straight down to the soil/mud
		if($f->rootState !== null){
			$muddy = $f->muddyRootState ?? $f->rootState;
			$mud = $f->mudState;
			$above = $f->aboveRootState;
			$rootCount = 4;
			$dirOffset = $r->nextBoundedInt(4);
			for($i = 0; $i < $rootCount; ++$i){
				$d = ($dirOffset + $i) & 3;
				$dx = self::DIRS[$d][0];
				$dz = self::DIRS[$d][1];
				$reach = 2 + $r->nextBoundedInt(2);
				$rx = $ox;
				$rz = $oz;
				$ry = $baseY;
				for($step = 0; $step < $reach; ++$step){
					$rx += $dx;
					$rz += $dz;
					$this->setDecor($c, $cx, $cz, $rx, $ry, $rz, $f->rootState, $minY, $maxY);
					if($above !== null && $r->nextBoundedInt(2) === 0){
						$this->setDecor($c, $cx, $cz, $rx, $ry + 1, $rz, $above, $minY, $maxY);
					}
					if($step + 1 < $reach && $r->nextBoundedInt(2) === 0){
						--$ry;
					}
				}
				while($ry >= $groundY - 1 && $ry > $minY){
					$state = ($mud !== null && $ry <= $groundY) ? $muddy : $f->rootState;
					$this->setDecor($c, $cx, $cz, $rx, $ry, $rz, $state, $minY, $maxY);
					--$ry;
				}
			}
			// Central root pillar directly beneath trunk
			for($ry = $baseY - 1; $ry >= $groundY; --$ry){
				$this->setDecor($c, $cx, $cz, $ox, $ry, $oz, $ry === $groundY ? $muddy : $f->rootState, $minY, $maxY);
			}
		}
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $baseY + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}
		if($f->canopyType !== null){
			$this->placeRandomSpreadCanopy($f->leafStates, $f->canopyConfig, $r, $c, $cx, $cz, $ox, $baseY + $height, $oz, $f->canopyDecorationState, $f->hangingBlockState, $minY, $maxY);
		}
	}

	private function placePoplarTree(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$y = $groundY + 1;
		$height = $this->evalInt($f->trunkConfig["trunk_height"] ?? 9, $r);
		if($y + $height + 4 > $maxY){
			return;
		}
		if($f->baseState !== null){
			$this->setSoil($c, $cx, $cz, $ox, $groundY, $oz, $f->baseState, $minY, $maxY);
		}
		for($i = 0; $i < $height; ++$i){
			$this->setLog($c, $cx, $cz, $ox, $y + $i, $oz, $f->trunkStates["y"], $minY, $maxY);
		}
		if($f->canopyType !== null){
			$this->placeCanopy($f, $f->canopyType, $f->canopyConfig, $f->leafStates, $r, $c, $cx, $cz, $ox, $y + $height, $oz, $height, 1, $minY, $maxY);
		}
	}

	private function placeFallenTrunk(TreeFeature $f, Random $r, Chunk $c, int $cx, int $cz, int $ox, int $groundY, int $oz, int $minY, int $maxY) : void{
		$len = $this->evalInt($f->trunkConfig["log_length"] ?? 5, $r);
		$dir = $r->nextBoundedInt(4);
		$dx = self::DIRS[$dir][0];
		$dz = self::DIRS[$dir][1];
		$axisState = $dx !== 0 ? $f->trunkStates["x"] : $f->trunkStates["z"];
		$y = $groundY + 1;
		// Stump
		$this->setLog($c, $cx, $cz, $ox, $y, $oz, $f->trunkStates["y"], $minY, $maxY);
		$sx = $ox + $dx * 2;
		$sz = $oz + $dz * 2;
		$hasMushrooms = isset($f->trunkConfig["log_decoration_feature"]);
		$vineStates = $f->trunkDecorationState !== null && $this->isVine($f->trunkDecorationState) ? BdsBlockResolver::vineStates() : null;
		for($i = 0; $i < $len; ++$i){
			$lx = $sx + $dx * $i;
			$lz = $sz + $dz * $i;
			$this->setLog($c, $cx, $cz, $lx, $y, $lz, $axisState, $minY, $maxY);
			if($hasMushrooms && $r->nextBoundedInt(6) === 0){
				$this->setDecor($c, $cx, $cz, $lx, $y + 1, $lz, $r->nextBoundedInt(2) === 0 ? $this->brownMushroomState : $this->redMushroomState, $minY, $maxY);
			}
			if($vineStates !== null && $r->nextBoundedInt(4) < 3){
				$side = $r->nextBoundedInt(4);
				$this->setDecor($c, $cx, $cz, $lx + self::DIRS[$side][0], $y, $lz + self::DIRS[$side][1], $vineStates[self::DIR_FACES[$side]], $minY, $maxY);
			}
		}
	}

	/**
	 * @param array<string, mixed>                  $cfg
	 * @param list<array{stateId: int, weight: int}> $leaves
	 */
	private function placeCanopy(TreeFeature $f, string $type, array $cfg, array $leaves, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $topY, int $tz, int $trunkH, int $width, int $minY, int $maxY) : void{
		if($leaves === []){
			return;
		}
		switch($type){
			case "canopy":
				$offMin = (int) ($cfg["canopy_offset"]["min"] ?? -3);
				$offMax = (int) ($cfg["canopy_offset"]["max"] ?? 0);
				$minWidth = (int) ($cfg["min_width"] ?? 1);
				$rise = (int) ($cfg["canopy_slope"]["rise"] ?? 1);
				$run = max(1, (int) ($cfg["canopy_slope"]["run"] ?? 2));
				$chances = $cfg["variation_chance"] ?? [];
				$layerIdx = 0;
				for($off = $offMin; $off <= $offMax; ++$off, ++$layerIdx){
					$distFromTop = $offMax - $off;
					$rad = max($minWidth, (int) floor(($distFromTop * $rise) / $run) + 1);
					$cornerChance = is_array($chances) && isset($chances[$layerIdx]) ? $chances[$layerIdx] : ($chances ?: 0.5);
					$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $topY + $off, $tz, $rad, $cornerChance, $minY, $maxY);
				}
				if($f->canopyDecorationState !== null && isset($cfg["canopy_decoration"])){
					$this->decorateCanopyVines($r, $c, $cx, $cz, $tx, $topY + $offMin, $tz, $minWidth + 1, $cfg["canopy_decoration"], $minY, $maxY);
				}
				break;

			case "fancy_canopy":
				$this->placeFancyBlob($leaves, $r, $c, $cx, $cz, $tx, $topY, $tz, (int) ($cfg["radius"] ?? 3), (int) ($cfg["height"] ?? 4), $minY, $maxY);
				break;

			case "spruce_canopy":
				$lowerOff = $this->evalInt($cfg["lower_offset"] ?? 1, $r);
				$upperOff = $this->evalInt($cfg["upper_offset"] ?? 1, $r);
				$maxRad = $this->evalInt($cfg["max_radius"] ?? 3, $r);
				$rad = $r->nextBoundedInt(2);
				$stepMax = 1;
				$minRad = 0;
				for($ly = $topY + $upperOff; $ly >= $topY - $trunkH + $lowerOff; --$ly){
					$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $ly, $tz, $rad, 0.0, $minY, $maxY);
					if($rad >= $stepMax){
						$rad = $minRad;
						$minRad = 1;
						$stepMax = min($maxRad, $stepMax + 1);
					}else{
						++$rad;
					}
				}
				break;

			case "pine_canopy":
				$baseRad = (int) ($cfg["base_radius"] ?? 1);
				$canopyH = $this->evalInt($cfg["canopy_height"] ?? 4, $r);
				$this->setLeaf($c, $cx, $cz, $tx, $topY + 1, $tz, $this->pickLeaf($leaves, $r), $minY, $maxY);
				for($i = 0; $i < $canopyH; ++$i){
					$rad = $i === 0 ? $baseRad : (($i & 1) === 1 ? $baseRad + 1 : $baseRad);
					$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - $i, $tz, $rad, 0.0, $minY, $maxY);
				}
				break;

			case "mega_canopy":
				$canopyH = $this->evalInt($cfg["canopy_height"] ?? 3, $r);
				$baseRad = (int) ($cfg["base_radius"] ?? 2);
				$core = (int) ($cfg["core_width"] ?? $width);
				for($i = 0; $i < $canopyH; ++$i){
					$rad = $baseRad + ($canopyH - 1 - $i);
					for($dx = 0; $dx < $core; ++$dx){
						for($dz = 0; $dz < $core; ++$dz){
							$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx + $dx, $topY - $i, $tz + $dz, $rad, 0.0, $minY, $maxY);
						}
					}
				}
				break;

			case "mega_pine_canopy":
				$canopyH = $this->evalInt($cfg["canopy_height"] ?? 12, $r);
				$baseRad = (int) ($cfg["base_radius"] ?? 0);
				$modifier = (float) ($cfg["radius_step_modifier"] ?? 3.5);
				$core = (int) ($cfg["core_width"] ?? $width);
				$prev = 0;
				for($i = 0; $i <= $canopyH; ++$i){
					$rad = $baseRad + (int) floor(($i / max(1, $canopyH)) * $modifier);
					if($i > 0 && $rad === $prev){
						++$rad;
					}
					$rad = min(4, $rad);
					$prev = $rad;
					$this->placeMegaDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - $i, $tz, $core, $rad, $minY, $maxY);
				}
				break;

			case "acacia_canopy":
				$size = max(1, (int) ($cfg["canopy_size"] ?? 3));
				$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - 1, $tz, $size, 0.0, $minY, $maxY);
				$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $topY, $tz, max(1, $size - 2), 0.0, $minY, $maxY);
				break;

			case "roofed_canopy":
				$canopyH = (int) ($cfg["canopy_height"] ?? 4);
				$core = (int) ($cfg["core_width"] ?? $width);
				$outer = (int) ($cfg["outer_radius"] ?? 2);
				$inner = (int) ($cfg["inner_radius"] ?? 3);
				$this->placeMegaDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - 2, $tz, $core, $outer, $minY, $maxY);
				$this->placeMegaDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - 1, $tz, $core, $inner, $minY, $maxY);
				if($canopyH >= 3){
					$this->placeMegaDisc($leaves, $r, $c, $cx, $cz, $tx, $topY, $tz, $core, $outer, $minY, $maxY);
				}
				if($canopyH >= 4){
					$this->placeMegaDisc($leaves, $r, $c, $cx, $cz, $tx, $topY + 1, $tz, $core, max(1, $outer - 1), $minY, $maxY);
				}
				break;

			case "cherry_canopy":
				$this->placeCherryCanopy($leaves, $cfg, $r, $c, $cx, $cz, $tx, $topY, $tz, $minY, $maxY);
				break;

			case "mangrove_canopy":
			case "random_spread_canopy":
				$this->placeRandomSpreadCanopy($leaves, $cfg, $r, $c, $cx, $cz, $tx, $topY, $tz, $f->canopyDecorationState, $f->hangingBlockState, $minY, $maxY);
				break;

			case "poplar_canopy":
				$rad = $this->evalWeighted($cfg["radius"] ?? 5, $r);
				$h = $this->evalInt($cfg["height"] ?? 5, $r);
				$holeChance = (float) ($cfg["side_hole_chance"] ?? 0.15);
				for($ly = 0; $ly < $h; ++$ly){
					$layerRad = ($ly === 0 || $ly === $h - 1) ? max(2, $rad - 2) : $rad;
					$this->placeDisc($leaves, $r, $c, $cx, $cz, $tx, $topY - $h + 1 + $ly, $tz, $layerRad, $holeChance, $minY, $maxY);
				}
				break;
		}
	}

	/**
	 * @param list<array{stateId: int, weight: int}> $leaves
	 * @param array<string, mixed>                  $cfg
	 */
	private function placeCherryCanopy(array $leaves, array $cfg, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $ly, int $tz, int $minY, int $maxY) : void{
		$radius = max(2, (int) ($cfg["radius"] ?? 4));
		$height = max(3, (int) ($cfg["height"] ?? 5));
		$wideHole = (float) ($cfg["wide_bottom_layer_hole_chance"] ?? 25.0);
		$cornerHole = (float) ($cfg["corner_hole_chance"] ?? 50.0);
		$hangChance = (float) ($cfg["hanging_leaves_chance"] ?? 16.6666);
		$extChance = (float) ($cfg["hanging_leaves_extension_chance"] ?? 33.3333);

		for($dy = 0; $dy < $height; ++$dy){
			$rad = match(true){
				$dy === $height - 1 => 1,
				$dy === $height - 2 => $radius - 1,
				default => $radius,
			};
			for($dx = -$rad; $dx <= $rad; ++$dx){
				for($dz = -$rad; $dz <= $rad; ++$dz){
					$adx = abs($dx);
					$adz = abs($dz);
					$corner = $adx === $rad && $adz === $rad;
					$edge = $adx === $rad || $adz === $rad;
					if($dy === 0 && $corner){
						continue;
					}
					$skip = ($corner && $r->nextFloat() * 100.0 < $cornerHole)
						|| ($dy === 0 && $edge && $r->nextFloat() * 100.0 < $wideHole);
					if($skip){
						continue;
					}
					$state = $this->pickLeaf($leaves, $r);
					$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly + $dy, $tz + $dz, $state, $minY, $maxY);
					if($dy === 0 && $r->nextFloat() * 100.0 < $hangChance){
						$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly - 1, $tz + $dz, $state, $minY, $maxY);
						if($r->nextFloat() * 100.0 < $extChance){
							$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly - 2, $tz + $dz, $state, $minY, $maxY);
						}
					}
				}
			}
		}
	}

	/**
	 * @param list<array{stateId: int, weight: int}> $leaves
	 * @param array<string, mixed>                  $cfg
	 */
	private function placeRandomSpreadCanopy(array $leaves, array $cfg, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $topY, int $tz, ?int $decorState, ?int $hangingState, int $minY, int $maxY) : void{
		$radius = max(1, (int) ($cfg["canopy_radius"] ?? 3));
		$height = max(1, (int) ($cfg["canopy_height"] ?? 2));
		$attempts = max(10, (int) ($cfg["leaf_placement_attempts"] ?? 50));
		$hangChance = $cfg["hanging_block_placement_chance"] ?? 0.25;
		for($i = 0; $i < $attempts; ++$i){
			$dx = $r->nextBoundedInt($radius + 1) - $r->nextBoundedInt($radius + 1);
			$dy = $r->nextBoundedInt($height + 1) - $r->nextBoundedInt($height + 1);
			$dz = $r->nextBoundedInt($radius + 1) - $r->nextBoundedInt($radius + 1);
			$this->setLeaf($c, $cx, $cz, $tx + $dx, $topY + $dy, $tz + $dz, $this->pickLeaf($leaves, $r), $minY, $maxY);
			if($hangingState !== null && $dy < 0 && $this->rollChance($hangChance, $r)){
				$this->setDecor($c, $cx, $cz, $tx + $dx, $topY + $dy - 1, $tz + $dz, $hangingState, $minY, $maxY);
			}
		}
		if($decorState !== null && isset($cfg["canopy_decoration"])){
			$this->decorateCanopyVines($r, $c, $cx, $cz, $tx, $topY - 1, $tz, $radius, $cfg["canopy_decoration"], $minY, $maxY);
		}
	}

	/**
	 * @param list<array{stateId: int, weight: int}> $leaves
	 */
	private function placeFancyBlob(array $leaves, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $ly, int $tz, int $radius, int $height, int $minY, int $maxY) : void{
		for($dy = -1; $dy < $height; ++$dy){
			$layerRad = ($dy === -1 || $dy === $height - 1) ? max(1, $radius - 1) : $radius;
			for($dx = -$layerRad; $dx <= $layerRad; ++$dx){
				for($dz = -$layerRad; $dz <= $layerRad; ++$dz){
					if($dx * $dx + $dz * $dz <= ($layerRad + 0.35) * ($layerRad + 0.35)){
						$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly + $dy, $tz + $dz, $this->pickLeaf($leaves, $r), $minY, $maxY);
					}
				}
			}
		}
	}

	/**
	 * @param list<array{stateId: int, weight: int}> $leaves
	 */
	private function placeDisc(array $leaves, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $ly, int $tz, int $radius, mixed $cornerChance, int $minY, int $maxY) : void{
		for($dx = -$radius; $dx <= $radius; ++$dx){
			for($dz = -$radius; $dz <= $radius; ++$dz){
				$corner = $radius > 0 && abs($dx) === $radius && abs($dz) === $radius;
				$drop = $corner && $this->rollChance($cornerChance, $r);
				if(!$drop){
					$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly, $tz + $dz, $this->pickLeaf($leaves, $r), $minY, $maxY);
				}
			}
		}
	}

	/**
	 * @param list<array{stateId: int, weight: int}> $leaves
	 */
	private function placeMegaDisc(array $leaves, Random $r, Chunk $c, int $cx, int $cz, int $tx, int $ly, int $tz, int $core, int $radius, int $minY, int $maxY) : void{
		$maxX = $core - 1 + $radius;
		$maxZ = $core - 1 + $radius;
		for($dx = -$radius; $dx <= $maxX; ++$dx){
			for($dz = -$radius; $dz <= $maxZ; ++$dz){
				$ox = $dx < 0 ? -$dx : ($dx >= $core ? $dx - $core + 1 : 0);
				$oz = $dz < 0 ? -$dz : ($dz >= $core ? $dz - $core + 1 : 0);
				if($ox * $ox + $oz * $oz <= $radius * $radius + 1){
					$this->setLeaf($c, $cx, $cz, $tx + $dx, $ly, $tz + $dz, $this->pickLeaf($leaves, $r), $minY, $maxY);
				}
			}
		}
	}

	/**
	 * @param array{y: int, x: int, z: int} $states
	 */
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

	/** @param array<string, mixed> $cfg */
	private function decorateTrunkVines(Random $r, Chunk $c, int $cx, int $cz, int $ox, int $y, int $oz, int $height, array $cfg, int $minY, int $maxY, int $width = 1) : void{
		$chance = $cfg["decoration_chance"] ?? 0.33;
		$vines = BdsBlockResolver::vineStates();
		for($i = 0; $i < $height; ++$i){
			foreach(self::DIRS as $d => [$dx, $dz]){
				if($this->rollChance($chance, $r)){
					$vx = $ox + ($dx > 0 ? $width : ($dx < 0 ? -1 : 0));
					$vz = $oz + ($dz > 0 ? $width : ($dz < 0 ? -1 : 0));
					$this->setDecor($c, $cx, $cz, $vx, $y + $i, $vz, $vines[self::DIR_FACES[$d]], $minY, $maxY);
				}
			}
		}
	}

	/** @param array<string, mixed> $cfg */
	private function decorateCanopyVines(Random $r, Chunk $c, int $cx, int $cz, int $tx, int $ly, int $tz, int $radius, array $cfg, int $minY, int $maxY) : void{
		$chance = $cfg["decoration_chance"] ?? 0.25;
		$steps = max(1, (int) ($cfg["num_steps"] ?? 4));
		$vines = BdsBlockResolver::vineStates();
		for($d = 0; $d < 4; ++$d){
			$dx = self::DIRS[$d][0];
			$dz = self::DIRS[$d][1];
			for($s = -$radius; $s <= $radius; ++$s){
				if(!$this->rollChance($chance, $r)){
					continue;
				}
				$vx = $tx + ($dx !== 0 ? $dx * ($radius + 1) : $s);
				$vz = $tz + ($dz !== 0 ? $dz * ($radius + 1) : $s);
				$vine = $vines[self::DIR_FACES[$d]];
				for($k = 0; $k < $steps; ++$k){
					$this->setDecor($c, $cx, $cz, $vx, $ly - $k, $vz, $vine, $minY, $maxY);
				}
			}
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

	private function evalInt(mixed $spec, Random $r) : int{
		if(is_int($spec)){
			return $spec;
		}
		if(is_array($spec) && isset($spec["range_min"], $spec["range_max"])){
			$min = (int) $spec["range_min"];
			$max = (int) $spec["range_max"];
			return $max <= $min ? $min : $min + $r->nextBoundedInt($max - $min + 1);
		}
		return 4;
	}

	private function evalCompoundHeight(mixed $spec, Random $r) : int{
		if(is_int($spec)){
			return $spec;
		}
		if(!is_array($spec)){
			return 5;
		}
		if(isset($spec["range_min"], $spec["range_max"])){
			return $this->evalInt($spec, $r);
		}
		$h = (int) ($spec["base"] ?? 5);
		if(isset($spec["intervals"]) && is_array($spec["intervals"])){
			foreach($spec["intervals"] as $interval){
				if(is_int($interval) && $interval > 0){
					$h += $r->nextBoundedInt($interval);
				}
			}
		}
		return max(2, $h);
	}

	private function evalWeighted(mixed $spec, Random $r) : int{
		if(is_int($spec)){
			return $spec;
		}
		if(!is_array($spec) || $spec === []){
			return 5;
		}
		$total = 0;
		foreach($spec as $entry){
			if(is_array($entry)){
				$total += max(1, (int) ($entry["weight"] ?? 1));
			}
		}
		$pick = $r->nextBoundedInt(max(1, $total));
		foreach($spec as $entry){
			if(is_array($entry)){
				$pick -= max(1, (int) ($entry["weight"] ?? 1));
				if($pick < 0){
					return (int) ($entry["value"] ?? 5);
				}
			}
		}
		return 5;
	}

	private function rollChance(mixed $spec, Random $r) : bool{
		if(is_array($spec) && isset($spec["numerator"], $spec["denominator"])){
			$num = (int) $spec["numerator"];
			$den = max(1, (int) $spec["denominator"]);
			return $r->nextBoundedInt($den) < $num;
		}
		if(is_float($spec) || is_int($spec)){
			$p = (float) $spec;
			// BDS mixes 0..1 probabilities (e.g. 0.15) with 0..100 percentages (e.g. 75.0)
			$prob = $p > 1.0 ? $p / 100.0 : $p;
			return $r->nextFloat() < $prob;
		}
		return false;
	}

	private function setLog(Chunk $c, int $cx, int $cz, int $wx, int $wy, int $wz, int $stateId, int $minY, int $maxY) : void{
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
		if(($wx >> 4) !== $cx || ($wz >> 4) !== $cz || $wy < $minY || $wy > $maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceLeaf($c->getBlockStateId($lx, $wy, $lz))){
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

	private function isVine(int $stateId) : bool{
		return RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->getTypeId() === BlockTypeIds::VINES;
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
}
