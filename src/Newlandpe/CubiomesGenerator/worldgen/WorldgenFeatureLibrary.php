<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\worldgen;

use Newlandpe\CubiomesGenerator\locate\BiomeCatalog;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function str_starts_with;
use function substr;

/**
 * Thread-local cache of vanilla Java Edition worldgen definitions:
 * biome VEGETAL_DECORATION lists, placed_feature modifiers, and
 * configured_feature random selectors (trees_*.json, etc.).
 */
final class WorldgenFeatureLibrary{

	private static ?string $directory = null;
	private static ?self $instance = null;

	/** Fallback mapping for legacy/pre-1.18 or newer biomes absent from a 1.21 datapack. */
	private const BIOME_FALLBACK = [
		"pale_garden" => "dark_forest",
		"deep_warm_ocean" => "warm_ocean",
		"wooded_hills" => "forest",
		"birch_forest_hills" => "birch_forest",
		"tall_birch_hills" => "old_growth_birch_forest",
		"dark_forest_hills" => "dark_forest",
		"taiga_hills" => "taiga",
		"taiga_mountains" => "taiga",
		"snowy_taiga_hills" => "snowy_taiga",
		"snowy_taiga_mountains" => "snowy_taiga",
		"giant_tree_taiga_hills" => "old_growth_pine_taiga",
		"giant_spruce_taiga_hills" => "old_growth_spruce_taiga",
		"jungle_hills" => "jungle",
		"modified_jungle" => "jungle",
		"modified_jungle_edge" => "sparse_jungle",
		"bamboo_jungle_hills" => "bamboo_jungle",
		"swamp_hills" => "swamp",
		"shattered_savanna_plateau" => "windswept_savanna",
		"desert_hills" => "desert",
		"desert_lakes" => "desert",
		"badlands_plateau" => "badlands",
		"modified_badlands_plateau" => "badlands",
		"modified_wooded_badlands_plateau" => "wooded_badlands",
		"mushroom_field_shore" => "mushroom_fields",
		"snowy_mountains" => "snowy_plains",
		"mountain_edge" => "windswept_hills",
		"modified_gravelly_mountains" => "windswept_hills",
		"dappled_forest" => "forest",
	];

	private const VEGETAL_DECORATION_STEP = 9;

	/** @var array<string, PlacedFeature|false> */
	private array $placedFeatures = [];

	/** @var array<string, FeatureSelector|false> */
	private array $selectors = [];

	/** @var array<int, list<PlacedFeature>> */
	private array $biomeFeatures = [];

	/** @var array<int, array<string, true>> */
	private array $biomeFeatureSets = [];

	public function __construct(public readonly string $root){}

	/** Set once per thread; statics are thread-local under ZTS. */
	public static function setDirectory(?string $directory) : void{
		if($directory !== self::$directory){
			self::$directory = $directory;
			self::$instance = null;
		}
	}

	public static function get() : ?self{
		if(self::$instance === null && self::$directory !== null && is_dir(self::$directory)){
			self::$instance = new self(self::$directory);
		}
		return self::$instance;
	}

	public function placedFeature(string $name) : ?PlacedFeature{
		$clean = self::stripNamespace($name);
		if(!isset($this->placedFeatures[$clean])){
			$this->placedFeatures[$clean] = false;
			if(preg_match('/^[a-z0-9_]+$/D', $clean) === 1){
				$path = "$this->root/placed_feature/$clean.json";
				$data = self::readJson($path);
				if($data !== null){
					$this->placedFeatures[$clean] = PlacedFeature::parse($clean, $data) ?? false;
				}
			}
		}
		return $this->placedFeatures[$clean] ?: null;
	}

	/** @return list<PlacedFeature> */
	public function biomeVegetalFeatures(int $javaBiomeId) : array{
		if(!isset($this->biomeFeatures[$javaBiomeId])){
			$list = [];
			$set = [];
			$data = $this->readBiomeJson($javaBiomeId);
			$steps = $data["features"] ?? null;
			$stepList = is_array($steps) ? ($steps[self::VEGETAL_DECORATION_STEP] ?? null) : null;
			if(is_array($stepList)){
				foreach($stepList as $entry){
					if(!is_string($entry)){
						continue;
					}
					$pf = $this->placedFeature($entry);
					if($pf !== null){
						$list[] = $pf;
						$set[$pf->id] = true;
					}
				}
			}
			$this->biomeFeatures[$javaBiomeId] = $list;
			$this->biomeFeatureSets[$javaBiomeId] = $set;
		}
		return $this->biomeFeatures[$javaBiomeId];
	}

