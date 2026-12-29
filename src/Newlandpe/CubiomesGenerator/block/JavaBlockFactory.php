<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\block;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\CopperMaterial;
use pocketmine\block\utils\CopperOxidation;
use pocketmine\block\utils\DirtType;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\StringToItemParser;
use function constant;
use function defined;
use function method_exists;
use function preg_match;
use function str_ends_with;
use function str_starts_with;
use function strtoupper;
use function substr;

/** Picks the PocketMine block for a Java block name. */
final class JavaBlockFactory{

	private const COLORS = "white|orange|magenta|light_blue|yellow|lime|pink|gray|light_gray|cyan|purple|blue|brown|green|red|black";

	/** Java name => VanillaBlocks name, where they differ */
	private const ALIASES = [
		"grass_block" => "grass", "grass" => "tall_grass", "short_grass" => "tall_grass",
		"tall_grass" => "double_tallgrass", "dirt_path" => "grass_path",
		"snow" => "snow_layer", "snow_block" => "snow", "terracotta" => "hardened_clay",
		"vine" => "vines", "lily_pad" => "lily_pad", "cobweb" => "cobweb", "hay_block" => "hay_bale",
		"magma_block" => "magma", "spawner" => "monster_spawner", "iron_block" => "iron",
		"gold_block" => "gold", "diamond_block" => "diamond", "emerald_block" => "emerald",
		"lapis_block" => "lapis_lazuli", "coal_block" => "coal", "redstone_block" => "redstone",
		"quartz_block" => "quartz", "jack_o_lantern" => "lit_pumpkin", "cave_air" => "air",
		"skeleton_skull" => "mob_head", "skeleton_wall_skull" => "mob_head", "cocoa" => "cocoa_pod",
		"stone_brick_slab" => "stone_brick_slab", "nether_wart" => "nether_wart",
		"sugar_cane" => "sugarcane", "slime_block" => "slime", "soul_fire" => "soul_fire",
		"purpur_block" => "purpur", "prismarine_brick_slab" => "prismarine_bricks_slab",
		"prismarine_brick_stairs" => "prismarine_bricks_stairs", "cut_red_sandstone" => "cut_red_sandstone",
		"end_stone_bricks" => "end_stone_bricks", "attached_melon_stem" => "melon_stem",
		"attached_pumpkin_stem" => "pumpkin_stem", "kelp_plant" => "water", "seagrass" => "water",
		"tall_seagrass" => "water", "bubble_column" => "water", "sea_grass" => "water",
		"lapis_ore" => "lapis_lazuli_ore", "deepslate_lapis_ore" => "deepslate_lapis_lazuli_ore",
		"dripstone_block" => "stone", "rooted_dirt" => "dirt", "suspicious_sand" => "sand",
		"suspicious_gravel" => "gravel", "infested_stone" => "infested_stone",
		"decorated_pot" => "flower_pot", "amethyst_block" => "amethyst",
	];

