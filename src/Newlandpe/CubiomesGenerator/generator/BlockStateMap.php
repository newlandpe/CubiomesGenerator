<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;

/** Block state IDs which the native generator writes. */
final class BlockStateMap{

	/** @return array<string, int> */
	public static function create() : array{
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
			"infested_stone" => JavaBlockTranslator::translate("minecraft:infested_stone", []) ?? VanillaBlocks::STONE(),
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
