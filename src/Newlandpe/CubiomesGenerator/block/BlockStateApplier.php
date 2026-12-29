<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\block;

use pocketmine\block\Bell;
use pocketmine\block\Block;
use pocketmine\block\Button;
use pocketmine\block\Lever;
use pocketmine\block\Rail;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\Stair;
use pocketmine\block\StraightOnlyRail;
use pocketmine\block\Wall;
use pocketmine\block\utils\BellAttachmentType;
use pocketmine\block\utils\LeverFacing;
use pocketmine\block\utils\SlabType;
use pocketmine\block\utils\StairShape;
use pocketmine\block\utils\WallConnectionType;
use pocketmine\data\bedrock\block\BlockLegacyMetadata;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use function max;
use function method_exists;
use function min;
use function str_ends_with;

/** Copies Java block state properties onto a PocketMine block. */
final class BlockStateApplier{

	private const FACINGS = [
		"north" => Facing::NORTH, "south" => Facing::SOUTH, "west" => Facing::WEST,
		"east" => Facing::EAST, "up" => Facing::UP, "down" => Facing::DOWN,
	];

	/** @param array<string, string> $p */
	public static function apply(Block $block, string $name, array $p) : Block{
		$facing = isset($p["facing"]) ? (self::FACINGS[$p["facing"]] ?? null) : null;
		$horizontal = $facing !== null && Facing::axis($facing) !== Axis::Y;

		if($name === "lever"){
			if(!$block instanceof Lever){
				throw new \LogicException("Java lever resolved to " . $block::class);
			}
			$x = $horizontal && Facing::axis($facing) === Axis::X;
			$block->setFacing(match($p["face"] ?? "wall"){
				"floor" => $x ? LeverFacing::UP_AXIS_X : LeverFacing::UP_AXIS_Z,
				"ceiling" => $x ? LeverFacing::DOWN_AXIS_X : LeverFacing::DOWN_AXIS_Z,
				default => match($facing){
					Facing::SOUTH => LeverFacing::SOUTH,
					Facing::WEST => LeverFacing::WEST,
					Facing::EAST => LeverFacing::EAST,
					default => LeverFacing::NORTH,
				},
			});
			$block->setActivated(($p["powered"] ?? "") === "true");
			return $block;
		}
		if(str_ends_with($name, "_button") && isset($p["face"])){
			if(!$block instanceof Button){
				throw new \LogicException("Java button resolved to " . $block::class);
			}
			$block->setFacing(match($p["face"]){
				"floor" => Facing::UP,
				"ceiling" => Facing::DOWN,
				default => $facing ?? Facing::NORTH,
			});
			return $block;
		}
		if($name === "repeater"){
			if(!$block instanceof RedstoneRepeater){
				throw new \LogicException("Java repeater resolved to " . $block::class);
			}
			//PocketMine's facing is the side of the input, as in Java
			if($horizontal){
				$block->setFacing($facing);
			}
			$block->setDelay(max(1, min(4, (int) ($p["delay"] ?? 1))));
			return $block;
		}
		if($name === "comparator"){
			if(!$block instanceof RedstoneComparator){
				throw new \LogicException("Java comparator resolved to " . $block::class);
			}
			if($horizontal){
				$block->setFacing($facing);
			}
			$block->setSubtractMode(($p["mode"] ?? "") === "subtract");
			return $block;
		}
		if($name === "bell"){
			if(!$block instanceof Bell){
				throw new \LogicException("Java bell resolved to " . $block::class);
			}
			$block->setAttachmentType(match($p["attachment"] ?? "floor"){
				"ceiling" => BellAttachmentType::CEILING,
				"single_wall" => BellAttachmentType::ONE_WALL,
				"double_wall" => BellAttachmentType::TWO_WALLS,
				default => BellAttachmentType::FLOOR,
			});
			//Java's single_wall facing points toward the supporting wall; PocketMine checks opposite($facing)
			if(($p["attachment"] ?? "") === "single_wall" && $horizontal){
				$facing = Facing::opposite($facing);
			}
		}

		if(($block instanceof Rail || $block instanceof StraightOnlyRail) && isset($p["shape"])){
			$shape = match($p["shape"]){
				"north_south" => BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH,
				"east_west" => BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST,
				"ascending_east" => BlockLegacyMetadata::RAIL_ASCENDING_EAST,
				"ascending_west" => BlockLegacyMetadata::RAIL_ASCENDING_WEST,
				"ascending_north" => BlockLegacyMetadata::RAIL_ASCENDING_NORTH,
				"ascending_south" => BlockLegacyMetadata::RAIL_ASCENDING_SOUTH,
				"south_east" => BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST,
				"south_west" => BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST,
				"north_west" => BlockLegacyMetadata::RAIL_CURVE_NORTHWEST,
				"north_east" => BlockLegacyMetadata::RAIL_CURVE_NORTHEAST,
				default => null,
			};
			if($shape !== null && ($block instanceof Rail || $shape <= BlockLegacyMetadata::RAIL_ASCENDING_SOUTH)){
				$block->setShape($shape);
			}
		}
		//Java's cocoa facing points toward the jungle log; PocketMine checks opposite($facing)
		if($name === "cocoa" && $horizontal){
			$facing = Facing::opposite($facing);
		}
		if($facing !== null && method_exists($block, "setFacing")){
			try{
				$block->setFacing($facing);
			}catch(\InvalidArgumentException){
				//e.g. an "up" facing on a horizontal-only block
			}
		}
		if(isset($p["axis"]) && method_exists($block, "setAxis")){
			$block->setAxis(match($p["axis"]){ "x" => Axis::X, "z" => Axis::Z, default => Axis::Y });
		}
		if(isset($p["rotation"]) && method_exists($block, "setRotation")){
			$block->setRotation((int) $p["rotation"] & 15);
		}
		if(isset($p["type"]) && method_exists($block, "setSlabType")){
			$block->setSlabType(match($p["type"]){ "top" => SlabType::TOP, "double" => SlabType::DOUBLE, default => SlabType::BOTTOM });
		}
		if($block instanceof Stair){
			$block->setUpsideDown(($p["half"] ?? "") === "top");
			$block->setShape(match($p["shape"] ?? ""){
				"inner_left" => StairShape::INNER_LEFT, "inner_right" => StairShape::INNER_RIGHT,
				"outer_left" => StairShape::OUTER_LEFT, "outer_right" => StairShape::OUTER_RIGHT,
				default => StairShape::STRAIGHT,
			});
		}elseif(method_exists($block, "setUpsideDown")){
			$block->setUpsideDown(($p["half"] ?? "") === "top");
		}elseif(method_exists($block, "setTop") && isset($p["half"])){
			//trapdoors use top/bottom, doors and double plants upper/lower
			$block->setTop($p["half"] === "top" || $p["half"] === "upper");
		}
		if(isset($p["open"]) && method_exists($block, "setOpen")){
			$block->setOpen($p["open"] === "true");
		}
		if(isset($p["hinge"]) && method_exists($block, "setHingeRight")){
			$block->setHingeRight($p["hinge"] === "right");
		}
		if(isset($p["part"]) && method_exists($block, "setHead")){
			$block->setHead($p["part"] === "head");
		}
		if(isset($p["hanging"]) && method_exists($block, "setHanging")){
			$block->setHanging($p["hanging"] === "true");
		}
		if(isset($p["eye"]) && method_exists($block, "setEye")){
			$block->setEye($p["eye"] === "true");
		}
		if(isset($p["lit"]) && method_exists($block, "setLit")){
			$block->setLit($p["lit"] === "true");
		}elseif(isset($p["lit"]) && method_exists($block, "setPowered")){
			$block->setPowered($p["lit"] === "true");
		}
		if(isset($p["layers"]) && method_exists($block, "setLayers")){
			$block->setLayers((int) $p["layers"]);
		}
		if(isset($p["age"]) && method_exists($block, "setAge")){
			try{
				$block->setAge((int) $p["age"]);
			}catch(\InvalidArgumentException){
				//Java has a longer growth range for a few plants
			}
		}
		if(isset($p["flower_amount"]) && method_exists($block, "setCount")){
			$block->setCount(max(1, min(4, (int) $p["flower_amount"])));
		}
		if(($p["persistent"] ?? "") === "true" && method_exists($block, "setNoDecay")){
			$block->setNoDecay(true);
		}

		if(isset($p["north"]) || isset($p["east"]) || isset($p["south"]) || isset($p["west"])){
			foreach(["north", "south", "west", "east"] as $side){
				$value = $p[$side] ?? "false";
				$face = self::FACINGS[$side];
				if(str_ends_with($name, "_wall")){
					if(!$block instanceof Wall){
						throw new \LogicException("Java wall resolved to " . $block::class);
					}
					$block->setConnection($face, match($value){
						"tall" => WallConnectionType::TALL,
						"low", "true" => WallConnectionType::SHORT,
						default => null,
					});
				}elseif(method_exists($block, "setConnectedAt")){
					$block->setConnectedAt($face, $value === "true");
				}elseif(method_exists($block, "setFace")){
					$block->setFace($face, $value === "true");
				}
			}
		}
		if(isset($p["up"]) && str_ends_with($name, "_wall")){
			if(!$block instanceof Wall){
				throw new \LogicException("Java wall resolved to " . $block::class);
			}
			$block->setPost($p["up"] === "true");
		}
		return $block;
	}
}
