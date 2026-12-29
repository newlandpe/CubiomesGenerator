<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use pocketmine\block\Block;
use pocketmine\block\Door;
use pocketmine\block\Lever;
use pocketmine\block\Rail;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Stair;
use pocketmine\block\StraightOnlyRail;
use pocketmine\block\Vine;
use pocketmine\block\Wall;
use pocketmine\block\utils\LeverFacing;
use pocketmine\block\utils\MultiAnyFacing;
use pocketmine\block\utils\StairShape;
use pocketmine\block\utils\WallConnectionType;
use pocketmine\data\bedrock\block\BlockLegacyMetadata;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use function array_values;
use function method_exists;

/** Turns blocks clockwise around the Y axis, whatever property holds their direction. */
final class BlockRotator{

	private const HORIZONTAL = [Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST];

	public static function facing(int $facing, int $turns) : int{
		for($i = 0; $i < ($turns & 3) && Facing::axis($facing) !== Axis::Y; ++$i){
			$facing = Facing::rotateY($facing, true);
		}
		return $facing;
	}

	public static function rotateStateId(int $stateId, int $turns) : int{
		return self::rotate(RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId), $turns)->getStateId();
	}

	public static function rotate(Block $block, int $turns) : Block{
		$turns &= 3;
		if($turns === 0){
			return $block;
		}
		$block = clone $block;

		if($block instanceof Lever){
			$facing = $block->getFacing();
			$odd = ($turns & 1) === 1;
			$block->setFacing(match($facing){
				LeverFacing::UP_AXIS_X => $odd ? LeverFacing::UP_AXIS_Z : $facing,
				LeverFacing::UP_AXIS_Z => $odd ? LeverFacing::UP_AXIS_X : $facing,
				LeverFacing::DOWN_AXIS_X => $odd ? LeverFacing::DOWN_AXIS_Z : $facing,
				LeverFacing::DOWN_AXIS_Z => $odd ? LeverFacing::DOWN_AXIS_X : $facing,
				default => self::leverWall(self::facing($facing->getFacing(), $turns)),
			});
		}elseif($block instanceof Wall){
			/** @var array<2|3|4|5, WallConnectionType> $connections */
			$connections = [];
			foreach($block->getConnections() as $facing => $connection){
				$rotatedFacing = self::facing($facing, $turns);
				if($rotatedFacing === Facing::NORTH || $rotatedFacing === Facing::EAST || $rotatedFacing === Facing::SOUTH || $rotatedFacing === Facing::WEST){
					$connections[$rotatedFacing] = $connection;
				}
			}
			$block->setConnections($connections);
		}elseif(method_exists($block, "isConnectedAt") && method_exists($block, "setConnectedAt")){
			$connected = [];
			foreach(self::HORIZONTAL as $face){
				$connected[self::facing($face, $turns)] = $block->isConnectedAt($face);
			}
			foreach($connected as $face => $value){
				$block->setConnectedAt($face, $value);
			}
		}elseif($block instanceof Vine){
			/** @var list<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST> $faces */
			$faces = [];
			foreach($block->getFaces() as $face){
				$rotated = self::facing($face, $turns);
				if($rotated === Facing::NORTH || $rotated === Facing::EAST || $rotated === Facing::SOUTH || $rotated === Facing::WEST){
					$faces[] = $rotated;
				}
			}
			$block->setFaces($faces);
		}elseif($block instanceof MultiAnyFacing){
			$faces = [];
			foreach($block->getFaces() as $face){
				$faces[] = self::facing($face, $turns);
			}
			$block->setFaces($faces);
		}elseif($block instanceof Rail || $block instanceof StraightOnlyRail){
			$shape = $block->getShape();
			for($i = 0; $i < $turns; ++$i){
				$shape = match($shape){
					BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH => BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST,
					BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST => BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH,
					BlockLegacyMetadata::RAIL_ASCENDING_NORTH => BlockLegacyMetadata::RAIL_ASCENDING_EAST,
					BlockLegacyMetadata::RAIL_ASCENDING_EAST => BlockLegacyMetadata::RAIL_ASCENDING_SOUTH,
					BlockLegacyMetadata::RAIL_ASCENDING_SOUTH => BlockLegacyMetadata::RAIL_ASCENDING_WEST,
					BlockLegacyMetadata::RAIL_ASCENDING_WEST => BlockLegacyMetadata::RAIL_ASCENDING_NORTH,
					BlockLegacyMetadata::RAIL_CURVE_NORTHEAST => BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST,
					BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST => BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST,
					BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST => BlockLegacyMetadata::RAIL_CURVE_NORTHWEST,
					BlockLegacyMetadata::RAIL_CURVE_NORTHWEST => BlockLegacyMetadata::RAIL_CURVE_NORTHEAST,
					default => $shape,
				};
			}
			$block->setShape($shape);
		}elseif(method_exists($block, "getFacing") && method_exists($block, "setFacing")){
			$facing = $block->getFacing();
			if(is_int($facing)){
				$block->setFacing(self::facing($facing, $turns));
			}
		}elseif(method_exists($block, "getAxis") && method_exists($block, "setAxis")){
			$axis = $block->getAxis();
			if(($turns & 1) === 1 && $axis !== Axis::Y){
				$block->setAxis($axis === Axis::X ? Axis::Z : Axis::X);
			}
		}
		if(method_exists($block, "getRotation") && method_exists($block, "setRotation")
			&& (!method_exists($block, "getFacing") || $block->getFacing() === Facing::UP)){
			$block->setRotation(($block->getRotation() + $turns * 4) % 16);
		}
		return $block;
	}

	public static function mirrorStateId(int $stateId, bool $flipX) : int{
		return self::mirror(RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId), $flipX)->getStateId();
	}

	/** Reflects a block: west to east if $flipX, else north to south. */
	public static function mirror(Block $block, bool $flipX) : Block{
		$block = clone $block;
		$axis = $flipX ? Axis::X : Axis::Z;
		$face = static fn(int $f) : int => Facing::axis($f) === $axis ? Facing::opposite($f) : $f;

		if($block instanceof Lever){
			$facing = $block->getFacing();
			if(Facing::axis($facing->getFacing()) !== Axis::Y){
				$block->setFacing(self::leverWall($face($facing->getFacing())));
			}
		}elseif($block instanceof Wall){
			/** @var array<2|3|4|5, WallConnectionType> $connections */
			$connections = [];
			foreach($block->getConnections() as $facing => $connection){
				$mirroredFacing = $face($facing);
				if($mirroredFacing === Facing::NORTH || $mirroredFacing === Facing::EAST || $mirroredFacing === Facing::SOUTH || $mirroredFacing === Facing::WEST){
					$connections[$mirroredFacing] = $connection;
				}
			}
			$block->setConnections($connections);
		}elseif(method_exists($block, "isConnectedAt") && method_exists($block, "setConnectedAt")){
			$connected = [];
			foreach(self::HORIZONTAL as $side){
				$connected[$face($side)] = $block->isConnectedAt($side);
			}
			foreach($connected as $side => $value){
				$block->setConnectedAt($side, $value);
			}
		}elseif($block instanceof Vine){
			/** @var list<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST> $faces */
			$faces = [];
			foreach($block->getFaces() as $side){
				$mirrored = $face($side);
				if($mirrored === Facing::NORTH || $mirrored === Facing::EAST || $mirrored === Facing::SOUTH || $mirrored === Facing::WEST){
					$faces[] = $mirrored;
				}
			}
			$block->setFaces($faces);
		}elseif($block instanceof MultiAnyFacing){
			$block->setFaces(array_map($face, array_values($block->getFaces())));
		}elseif($block instanceof Rail || $block instanceof StraightOnlyRail){
			$shape = $block->getShape();
			$shape = $flipX ? match($shape){
				BlockLegacyMetadata::RAIL_ASCENDING_EAST => BlockLegacyMetadata::RAIL_ASCENDING_WEST,
				BlockLegacyMetadata::RAIL_ASCENDING_WEST => BlockLegacyMetadata::RAIL_ASCENDING_EAST,
				BlockLegacyMetadata::RAIL_CURVE_NORTHEAST => BlockLegacyMetadata::RAIL_CURVE_NORTHWEST,
				BlockLegacyMetadata::RAIL_CURVE_NORTHWEST => BlockLegacyMetadata::RAIL_CURVE_NORTHEAST,
				BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST => BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST,
				BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST => BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST,
				default => $shape,
			} : match($shape){
				BlockLegacyMetadata::RAIL_ASCENDING_NORTH => BlockLegacyMetadata::RAIL_ASCENDING_SOUTH,
				BlockLegacyMetadata::RAIL_ASCENDING_SOUTH => BlockLegacyMetadata::RAIL_ASCENDING_NORTH,
				BlockLegacyMetadata::RAIL_CURVE_NORTHEAST => BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST,
				BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST => BlockLegacyMetadata::RAIL_CURVE_NORTHEAST,
				BlockLegacyMetadata::RAIL_CURVE_NORTHWEST => BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST,
				BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST => BlockLegacyMetadata::RAIL_CURVE_NORTHWEST,
				default => $shape,
			};
			$block->setShape($shape);
		}elseif(method_exists($block, "getFacing") && method_exists($block, "setFacing")){
			$facing = $block->getFacing();
			if(is_int($facing)){
				$block->setFacing($face($facing));
			}
		}
		if(method_exists($block, "getRotation") && method_exists($block, "setRotation")
			&& (!method_exists($block, "getFacing") || $block->getFacing() === Facing::UP)){
			$block->setRotation((($flipX ? 16 : 8) - $block->getRotation() + 16) % 16);
		}
		//left and right change places
		if($block instanceof Stair){
			$block->setShape(match($block->getShape()){
				StairShape::INNER_LEFT => StairShape::INNER_RIGHT,
				StairShape::INNER_RIGHT => StairShape::INNER_LEFT,
				StairShape::OUTER_LEFT => StairShape::OUTER_RIGHT,
				StairShape::OUTER_RIGHT => StairShape::OUTER_LEFT,
				default => StairShape::STRAIGHT,
			});
		}elseif($block instanceof Door){
			$block->setHingeRight(!$block->isHingeRight());
		}
		return $block;
	}

	private static function leverWall(int $facing) : LeverFacing{
		return match($facing){
			Facing::NORTH => LeverFacing::NORTH,
			Facing::SOUTH => LeverFacing::SOUTH,
			Facing::WEST => LeverFacing::WEST,
			default => LeverFacing::EAST,
		};
	}
}
