<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\CoralType;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use function array_slice;
use function count;
use function is_int;
use function max;
use function min;
use function reset;

/**
 * Vanilla Java Edition procedural coral reef generator mirroring
 * warm_ocean_vegetation (CoralFeature + CoralTreeFeature, CoralMushroomFeature,
 * and CoralClawFeature).
 */
final class CoralBuilder extends ProceduralStructureBuilder{

	/** @var list<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST> */
	private const HORIZONTAL = [Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST];

	public function build(StructureRequest $request, Random $random) : array{
		$types = CoralType::cases();
		$typeCount = count($types);

		/** @var array<string, array{int, int, int, int}> $blocks */
		$blocks = [];
		/** @var array<string, true> $solid */
		$solid = [];
		/** @var array<string, int> $surfaces */
		$surfaces = [];

		$surface = function(int $wx, int $wz) use (&$surfaces) : int{
			$key = "$wx:$wz";
			return $surfaces[$key] ??= $this->native->getSurfaceHeight($wx, $wz);
		};

		$placeBlock = static function(int $wx, int $wy, int $wz, int $coralBlock) use (&$blocks, &$solid, $surface, $random, $types, $typeCount) : bool{
			$key = "$wx:$wy:$wz";
			$aboveKey = "$wx:" . ($wy + 1) . ":$wz";
			if($wy <= $surface($wx, $wz) || $wy + 1 > self::SEA_LEVEL || isset($solid[$key]) || isset($solid[$aboveKey])){
				return false;
			}
			$blocks[$key] = [$wx, $wy, $wz, $coralBlock];
			$solid[$key] = true;

			$topRoll = $random->nextBoundedInt(80);
			if($topRoll < 20){
				$plantType = $types[$random->nextBoundedInt($typeCount)];
				$plant = match($topRoll & 3){
					0, 1 => VanillaBlocks::CORAL()->setCoralType($plantType)->setDead(false),
					2 => VanillaBlocks::CORAL_FAN()->setCoralType($plantType)->setDead(false)->setAxis(Axis::X),
					default => VanillaBlocks::CORAL_FAN()->setCoralType($plantType)->setDead(false)->setAxis(Axis::Z),
				};
				$blocks[$aboveKey] = [$wx, $wy + 1, $wz, $plant->getStateId()];
			}elseif($topRoll < 23){
				$pickle = VanillaBlocks::SEA_PICKLE()->setCount(1 + $random->nextBoundedInt(4))->setUnderwater(true);
				$blocks[$aboveKey] = [$wx, $wy + 1, $wz, $pickle->getStateId()];
			}

			foreach(self::HORIZONTAL as $face){
				if($random->nextFloat() < 0.2){
					[$dx, $dz] = self::horizontalOffset($face);
					$sx = $wx + $dx;
					$sz = $wz + $dz;
					$sideKey = "$sx:$wy:$sz";
					if(!isset($blocks[$sideKey]) && $wy > $surface($sx, $sz) && $wy <= self::SEA_LEVEL){
						$fan = VanillaBlocks::WALL_CORAL_FAN()
							->setCoralType($types[$random->nextBoundedInt($typeCount)])
							->setDead(false)
							->setFacing($face);
						$blocks[$sideKey] = [$sx, $wy, $sz, $fan->getStateId()];
					}
				}
			}

			return true;
		};

		$formations = isset($request->data["coralCount"]) && is_int($request->data["coralCount"])
			? max(1, min(20, $request->data["coralCount"]))
			: (3 + $random->nextBoundedInt(4));
		for($i = 0; $i < $formations; ++$i){
			$ox = $request->x + $random->nextBoundedInt(16);
			$oz = $request->z + $random->nextBoundedInt(16);
			$oy = $surface($ox, $oz) + 1;
			if($oy + 1 > self::SEA_LEVEL){
				continue;
			}
			$type = $types[$random->nextBoundedInt($typeCount)];
			$coralBlock = VanillaBlocks::CORAL_BLOCK()->setCoralType($type)->setDead(false)->getStateId();

			match($random->nextBoundedInt(3)){
				0 => self::buildTree($ox, $oy, $oz, $coralBlock, $random, $placeBlock),
				1 => self::buildMushroom($ox, $oy, $oz, $coralBlock, $random, $placeBlock),
				default => self::buildClaw($ox, $oy, $oz, $coralBlock, $random, $placeBlock),
			};
		}

		if($blocks === []){
			return [];
		}

		$first = reset($blocks);
		[$minX, $minY, $minZ] = $first;
		[$maxX, $maxY, $maxZ] = $first;
		foreach($blocks as [$wx, $wy, $wz]){
			$minX = min($minX, $wx);
			$maxX = max($maxX, $wx);
			$minY = min($minY, $wy);
			$maxY = max($maxY, $wy);
			$minZ = min($minZ, $wz);
			$maxZ = max($maxZ, $wz);
		}

		$sizeX = $maxX - $minX + 1;
		$sizeY = $maxY - $minY + 1;
		$sizeZ = $maxZ - $minZ + 1;
		$templateBlocks = [];
		foreach($blocks as [$wx, $wy, $wz, $stateId]){
			$templateBlocks[self::idx($wx - $minX, $wy - $minY, $wz - $minZ, $sizeY, $sizeZ)] = $stateId;
		}

		$template = new StructureTemplate($sizeX, $sizeY, $sizeZ, $templateBlocks);
		return [new PlacedPiece($template, $minX, $minY, $minZ, PlacedPiece::FLOOD)];
	}

