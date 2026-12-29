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
 * Catalog of structures supported by CubiomesGenerator (StructurePlanner,
 * ext-cubiomes structures.c, and Features.php).
 *
 * Step sizes are derived from structures.c reach (2 * reach/16 + 1) to avoid
 * skipping valid start chunks between sampled chunks.
 *
 * @phpstan-type StructureSourceType 'cubiomes'|'stronghold'|'end_gateway'|'fossil'|'deep_fossil'|'coral'
 * @phpstan-type StructureEntry array{name: string, nativeType: string, dimension: int, source: StructureSourceType, stepChunks: int, maxRadius: int, templateBased: bool}
 */
final class StructureCatalog{

	/** @var array<string, array{nativeType: string, dim: int, source: StructureSourceType, stepChunks: int, maxRadius: int, templateBased: bool, autocomplete: bool}> */
	private const STRUCTURES = [
		// Overworld
		"village" => ["nativeType" => "village", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 12800, "templateBased" => true, "autocomplete" => true],
		"pillager_outpost" => ["nativeType" => "pillager_outpost", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 7, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"ancient_city" => ["nativeType" => "ancient_city", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 17, "maxRadius" => 12800, "templateBased" => true, "autocomplete" => true],
		"trail_ruins" => ["nativeType" => "trail_ruins", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 11, "maxRadius" => 12800, "templateBased" => true, "autocomplete" => true],
		"mansion" => ["nativeType" => "mansion", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 16000, "templateBased" => true, "autocomplete" => true],
		"igloo" => ["nativeType" => "igloo", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"shipwreck" => ["nativeType" => "shipwreck", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 7, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"ocean_ruin" => ["nativeType" => "ocean_ruin", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 7, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"ruined_portal" => ["nativeType" => "ruined_portal", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"desert_pyramid" => ["nativeType" => "desert_pyramid", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"jungle_temple" => ["nativeType" => "jungle_temple", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"swamp_hut" => ["nativeType" => "swamp_hut", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"monument" => ["nativeType" => "monument", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 7, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"buried_treasure" => ["nativeType" => "buried_treasure", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 3, "maxRadius" => 2400, "templateBased" => false, "autocomplete" => true],
		"mineshaft" => ["nativeType" => "mineshaft", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"desert_well" => ["nativeType" => "desert_well", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 3, "maxRadius" => 2400, "templateBased" => false, "autocomplete" => true],
		"geode" => ["nativeType" => "geode", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 3, "maxRadius" => 2400, "templateBased" => false, "autocomplete" => true],
		"trial_chambers" => ["nativeType" => "trial_chambers", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 12800, "templateBased" => true, "autocomplete" => true],
		"abandoned_camp" => ["nativeType" => "abandoned_camp", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => false, "autocomplete" => true],
		"stronghold" => ["nativeType" => "stronghold", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "stronghold", "stepChunks" => 0, "maxRadius" => 0, "templateBased" => false, "autocomplete" => true],
		"fossil" => ["nativeType" => "coal_fossil", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "fossil", "stepChunks" => 3, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"deep_fossil" => ["nativeType" => "diamond_fossil", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "deep_fossil", "stepChunks" => 3, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"coral" => ["nativeType" => "coral", "dim" => \Cubiomes\DIM_OVERWORLD, "source" => "coral", "stepChunks" => 1, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],

		// Nether
		"fortress" => ["nativeType" => "fortress", "dim" => \Cubiomes\DIM_NETHER, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 12800, "templateBased" => false, "autocomplete" => true],
		"bastion" => ["nativeType" => "bastion", "dim" => \Cubiomes\DIM_NETHER, "source" => "cubiomes", "stepChunks" => 9, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => true],
		"nether_fossil" => ["nativeType" => "nether_fossil", "dim" => \Cubiomes\DIM_NETHER, "source" => "cubiomes", "stepChunks" => 3, "maxRadius" => 2400, "templateBased" => true, "autocomplete" => true],
		"ruined_portal_n" => ["nativeType" => "ruined_portal_n", "dim" => \Cubiomes\DIM_NETHER, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 6400, "templateBased" => true, "autocomplete" => false],

		// End
		"end_city" => ["nativeType" => "end_city", "dim" => \Cubiomes\DIM_END, "source" => "cubiomes", "stepChunks" => 13, "maxRadius" => 12800, "templateBased" => true, "autocomplete" => true],
		"end_gateway" => ["nativeType" => "end_gateway", "dim" => \Cubiomes\DIM_END, "source" => "end_gateway", "stepChunks" => 3, "maxRadius" => 4800, "templateBased" => false, "autocomplete" => true],
		"end_island" => ["nativeType" => "end_island", "dim" => \Cubiomes\DIM_END, "source" => "cubiomes", "stepChunks" => 5, "maxRadius" => 4800, "templateBased" => false, "autocomplete" => true],
	];

	/** @var array<string, string> */
	private const ALIASES = [
		"woodland_mansion" => "mansion",
		"ocean_monument" => "monument",
		"nether_fortress" => "fortress",
		"bastion_remnant" => "bastion",
		"desert_temple" => "desert_pyramid",
		"jungle_pyramid" => "jungle_temple",
		"witch_hut" => "swamp_hut",
		"ocean_ruins" => "ocean_ruin",
		"amethyst_geode" => "geode",
		"coral_reef" => "coral",
		"overworld_fossil" => "fossil",
	];

	public static function normalize(string $input) : string{
		$name = strtolower(trim($input));
		if(str_starts_with($name, "minecraft:")){
			$name = substr($name, 10);
		}
		return $name;
	}

	/** @return StructureEntry|null */
	public static function resolve(string $input, int $dimension) : ?array{
		$key = self::canonicalKey($input, $dimension);
		$entry = self::STRUCTURES[$key] ?? null;
		if($entry === null || $entry["dim"] !== $dimension){
			return null;
		}
		return self::pack($key, $entry);
	}

	/** @return StructureEntry|null */
	public static function resolveAny(string $input) : ?array{
		$key = self::normalize($input);
		if(isset(self::ALIASES[$key])){
			$key = self::ALIASES[$key];
		}
		$entry = self::STRUCTURES[$key] ?? null;
		if($entry === null){
			return null;
		}
		return self::pack($key, $entry);
	}

	/** @return list<string> */
	public static function autocompleteNames() : array{
		$names = [];
		foreach(self::STRUCTURES as $name => $entry){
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
		foreach(self::STRUCTURES as $name => $entry){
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

	private static function canonicalKey(string $input, int $dimension) : string{
		$key = self::normalize($input);
		if(isset(self::ALIASES[$key])){
			$key = self::ALIASES[$key];
		}
		if($key === "ruined_portal" && $dimension === \Cubiomes\DIM_NETHER){
			return "ruined_portal_n";
		}
		return $key;
	}

	/**
	 * @param array{nativeType: string, dim: int, source: StructureSourceType, stepChunks: int, maxRadius: int, templateBased: bool, autocomplete: bool} $entry
	 * @return StructureEntry
	 */
	private static function pack(string $name, array $entry) : array{
		return [
			"name" => $name,
			"nativeType" => $entry["nativeType"],
			"dimension" => $entry["dim"],
			"source" => $entry["source"],
			"stepChunks" => $entry["stepChunks"],
			"maxRadius" => $entry["maxRadius"],
			"templateBased" => $entry["templateBased"],
		];
	}
}