	public function biomeHasPlacedFeature(int $javaBiomeId, string $placedFeatureId) : bool{
		if(!isset($this->biomeFeatureSets[$javaBiomeId])){
			$this->biomeVegetalFeatures($javaBiomeId);
		}
		return isset($this->biomeFeatureSets[$javaBiomeId][self::stripNamespace($placedFeatureId)]);
	}

	public function selector(string $configuredFeatureName) : ?FeatureSelector{
		$clean = self::stripNamespace($configuredFeatureName);
		if(!isset($this->selectors[$clean])){
			$this->selectors[$clean] = false;
			if(preg_match('/^[a-z0-9_]+$/D', $clean) === 1){
				$data = self::readJson("$this->root/configured_feature/$clean.json");
				if($data !== null){
					$this->selectors[$clean] = $this->parseSelector($clean, $data) ?? false;
				}
			}
		}
		return $this->selectors[$clean] ?: null;
	}

	/** @param array<string, mixed> $data */
	private function parseSelector(string $id, array $data) : ?FeatureSelector{
		$typeRaw = $data["type"] ?? null;
		if(!is_string($typeRaw)){
			return null;
		}
		$type = self::stripNamespace($typeRaw);
		if($type === "tree" || $type === "huge_red_mushroom" || $type === "huge_brown_mushroom"){
			return new FeatureSelector($id, "direct", [], $id);
		}
		$config = $data["config"] ?? null;
		if(!is_array($config)){
			return null;
		}
		if($type === "random_selector"){
			$default = $this->resolvePlacedTarget($config["default"] ?? null);
			if($default === null){
				return null;
			}
			$entries = [];
			$rawList = $config["features"] ?? [];
			if(is_array($rawList)){
				foreach($rawList as $item){
					if(!is_array($item)){
						continue;
					}
					$target = $this->resolvePlacedTarget($item["feature"] ?? null);
					$chance = $item["chance"] ?? null;
					if($target !== null && (is_float($chance) || is_int($chance))){
						$entries[] = ["chance" => (float) $chance, "feature" => $target];
					}
				}
			}
			return new FeatureSelector($id, "random_selector", $entries, $default);
		}
		if($type === "random_boolean_selector"){
			$falseTarget = $this->resolvePlacedTarget($config["feature_false"] ?? null);
			$trueTarget = $this->resolvePlacedTarget($config["feature_true"] ?? null);
			if($falseTarget === null || $trueTarget === null){
				return null;
			}
			return new FeatureSelector($id, "random_boolean_selector", [], $falseTarget, $trueTarget);
		}
		return null;
	}

	private function resolvePlacedTarget(mixed $ref) : ?string{
		if(is_string($ref)){
			$clean = self::stripNamespace($ref);
			$pf = $this->placedFeature($clean);
			return $pf !== null ? $pf->feature : $clean;
		}
		if(is_array($ref) && isset($ref["feature"])){
			return $this->resolvePlacedTarget($ref["feature"]);
		}
		return null;
	}

	/** @return array<string, mixed>|null */
	private function readBiomeJson(int $javaBiomeId) : ?array{
		$name = BiomeCatalog::nameForId($javaBiomeId);
		if($name === null){
			return null;
		}
		if(preg_match('/^[a-z0-9_]+$/D', $name) === 1){
			$data = self::readJson("$this->root/biome/$name.json");
			if($data !== null){
				return $data;
			}
		}
		$fallback = self::BIOME_FALLBACK[$name] ?? null;
		if($fallback !== null && preg_match('/^[a-z0-9_]+$/D', $fallback) === 1){
			return self::readJson("$this->root/biome/$fallback.json");
		}
		return null;
	}

	/** @return array<string, mixed>|null */
	private static function readJson(string $path) : ?array{
		if(!is_file($path)){
			return null;
		}
		$raw = @file_get_contents($path);
		if($raw === false || $raw === ""){
			return null;
		}
		$decoded = json_decode($raw, true);
		if(!is_array($decoded)){
			return null;
		}
		/** @var array<string, mixed> $decoded */
		return $decoded;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
