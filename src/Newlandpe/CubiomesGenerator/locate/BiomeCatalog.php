<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\locate;

use function array_keys;
use function array_slice;
use function asort;
use function levenshtein;
use function sort;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

/**
 * Catalog of Java biome IDs supported by ext-cubiomes (cubiomes/biomes.h),
 * including modern 1.18+ canonical names and legacy/Bedrock aliases.
 *
 * @phpstan-type BiomeEntry array{name: string, id: int, dimension: int, yLevels: list<int>, surface: bool}
 */
final class BiomeCatalog{

	/** @var array<string, array{id: int, dim: int, yLevels: list<int>, surface: bool, autocomplete: bool}> */
	private const BIOMES = [
		// Overworld (active 1.18+ canonical biomes)
		"ocean" => ["id" => 0, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"plains" => ["id" => 1, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"desert" => ["id" => 2, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"windswept_hills" => ["id" => 3, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"forest" => ["id" => 4, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"taiga" => ["id" => 5, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"swamp" => ["id" => 6, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"river" => ["id" => 7, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"frozen_ocean" => ["id" => 10, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"frozen_river" => ["id" => 11, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"snowy_plains" => ["id" => 12, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"mushroom_fields" => ["id" => 14, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"beach" => ["id" => 16, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"jungle" => ["id" => 21, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"sparse_jungle" => ["id" => 23, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"deep_ocean" => ["id" => 24, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"stony_shore" => ["id" => 25, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"snowy_beach" => ["id" => 26, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"birch_forest" => ["id" => 27, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"dark_forest" => ["id" => 29, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"snowy_taiga" => ["id" => 30, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"old_growth_pine_taiga" => ["id" => 32, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"windswept_forest" => ["id" => 34, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"savanna" => ["id" => 35, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"savanna_plateau" => ["id" => 36, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"badlands" => ["id" => 37, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"wooded_badlands" => ["id" => 38, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"warm_ocean" => ["id" => 44, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"lukewarm_ocean" => ["id" => 45, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"cold_ocean" => ["id" => 46, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"deep_warm_ocean" => ["id" => 47, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"deep_lukewarm_ocean" => ["id" => 48, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"deep_cold_ocean" => ["id" => 49, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"deep_frozen_ocean" => ["id" => 50, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"sunflower_plains" => ["id" => 129, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"windswept_gravelly_hills" => ["id" => 131, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"flower_forest" => ["id" => 132, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"ice_spikes" => ["id" => 140, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"old_growth_birch_forest" => ["id" => 155, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"old_growth_spruce_taiga" => ["id" => 160, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"windswept_savanna" => ["id" => 163, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"eroded_badlands" => ["id" => 165, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"bamboo_jungle" => ["id" => 168, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"dripstone_caves" => ["id" => 174, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [0, -32, 32], "surface" => false, "autocomplete" => true],
		"lush_caves" => ["id" => 175, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [0, -32, 32], "surface" => false, "autocomplete" => true],
		"meadow" => ["id" => 177, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [112, 80, 144], "surface" => true, "autocomplete" => true],
		"grove" => ["id" => 178, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [112, 80, 144], "surface" => true, "autocomplete" => true],
		"snowy_slopes" => ["id" => 179, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [128, 96, 160], "surface" => true, "autocomplete" => true],
		"jagged_peaks" => ["id" => 180, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [144, 112, 180], "surface" => true, "autocomplete" => true],
		"frozen_peaks" => ["id" => 181, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [144, 112, 180], "surface" => true, "autocomplete" => true],
		"stony_peaks" => ["id" => 182, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [128, 96, 160], "surface" => true, "autocomplete" => true],
		"deep_dark" => ["id" => 183, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [-48, -32], "surface" => false, "autocomplete" => true],
		"mangrove_swamp" => ["id" => 184, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"cherry_grove" => ["id" => 185, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [96, 128, 64], "surface" => true, "autocomplete" => true],
		"pale_garden" => ["id" => 186, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => true],
		"sulfur_caves" => ["id" => 187, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [0, -32, 32], "surface" => false, "autocomplete" => false],
		"dappled_forest" => ["id" => 188, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"ice_caves" => ["id" => 189, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [0, -32, 32], "surface" => false, "autocomplete" => false],

		// Legacy pre-1.18 Overworld hills/mutated biomes (still resolvable by name)
		"snowy_mountains" => ["id" => 13, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"mushroom_field_shore" => ["id" => 15, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"desert_hills" => ["id" => 17, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"wooded_hills" => ["id" => 18, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"taiga_hills" => ["id" => 19, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"mountain_edge" => ["id" => 20, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"jungle_hills" => ["id" => 22, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"birch_forest_hills" => ["id" => 28, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"snowy_taiga_hills" => ["id" => 31, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"giant_tree_taiga_hills" => ["id" => 33, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"badlands_plateau" => ["id" => 39, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"desert_lakes" => ["id" => 130, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"taiga_mountains" => ["id" => 133, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"swamp_hills" => ["id" => 134, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"modified_jungle" => ["id" => 149, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"modified_jungle_edge" => ["id" => 151, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"tall_birch_hills" => ["id" => 156, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"dark_forest_hills" => ["id" => 157, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"snowy_taiga_mountains" => ["id" => 158, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"giant_spruce_taiga_hills" => ["id" => 161, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"modified_gravelly_mountains" => ["id" => 162, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"shattered_savanna_plateau" => ["id" => 164, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"modified_wooded_badlands_plateau" => ["id" => 166, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"modified_badlands_plateau" => ["id" => 167, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],
		"bamboo_jungle_hills" => ["id" => 169, "dim" => \Cubiomes\DIM_OVERWORLD, "yLevels" => [64, 96], "surface" => true, "autocomplete" => false],

		// Nether
		"nether_wastes" => ["id" => 8, "dim" => \Cubiomes\DIM_NETHER, "yLevels" => [64, 32, 96], "surface" => false, "autocomplete" => true],
		"soul_sand_valley" => ["id" => 170, "dim" => \Cubiomes\DIM_NETHER, "yLevels" => [64, 32, 96], "surface" => false, "autocomplete" => true],
		"crimson_forest" => ["id" => 171, "dim" => \Cubiomes\DIM_NETHER, "yLevels" => [64, 32, 96], "surface" => false, "autocomplete" => true],
		"warped_forest" => ["id" => 172, "dim" => \Cubiomes\DIM_NETHER, "yLevels" => [64, 32, 96], "surface" => false, "autocomplete" => true],
		"basalt_deltas" => ["id" => 173, "dim" => \Cubiomes\DIM_NETHER, "yLevels" => [64, 32, 96], "surface" => false, "autocomplete" => true],

		// End
		"the_end" => ["id" => 9, "dim" => \Cubiomes\DIM_END, "yLevels" => [64], "surface" => false, "autocomplete" => true],
		"small_end_islands" => ["id" => 40, "dim" => \Cubiomes\DIM_END, "yLevels" => [64], "surface" => false, "autocomplete" => true],
		"end_midlands" => ["id" => 41, "dim" => \Cubiomes\DIM_END, "yLevels" => [64], "surface" => false, "autocomplete" => true],
		"end_highlands" => ["id" => 42, "dim" => \Cubiomes\DIM_END, "yLevels" => [64], "surface" => false, "autocomplete" => true],
		"end_barrens" => ["id" => 43, "dim" => \Cubiomes\DIM_END, "yLevels" => [64], "surface" => false, "autocomplete" => true],
	];

	/** @var array<string, string> */
	private const ALIASES = [
		"mountains" => "windswept_hills",
		"extreme_hills" => "windswept_hills",
		"snowy_tundra" => "snowy_plains",
		"ice_plains" => "snowy_plains",
		"giant_tree_taiga" => "old_growth_pine_taiga",
		"mega_taiga" => "old_growth_pine_taiga",
		"giant_spruce_taiga" => "old_growth_spruce_taiga",
		"tall_birch_forest" => "old_growth_birch_forest",
		"jungle_edge" => "sparse_jungle",
		"stone_shore" => "stony_shore",
		"stone_beach" => "stony_shore",
		"wooded_mountains" => "windswept_forest",
		"gravelly_mountains" => "windswept_gravelly_hills",
		"shattered_savanna" => "windswept_savanna",
		"wooded_badlands_plateau" => "wooded_badlands",
		"mesa" => "badlands",
		"swampland" => "swamp",
		"roofed_forest" => "dark_forest",
		"mushroom_island" => "mushroom_fields",
		"hell" => "nether_wastes",
	];

	/** @var array<int, string>|null */
	private static ?array $idToName = null;

	public static function nameForId(int $biomeId) : ?string{
		if(self::$idToName === null){
			self::$idToName = [];
			foreach(self::BIOMES as $name => $entry){
				$id = $entry["id"];
				if(!isset(self::$idToName[$id]) || $entry["autocomplete"]){
					self::$idToName[$id] = $name;
				}
			}
		}
		return self::$idToName[$biomeId] ?? null;
	}

	public static function normalize(string $input) : string{
		$name = strtolower(trim($input));
		if(str_starts_with($name, "minecraft:")){
			$name = substr($name, 10);
		}
		return $name;
	}

	/** @return BiomeEntry|null */
	public static function resolve(string $input) : ?array{
		$key = self::normalize($input);
		if(isset(self::ALIASES[$key])){
			$key = self::ALIASES[$key];
		}
		$entry = self::BIOMES[$key] ?? null;
		if($entry === null){
			return null;
		}
		return [
			"name" => $key,
			"id" => $entry["id"],
			"dimension" => $entry["dim"],
			"yLevels" => $entry["yLevels"],
			"surface" => $entry["surface"],
		];
	}

	/** @return list<string> */
	public static function autocompleteNames() : array{
		$names = [];
		foreach(self::BIOMES as $name => $entry){
			if($entry["autocomplete"]){
				$names[] = $name;
			}
		}
		sort($names);
		return $names;
	}

	/** @return list<string> */
	public static function suggest(string $input, int $dimension, int $limit = 3) : array{
		$key = self::normalize($input);
		if($key === ""){
			return [];
		}
		/** @var array<string, int> $scores */
		$scores = [];
		foreach(self::BIOMES as $name => $entry){
			if($entry["dim"] !== $dimension || !$entry["autocomplete"]){
				continue;
			}
			$dist = levenshtein($key, $name);
			if($dist <= 4){
				$scores[$name] = $dist;
			}
		}
		asort($scores);
		return array_slice(array_keys($scores), 0, $limit);
	}
}
