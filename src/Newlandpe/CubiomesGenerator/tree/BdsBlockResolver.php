<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use function array_key_exists;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function ksort;
use function method_exists;
use function str_contains;
use function str_ends_with;

/**
 * Resolves Bedrock Dedicated Server block specs (string or {name, states}) into
 * PocketMine-MP runtime state IDs using the server's own block state upgrader.
 */
final class BdsBlockResolver{

	/** @var array<string, int|null> */
	private static array $cache = [];

	/** @var array<int, int>|null */
	private static ?array $vineStates = null;

	/**
	 * @param string|array<string, mixed>|null $spec
	 */
	public static function resolveStateId(mixed $spec) : ?int{
		if($spec === null){
			return null;
		}
		$name = "";
		$states = [];
		if(is_string($spec)){
			$name = $spec;
		}elseif(is_array($spec) && isset($spec["name"]) && is_string($spec["name"])){
			$name = $spec["name"];
			if(isset($spec["states"]) && is_array($spec["states"])){
				$states = $spec["states"];
			}
		}else{
			return null;
		}
		if($name === ""){
			return null;
		}
		if(!str_contains($name, ":")){
			$name = "minecraft:$name";
		}
		$states = self::withDefaultStates($name, $states);
		ksort($states);
		$key = $name . ($states === [] ? "" : ":" . http_build_query($states));
		if(array_key_exists($key, self::$cache)){
			return self::$cache[$key];
		}

		$statesTag = CompoundTag::create();
		foreach($states as $prop => $value){
			if(!is_string($prop)){
				continue;
			}
			if(is_bool($value)){
				$statesTag->setTag($prop, new ByteTag($value ? 1 : 0));
			}elseif(is_int($value)){
				$statesTag->setTag($prop, new IntTag($value));
			}elseif(is_string($value)){
				$statesTag->setTag($prop, new StringTag($value));
			}
		}
		$nbt = CompoundTag::create()
			->setString("name", $name)
			->setTag("states", $statesTag);

		try{
			$data = GlobalBlockStateHandlers::getUpgrader()->upgradeBlockStateNbt($nbt);
			$stateId = GlobalBlockStateHandlers::getDeserializer()->deserialize($data);
		}catch(\Exception){
			$stateId = null;
		}
		return self::$cache[$key] = $stateId;
	}

	/**
	 * Resolves vertical and horizontal pillar-axis variants for a log block.
	 *
	 * @param string|array<string, mixed> $spec
	 * @return array{y: int, x: int, z: int}|null
	 */
	public static function resolveAxisVariants(string|array $spec) : ?array{
		$base = self::resolveStateId($spec);
		if($base === null){
			return null;
		}
		$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($base);
		if(method_exists($block, "setAxis")){
			$yBlock = (clone $block)->setAxis(Axis::Y);
			$xBlock = (clone $block)->setAxis(Axis::X);
			$zBlock = (clone $block)->setAxis(Axis::Z);
			if($yBlock instanceof Block && $xBlock instanceof Block && $zBlock instanceof Block){
				return [
					"y" => $yBlock->getStateId(),
					"x" => $xBlock->getStateId(),
					"z" => $zBlock->getStateId(),
				];
			}
		}
		return ["y" => $base, "x" => $base, "z" => $base];
	}

	/**
	 * Fills in default Bedrock block state properties that BDS feature JSONs
	 * routinely omit but PocketMine's strict deserializer requires.
	 *
	 * @param array<string, mixed> $states
	 * @return array<string, mixed>
	 */
	private static function withDefaultStates(string $name, array $states) : array{
		if(str_ends_with($name, "_log") || str_ends_with($name, "_wood") || str_ends_with($name, "_stem") || str_ends_with($name, "_hyphae")){
			$states["pillar_axis"] ??= "y";
		}elseif(str_ends_with($name, "_leaves") || $name === "minecraft:azalea_leaves_flowered"){
			$states["persistent_bit"] ??= false;
			$states["update_bit"] ??= false;
		}elseif($name === "minecraft:vine"){
			$states["vine_direction_bits"] ??= 0;
		}elseif($name === "minecraft:snow_layer"){
			$states["covered_bit"] ??= false;
			$states["height"] ??= 0;
		}elseif($name === "minecraft:water" || $name === "minecraft:flowing_water"){
			$states["liquid_depth"] ??= 0;
		}elseif($name === "minecraft:mangrove_propagule"){
			$states["hanging"] ??= false;
			$states["propagule_stage"] ??= 0;
		}
		return $states;
	}

	/**
	 * Pre-resolved vine state IDs keyed by Facing direction (horizontal wall attachment).
	 *
	 * @return array<int, int>
	 */
	public static function vineStates() : array{
		if(self::$vineStates === null){
			self::$vineStates = [
				Facing::NORTH => VanillaBlocks::VINES()->setFace(Facing::NORTH, true)->getStateId(),
				Facing::SOUTH => VanillaBlocks::VINES()->setFace(Facing::SOUTH, true)->getStateId(),
				Facing::EAST => VanillaBlocks::VINES()->setFace(Facing::EAST, true)->getStateId(),
				Facing::WEST => VanillaBlocks::VINES()->setFace(Facing::WEST, true)->getStateId(),
			];
		}
		return self::$vineStates;
	}
}
