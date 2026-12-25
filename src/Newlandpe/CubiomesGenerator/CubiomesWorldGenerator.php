<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Cubiomes\WorldGenerator;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use function max;

/**
 * PocketMine creates one instance per AsyncWorker thread, so every thread owns
 * an independent native generator.
 *
 * Generator options (preset): "" for the newest supported version, or one of
 * the keys of self::VERSIONS, e.g. "1.20".
 */
final class CubiomesWorldGenerator extends AbstractCubiomesGenerator{

	private const VERSIONS = [
		"" => \Cubiomes\MC_1_21,
		"1.13" => \Cubiomes\MC_1_13,
		"1.14" => \Cubiomes\MC_1_14,
		"1.15" => \Cubiomes\MC_1_15,
		"1.16.1" => \Cubiomes\MC_1_16_1,
		"1.16" => \Cubiomes\MC_1_16,
		"1.17" => \Cubiomes\MC_1_17,
		"1.18" => \Cubiomes\MC_1_18,
		"1.19.2" => \Cubiomes\MC_1_19_2,
		"1.19" => \Cubiomes\MC_1_19,
		"1.20" => \Cubiomes\MC_1_20,
		"1.21.1" => \Cubiomes\MC_1_21_1,
		"1.21.3" => \Cubiomes\MC_1_21_3,
		"1.21.4" => \Cubiomes\MC_1_21_4,
		"1.21.5" => \Cubiomes\MC_1_21_5,
		"1.21.6" => \Cubiomes\MC_1_21_6,
		"1.21.9" => \Cubiomes\MC_1_21_9,
		"1.21.11" => \Cubiomes\MC_1_21_11,
		"1.21" => \Cubiomes\MC_1_21,
		"26.1" => \Cubiomes\MC_26_1,
		"26.2" => \Cubiomes\MC_26_2,
		"26.3" => \Cubiomes\MC_26_3,
		"26.4" => \Cubiomes\MC_26_4,
		"newest" => \Cubiomes\MC_NEWEST,
	];

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset, \Cubiomes\DIM_OVERWORLD);
	}

	/** @throws InvalidGeneratorOptionsException */
	public static function parseVersion(string $preset) : int{
		return self::VERSIONS[$preset] ?? throw new InvalidGeneratorOptionsException(
			"Unknown cubiomes generator option \"$preset\" (expected 1.13..1.21.11, 26.1..26.4, newest or empty)"
		);
	}

	public static function findSpawn(int $seed, int $dimension = \Cubiomes\DIM_OVERWORLD) : Vector3{
		$native = new WorldGenerator($seed, self::blockStateMap(), \Cubiomes\MC_1_21, $dimension);
		$spawn = $native->getSpawn();
		return new Vector3($spawn["x"], max($dimension === \Cubiomes\DIM_OVERWORLD ? 64 : 32, $spawn["y"] + 2), $spawn["z"]);
	}

	/** @return array<string, int> */
	public static function blockStateMap() : array{
		$blocks = [
			"air" => VanillaBlocks::AIR(),
			"stone" => VanillaBlocks::STONE(),
			"deepslate" => VanillaBlocks::DEEPSLATE(),
			"bedrock" => VanillaBlocks::BEDROCK(),
			"water" => VanillaBlocks::WATER(),
			"grass" => VanillaBlocks::GRASS(),
			"dirt" => VanillaBlocks::DIRT(),
			"sand" => VanillaBlocks::SAND(),
			"gravel" => VanillaBlocks::GRAVEL(),
			"snow" => VanillaBlocks::SNOW_LAYER(),
			"snow_block" => VanillaBlocks::SNOW(),
			"ice" => VanillaBlocks::ICE(),
			"packed_ice" => VanillaBlocks::PACKED_ICE(),
			"lava" => VanillaBlocks::LAVA(),
			"sandstone" => VanillaBlocks::SANDSTONE(),
			"red_sand" => VanillaBlocks::RED_SAND(),
			"terracotta" => VanillaBlocks::HARDENED_CLAY(),
			"orange_terracotta" => VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::ORANGE),
			"mycelium" => VanillaBlocks::MYCELIUM(),
			"podzol" => VanillaBlocks::PODZOL(),
			"mud" => VanillaBlocks::MUD(),
			"calcite" => VanillaBlocks::CALCITE(),
			"granite" => VanillaBlocks::GRANITE(),
			"diorite" => VanillaBlocks::DIORITE(),
			"andesite" => VanillaBlocks::ANDESITE(),
			"tuff" => VanillaBlocks::TUFF(),
			"clay" => VanillaBlocks::CLAY(),
			"coal_ore" => VanillaBlocks::COAL_ORE(),
			"deepslate_coal_ore" => VanillaBlocks::DEEPSLATE_COAL_ORE(),
			"iron_ore" => VanillaBlocks::IRON_ORE(),
			"deepslate_iron_ore" => VanillaBlocks::DEEPSLATE_IRON_ORE(),
			"gold_ore" => VanillaBlocks::GOLD_ORE(),
			"deepslate_gold_ore" => VanillaBlocks::DEEPSLATE_GOLD_ORE(),
			"diamond_ore" => VanillaBlocks::DIAMOND_ORE(),
			"deepslate_diamond_ore" => VanillaBlocks::DEEPSLATE_DIAMOND_ORE(),
			"redstone_ore" => VanillaBlocks::REDSTONE_ORE(),
			"deepslate_redstone_ore" => VanillaBlocks::DEEPSLATE_REDSTONE_ORE(),
			"lapis_ore" => VanillaBlocks::LAPIS_LAZULI_ORE(),
			"deepslate_lapis_ore" => VanillaBlocks::DEEPSLATE_LAPIS_LAZULI_ORE(),
			"copper_ore" => VanillaBlocks::COPPER_ORE(),
			"deepslate_copper_ore" => VanillaBlocks::DEEPSLATE_COPPER_ORE(),
			"emerald_ore" => VanillaBlocks::EMERALD_ORE(),
			"deepslate_emerald_ore" => VanillaBlocks::DEEPSLATE_EMERALD_ORE(),
			"oak_log" => VanillaBlocks::OAK_LOG(),
			"oak_leaves" => VanillaBlocks::OAK_LEAVES(),
			"birch_log" => VanillaBlocks::BIRCH_LOG(),
			"birch_leaves" => VanillaBlocks::BIRCH_LEAVES(),
			"spruce_log" => VanillaBlocks::SPRUCE_LOG(),
			"spruce_leaves" => VanillaBlocks::SPRUCE_LEAVES(),
			"jungle_log" => VanillaBlocks::JUNGLE_LOG(),
			"jungle_leaves" => VanillaBlocks::JUNGLE_LEAVES(),
			"acacia_log" => VanillaBlocks::ACACIA_LOG(),
			"acacia_leaves" => VanillaBlocks::ACACIA_LEAVES(),
			"dark_oak_log" => VanillaBlocks::DARK_OAK_LOG(),
			"dark_oak_leaves" => VanillaBlocks::DARK_OAK_LEAVES(),
			"cherry_log" => VanillaBlocks::CHERRY_LOG(),
			"cherry_leaves" => VanillaBlocks::CHERRY_LEAVES(),
			"mangrove_log" => VanillaBlocks::MANGROVE_LOG(),
			"mangrove_leaves" => VanillaBlocks::MANGROVE_LEAVES(),
			"short_grass" => VanillaBlocks::TALL_GRASS(),
			"fern" => VanillaBlocks::FERN(),
			"poppy" => VanillaBlocks::POPPY(),
			"dandelion" => VanillaBlocks::DANDELION(),
			"sugar_cane" => VanillaBlocks::SUGARCANE(),
			"cactus" => VanillaBlocks::CACTUS(),
			"dead_bush" => VanillaBlocks::DEAD_BUSH(),
			"netherrack" => VanillaBlocks::NETHERRACK(),
			"soul_sand" => VanillaBlocks::SOUL_SAND(),
			"soul_soil" => VanillaBlocks::SOUL_SOIL(),
			"basalt" => VanillaBlocks::BASALT(),
			"blackstone" => VanillaBlocks::BLACKSTONE(),
			"crimson_nylium" => VanillaBlocks::CRIMSON_NYLIUM(),
			"warped_nylium" => VanillaBlocks::WARPED_NYLIUM(),
			"magma" => VanillaBlocks::MAGMA(),
			"nether_quartz_ore" => VanillaBlocks::NETHER_QUARTZ_ORE(),
			"nether_gold_ore" => VanillaBlocks::NETHER_GOLD_ORE(),
			"ancient_debris" => VanillaBlocks::ANCIENT_DEBRIS(),
			"end_stone" => VanillaBlocks::END_STONE(),
		];
		$map = [];
		foreach($blocks as $name => $block){
			$map[$name] = $block->getStateId();
		}
		return $map;
	}
}