	/**
	 * Vanilla CoralTreeFeature.
	 *
	 * @param \Closure(int, int, int, int) : bool $placeBlock
	 */
	private static function buildTree(int $ox, int $oy, int $oz, int $coralBlock, Random $random, \Closure $placeBlock) : void{
		$trunkHeight = 1 + $random->nextBoundedInt(3);
		$y = $oy;
		for($i = 0; $i < $trunkHeight; ++$i){
			if(!$placeBlock($ox, $y, $oz, $coralBlock)){
				return;
			}
			++$y;
		}
		$topY = $y;

		$branches = 2 + $random->nextBoundedInt(3);
		$dirs = array_slice(self::shuffle(self::HORIZONTAL, $random), 0, $branches);
		foreach($dirs as $dir){
			[$dx, $dz] = self::horizontalOffset($dir);
			$bx = $ox + $dx;
			$by = $topY;
			$bz = $oz + $dz;
			$branchHeight = 2 + $random->nextBoundedInt(5);
			$stepsSinceTurn = 0;
			for($k = 0; $k < $branchHeight && $placeBlock($bx, $by, $bz, $coralBlock); ++$k){
				++$stepsSinceTurn;
				++$by;
				if($k === 0 || ($stepsSinceTurn >= 2 && $random->nextFloat() < 0.25)){
					$bx += $dx;
					$bz += $dz;
					$stepsSinceTurn = 0;
				}
			}
		}
	}

	/**
	 * Vanilla CoralMushroomFeature.
	 *
	 * @param \Closure(int, int, int, int) : bool $placeBlock
	 */
	private static function buildMushroom(int $ox, int $oy, int $oz, int $coralBlock, Random $random, \Closure $placeBlock) : void{
		$sizeY = 3 + $random->nextBoundedInt(3);
		$sizeX = 3 + $random->nextBoundedInt(3);
		$sizeZ = 3 + $random->nextBoundedInt(3);
		$yOffset = 1 + $random->nextBoundedInt(3);

		for($dx = 0; $dx <= $sizeX; ++$dx){
			for($dy = 0; $dy <= $sizeY; ++$dy){
				for($dz = 0; $dz <= $sizeZ; ++$dz){
					$onX = $dx === 0 || $dx === $sizeX;
					$onY = $dy === 0 || $dy === $sizeY;
					$onZ = $dz === 0 || $dz === $sizeZ;
					if((!$onX || !$onY) && (!$onZ || !$onY) && (!$onX || !$onZ)
						&& ($onX || $onY || $onZ)
						&& !($random->nextFloat() < 0.1)){
						$placeBlock($ox + $dx, $oy + $dy - $yOffset, $oz + $dz, $coralBlock);
					}
				}
			}
		}
	}