	/** @param array<string, string> $p */
	public static function create(string $name, array $p) : ?Block{
		if($name === "structure_void" || $name === "moving_piston" || $name === "jigsaw"){
			return null;
		}
		if($name === "structure_block"){
			return VanillaBlocks::AIR();
		}
		switch($name){
			case "composter":
			case "grindstone":
				return self::vanilla($name) ?? StringToItemParser::getInstance()->parse($name)?->getBlock();
			case "coarse_dirt":
				return VanillaBlocks::DIRT()->setDirtType(DirtType::COARSE);
			case "damaged_anvil":
				return VanillaBlocks::ANVIL()->setDamage(2);
			case "chipped_anvil":
				return VanillaBlocks::ANVIL()->setDamage(1);
			case "illager_captain_wall_banner":
				return VanillaBlocks::OMINOUS_WALL_BANNER();
			case "repeater":
				return VanillaBlocks::REDSTONE_REPEATER();
			case "comparator":
				return VanillaBlocks::REDSTONE_COMPARATOR();
		}
		if(str_starts_with($name, "stripped_")){
			$wood = self::vanilla(substr($name, 9));
			return $wood !== null && method_exists($wood, "setStripped") ? $wood->setStripped(true) : $wood;
		}
		$colors = self::COLORS;
		if(preg_match("/^($colors)_(wool|carpet|bed|stained_glass|stained_glass_pane|terracotta|glazed_terracotta|concrete|concrete_powder|banner|wall_banner|shulker_box|candle)$/D", $name, $m) === 1){
			$block = match($m[2]){
				"wool" => VanillaBlocks::WOOL(),
				"carpet" => VanillaBlocks::CARPET(),
				"bed" => VanillaBlocks::BED(),
				"stained_glass" => VanillaBlocks::STAINED_GLASS(),
				"stained_glass_pane" => VanillaBlocks::STAINED_GLASS_PANE(),
				"terracotta" => VanillaBlocks::STAINED_CLAY(),
				"glazed_terracotta" => VanillaBlocks::GLAZED_TERRACOTTA(),
				"concrete" => VanillaBlocks::CONCRETE(),
				"concrete_powder" => VanillaBlocks::CONCRETE_POWDER(),
				"banner" => VanillaBlocks::BANNER(),
				"wall_banner" => VanillaBlocks::WALL_BANNER(),
				"shulker_box" => VanillaBlocks::DYED_SHULKER_BOX(),
				default => VanillaBlocks::DYED_CANDLE(),
			};
			return $block->setColor(self::color($m[1]));
		}
		if(str_starts_with($name, "potted_")){
			$plant = self::vanilla(match($plantName = substr($name, 7)){
				"azalea_bush" => "azalea",
				"flowering_azalea_bush" => "flowering_azalea",
				default => $plantName,
			});
			$pot = VanillaBlocks::FLOWER_POT();
			if($plant !== null && $pot->canAddPlant($plant)){
				$pot->setPlant($plant);
			}
			return $pot;
		}
		if($name === "wall_torch"){
			return VanillaBlocks::TORCH();
		}
		foreach(["_wall_torch" => "_torch", "_wall_sign" => "_wall_sign", "_wall_hanging_sign" => "_wall_hanging_sign",
			"_hanging_sign" => "_ceiling_center_hanging_sign"] as $suffix => $replacement){
			if(str_ends_with($name, $suffix)){
				return self::vanilla(substr($name, 0, -strlen($suffix)) . $replacement);
			}
		}
		if($name === "iron_chain"){
			return self::vanilla("chain") ?? self::vanilla("iron_chain");
		}
		$waxed = str_starts_with($name, "waxed_");
		$base = $waxed ? substr($name, 6) : $name;
		$oxidation = CopperOxidation::NONE;
		if(str_starts_with($base, "exposed_")){
			$oxidation = CopperOxidation::EXPOSED;
			$base = substr($base, 8);
		}elseif(str_starts_with($base, "weathered_")){
			$oxidation = CopperOxidation::WEATHERED;
			$base = substr($base, 10);
		}elseif(str_starts_with($base, "oxidized_")){
			$oxidation = CopperOxidation::OXIDIZED;
			$base = substr($base, 9);
		}
		if($base === "copper_block" || ($base === "copper" && ($waxed || $oxidation !== CopperOxidation::NONE))){
			$copper = VanillaBlocks::COPPER();
			$copper->setOxidation($oxidation)->setWaxed($waxed);
			return $copper;
		}
		if($waxed || $oxidation !== CopperOxidation::NONE){
			$copper = self::vanilla(self::ALIASES[$base] ?? $base);
			if($copper instanceof CopperMaterial){
				$copper->setOxidation($oxidation)->setWaxed($waxed);
				return $copper;
			}
			if($waxed){
				return $copper;
			}
		}
		return self::vanilla(self::ALIASES[$name] ?? $name);
	}

	private static function vanilla(string $name) : ?Block{
		$constant = strtoupper($name);
		return method_exists(VanillaBlocks::class, $constant) || defined(VanillaBlocks::class . "::$constant")
			? VanillaBlocks::$constant() : null;
	}

	private static function color(string $name) : DyeColor{
		/** @var DyeColor $color */
		$color = constant(DyeColor::class . "::" . strtoupper($name));
		return $color;
	}
}