	/**
	 * Vanilla CoralClawFeature.
	 *
	 * @param \Closure(int, int, int, int) : bool $placeBlock
	 */
	private static function buildClaw(int $ox, int $oy, int $oz, int $coralBlock, Random $random, \Closure $placeBlock) : void{
		if(!$placeBlock($ox, $oy, $oz, $coralBlock)){
			return;
		}
		$mainDir = self::HORIZONTAL[$random->nextBoundedInt(4)];
		$branches = 2 + $random->nextBoundedInt(2);
		$dirs = array_slice(
			self::shuffle([$mainDir, self::rotateCW($mainDir), self::rotateCCW($mainDir)], $random),
			0,
			$branches
		);
		[$mdx, $mdz] = self::horizontalOffset($mainDir);

		foreach($dirs as $branchDir){
			$bx = $ox;
			$by = $oy;
			$bz = $oz;
			$sideSteps = 1 + $random->nextBoundedInt(2);
			[$bdx, $bdz] = self::horizontalOffset($branchDir);
			$bx += $bdx;
			$bz += $bdz;

			if($branchDir === $mainDir){
				$stepDir = $mainDir;
				$mainSteps = 2 + $random->nextBoundedInt(3);
			}else{
				++$by;
				$stepDir = $random->nextBoundedInt(2) === 0 ? $branchDir : Facing::UP;
				$mainSteps = 3 + $random->nextBoundedInt(3);
			}

			[$sdx, $sdy, $sdz] = self::stepOffset($stepDir);
			for($l = 0; $l < $sideSteps && $placeBlock($bx, $by, $bz, $coralBlock); ++$l){
				$bx += $sdx;
				$by += $sdy;
				$bz += $sdz;
			}
			$bx -= $sdx;
			$by -= $sdy;
			$bz -= $sdz;
			++$by;

			for($m = 0; $m < $mainSteps; ++$m){
				$bx += $mdx;
				$bz += $mdz;
				if(!$placeBlock($bx, $by, $bz, $coralBlock)){
					break;
				}
				if($random->nextFloat() < 0.25){
					++$by;
				}
			}
		}
	}

	/**
	 * @template T
	 * @param list<T> $items
	 * @return list<T>
	 */
	private static function shuffle(array $items, Random $random) : array{
		for($i = count($items) - 1; $i > 0; --$i){
			$j = $random->nextBoundedInt($i + 1);
			[$items[$i], $items[$j]] = [$items[$j], $items[$i]];
		}
		return $items;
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
	 * @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST|Facing::UP $face
	 * @return array{int, int, int}
	 */
	private static function stepOffset(int $face) : array{
		return match($face){
			Facing::NORTH => [0, 0, -1],
			Facing::EAST => [1, 0, 0],
			Facing::SOUTH => [0, 0, 1],
			Facing::WEST => [-1, 0, 0],
			Facing::UP => [0, 1, 0],
		};
	}

	/**
	 * @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST $face
	 * @return Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST
	 */
	private static function rotateCW(int $face) : int{
		return match($face){
			Facing::NORTH => Facing::EAST,
			Facing::EAST => Facing::SOUTH,
			Facing::SOUTH => Facing::WEST,
			Facing::WEST => Facing::NORTH,
		};
	}

	/**
	 * @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST $face
	 * @return Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST
	 */
	private static function rotateCCW(int $face) : int{
		return match($face){
			Facing::NORTH => Facing::WEST,
			Facing::WEST => Facing::SOUTH,
			Facing::SOUTH => Facing::EAST,
			Facing::EAST => Facing::NORTH,
		};
	}
}
