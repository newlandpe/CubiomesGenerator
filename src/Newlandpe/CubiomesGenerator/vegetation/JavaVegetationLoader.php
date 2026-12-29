<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\vegetation;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Cactus;
use pocketmine\block\DeadBush;
use pocketmine\block\DoublePlant;
use pocketmine\block\WaterLily;
use function basename;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function max;
use function str_starts_with;
use function substr;

/**
 * Parses vanilla Java Edition worldgen/configured_feature JSON files for
 * vegetation (flowers, grasses, tall plants, bamboo, mushrooms, huge fungi,
 * Nether forest flora, and chorus plants).
 */
final class JavaVegetationLoader{

	public static function loadFile(string $path, ?string $id = null) : ?VegetationFeature{
		$raw = @file_get_contents($path);
		if($raw === false || $raw === ""){
			return null;
		}
		return self::parse($raw, $id ?? basename($path, ".json"));
	}

	public static function parse(string $json, string $id = "") : ?VegetationFeature{
		$decoded = json_decode($json, true);
		if(!is_array($decoded)){
			return null;
		}
		$typeRaw = $decoded["type"] ?? null;
		if(!is_string($typeRaw)){
			return null;
		}
		$type = self::stripNamespace($typeRaw);
		$config = $decoded["config"] ?? [];
		if(!is_array($config)){
			$config = [];
		}
		$cleanId = self::stripNamespace($id);

		return match($type){
			"flower", "no_bonemeal_flower", "random_patch" => self::parsePatch($cleanId, $config),
			"simple_random_selector" => self::parseSelector($cleanId, $config),
			"bamboo" => new VegetationFeature($cleanId, "bamboo", [
				"podzolChance" => self::toFloat($config["probability"] ?? 0.0, 0.0),
			]),
			"huge_brown_mushroom", "huge_red_mushroom" => self::parseHugeMushroom($cleanId, $type === "huge_red_mushroom", $config),
			"huge_fungus" => self::parseHugeFungus($cleanId, $config),
			"nether_forest_vegetation" => self::parseNetherVegetation($cleanId, $config),
			"chorus_plant" => new VegetationFeature($cleanId, "chorus_plant", []),
			default => null,
		};
	}

	/** @param array<mixed> $config */
	private static function parseSelector(string $id, array $config) : ?VegetationFeature{
		$features = $config["features"] ?? null;
		if(!is_array($features)){
			return null;
		}
		$patches = [];
		foreach($features as $entry){
			if(!is_array($entry) || !isset($entry["feature"]) || !is_array($entry["feature"])){
				continue;
			}
			$sub = $entry["feature"];
			$subType = isset($sub["type"]) && is_string($sub["type"]) ? self::stripNamespace($sub["type"]) : "";
			$subCfg = isset($sub["config"]) && is_array($sub["config"]) ? $sub["config"] : [];
			if($subType === "random_patch" || $subType === "flower" || $subType === "no_bonemeal_flower"){
				$parsed = self::parsePatchConfig($subCfg);
				if($parsed !== null){
					$patches[] = $parsed;
				}
			}
		}
		if($patches === []){
			return null;
		}
		return new VegetationFeature($id, "patch", [
			"provider" => ["kind" => "selector", "patches" => $patches],
		]);
	}

	/** @param array<mixed> $config */
	private static function parsePatch(string $id, array $config) : ?VegetationFeature{
		$parsed = self::parsePatchConfig($config);
		return $parsed !== null ? new VegetationFeature($id, "patch", $parsed) : null;
	}

	/**
	 * @param array<mixed> $config
	 * @return array<string, mixed>|null
	 */
	private static function parsePatchConfig(array $config) : ?array{
		$tries = isset($config["tries"]) && is_int($config["tries"]) ? max(1, $config["tries"]) : 32;
		$xzSpread = isset($config["xz_spread"]) && is_int($config["xz_spread"]) ? max(0, $config["xz_spread"]) : 7;
		$ySpread = isset($config["y_spread"]) && is_int($config["y_spread"]) ? max(0, $config["y_spread"]) : 3;

		$outer = $config["feature"] ?? null;
		if(!is_array($outer)){
			return null;
		}
		$inner = $outer["feature"] ?? null;
		if(!is_array($inner) || !isset($inner["type"]) || !is_string($inner["type"])){
			return null;
		}
		$innerType = self::stripNamespace($inner["type"]);
		$innerCfg = isset($inner["config"]) && is_array($inner["config"]) ? $inner["config"] : [];
		$placementList = isset($outer["placement"]) && is_array($outer["placement"]) ? $outer["placement"] : [];

		$placementKind = "ground";
		$avoidPodzol = false;
		self::inspectPlacement($placementList, $placementKind, $avoidPodzol);

		$provider = null;
		$sampleBlock = null;
		if($innerType === "simple_block"){
			$toPlace = $innerCfg["to_place"] ?? null;
			if(is_array($toPlace)){
				$provider = self::parseProvider($toPlace, $sampleBlock);
			}
		}elseif($innerType === "block_column"){
			$layers = $innerCfg["layers"] ?? null;
			if(is_array($layers) && isset($layers[0]) && is_array($layers[0])){
				$layer = $layers[0];
				$layerProvider = $layer["provider"] ?? null;
				if(is_array($layerProvider)){
					$entry = self::resolveFirstEntry($layerProvider, $sampleBlock);
					if($entry !== null){
						$minH = 1;
						$maxH = 3;
						$hSpec = $layer["height"] ?? null;
						if(is_int($hSpec)){
							$minH = $maxH = max(1, $hSpec);
						}elseif(is_array($hSpec)){
							$minH = isset($hSpec["min_inclusive"]) && is_int($hSpec["min_inclusive"]) ? max(1, $hSpec["min_inclusive"]) : 1;
							$maxH = isset($hSpec["max_inclusive"]) && is_int($hSpec["max_inclusive"]) ? max($minH, $hSpec["max_inclusive"]) : $minH;
						}
						$provider = [
							"kind" => "column",
							"entry" => $entry,
							"minHeight" => $minH,
							"maxHeight" => $maxH,
						];
					}
				}
			}
		}

		if($provider === null){
			return null;
		}

		if($placementKind === "ground" && $sampleBlock !== null){
			if($sampleBlock instanceof WaterLily){
				$placementKind = "water_surface";
			}elseif($sampleBlock instanceof Cactus){
				$placementKind = "sand";
			}elseif($sampleBlock instanceof DeadBush){
				$placementKind = "dead_bush";
			}elseif($sampleBlock->getTypeId() === BlockTypeIds::RED_MUSHROOM || $sampleBlock->getTypeId() === BlockTypeIds::BROWN_MUSHROOM){
				$placementKind = "mushroom";
			}
		}

		return [
			"tries" => $tries,
			"xzSpread" => $xzSpread,
			"ySpread" => $ySpread,
			"placementKind" => $placementKind,
			"avoidPodzol" => $avoidPodzol,
			"provider" => $provider,
		];
	}

	/** @param array<mixed> $node */
	private static function inspectPlacement(array $node, string &$placementKind, bool &$avoidPodzol) : void{
		$type = isset($node["type"]) && is_string($node["type"]) ? self::stripNamespace($node["type"]) : "";
		if($type === "matching_fluids"){
			$fluids = $node["fluids"] ?? null;
			if($fluids === "minecraft:water" || (is_array($fluids) && in_array("minecraft:water", $fluids, true))){
				$placementKind = "water_edge";
			}
			return;
		}
		if($type === "not" && isset($node["predicate"]) && is_array($node["predicate"])){
			$sub = $node["predicate"];
			if(($sub["blocks"] ?? null) === "minecraft:podzol"){
				$avoidPodzol = true;
			}
			return;
		}
		if($type === "matching_blocks" && isset($node["offset"]) && $node["offset"] === [0, -1, 0]){
			$blocks = $node["blocks"] ?? null;
			if($blocks === "minecraft:grass_block" || (is_array($blocks) && $blocks === ["minecraft:grass_block"])){
				if($placementKind === "ground"){
					$placementKind = "grass_only";
				}
			}
			return;
		}
		foreach($node as $v){
			if(is_array($v)){
				self::inspectPlacement($v, $placementKind, $avoidPodzol);
			}
		}
	}

	/**
	 * @param array<mixed> $provider
	 * @return array<string, mixed>|null
	 */
	private static function parseProvider(array $provider, ?Block &$sampleBlock) : ?array{
		$type = isset($provider["type"]) && is_string($provider["type"]) ? self::stripNamespace($provider["type"]) : "";
		return match($type){
			"simple_state_provider" => (static function() use ($provider, &$sampleBlock) : ?array{
				$state = $provider["state"] ?? null;
				if(!is_array($state)){
					return null;
				}
				$entry = self::resolveEntry($state, $sampleBlock);
				return $entry !== null ? ["kind" => "simple", "entry" => $entry] : null;
			})(),
			"weighted_state_provider" => (static function() use ($provider, &$sampleBlock) : ?array{
				$entries = self::resolveWeightedEntries($provider["entries"] ?? [], $sampleBlock);
				return $entries !== [] ? ["kind" => "weighted", "entries" => $entries] : null;
			})(),
			"noise_provider" => (static function() use ($provider, &$sampleBlock) : ?array{
				$entries = self::resolveStateList($provider["states"] ?? [], $sampleBlock);
				if($entries === []){
					return null;
				}
				return [
					"kind" => "noise",
					"seed" => isset($provider["seed"]) && is_int($provider["seed"]) ? $provider["seed"] : 2345,
					"scale" => self::toFloat($provider["scale"] ?? 0.020833334, 0.020833334),
					"entries" => $entries,
				];
			})(),
			"dual_noise_provider" => (static function() use ($provider, &$sampleBlock) : ?array{
				$entries = self::resolveStateList($provider["states"] ?? [], $sampleBlock);
				if($entries === []){
					return null;
				}
				return [
					"kind" => "dual_noise",
					"seed" => isset($provider["seed"]) && is_int($provider["seed"]) ? $provider["seed"] : 2345,
					"scale" => self::toFloat($provider["scale"] ?? 0.05, 0.05),
					"entries" => $entries,
				];
			})(),
			"noise_threshold_provider" => (static function() use ($provider, &$sampleBlock) : ?array{
				$defaultState = $provider["default_state"] ?? null;
				$defaultEntry = is_array($defaultState) ? self::resolveEntry($defaultState, $sampleBlock) : null;
				$low = self::resolveStateList($provider["low_states"] ?? [], $sampleBlock);
				$high = self::resolveStateList($provider["high_states"] ?? [], $sampleBlock);
				if($defaultEntry === null || $low === [] || $high === []){
					return null;
				}
				return [
					"kind" => "noise_threshold",
					"seed" => isset($provider["seed"]) && is_int($provider["seed"]) ? $provider["seed"] : 2345,
					"scale" => self::toFloat($provider["scale"] ?? 0.005, 0.005),
					"threshold" => self::toFloat($provider["threshold"] ?? -0.8, -0.8),
					"highChance" => self::toFloat($provider["high_chance"] ?? 0.33333334, 0.33333334),
					"default" => $defaultEntry,
					"low" => $low,
					"high" => $high,
				];
			})(),
			default => null,
		};
	}

	/** @param array<mixed> $config */
	private static function parseHugeMushroom(string $id, bool $isRed, array $config) : ?VegetationFeature{
		$capProv = $config["cap_provider"] ?? null;
		$stemProv = $config["stem_provider"] ?? null;
		if(!is_array($capProv) || !is_array($stemProv)){
			return null;
		}
		$unused = null;
		$cap = self::resolveFirstEntry($capProv, $unused);
		$stem = self::resolveFirstEntry($stemProv, $unused);
		if($cap === null || $stem === null){
			return null;
		}
		return new VegetationFeature($id, "huge_mushroom", [
			"isRed" => $isRed,
			"capStateId" => $cap["stateId"],
			"stemStateId" => $stem["stateId"],
			"radius" => isset($config["foliage_radius"]) && is_int($config["foliage_radius"]) ? max(1, $config["foliage_radius"]) : ($isRed ? 2 : 3),
		]);
	}

	/** @param array<mixed> $config */
	private static function parseHugeFungus(string $id, array $config) : ?VegetationFeature{
		$unused = null;
		$stem = isset($config["stem_state"]) && is_array($config["stem_state"]) ? self::resolveEntry($config["stem_state"], $unused) : null;
		$hat = isset($config["hat_state"]) && is_array($config["hat_state"]) ? self::resolveEntry($config["hat_state"], $unused) : null;
		$decor = isset($config["decor_state"]) && is_array($config["decor_state"]) ? self::resolveEntry($config["decor_state"], $unused) : null;
		$base = isset($config["valid_base_block"]) && is_array($config["valid_base_block"]) ? self::resolveEntry($config["valid_base_block"], $unused) : null;
		if($stem === null || $hat === null || $base === null){
			return null;
		}
		return new VegetationFeature($id, "huge_fungus", [
			"stemStateId" => $stem["stateId"],
			"hatStateId" => $hat["stateId"],
			"decorStateId" => $decor["stateId"] ?? null,
			"baseStateId" => $base["stateId"],
		]);
	}

	/** @param array<mixed> $config */
	private static function parseNetherVegetation(string $id, array $config) : ?VegetationFeature{
		$prov = $config["state_provider"] ?? null;
		if(!is_array($prov)){
			return null;
		}
		$unused = null;
		$parsed = self::parseProvider($prov, $unused);
		if($parsed === null){
			return null;
		}
		return new VegetationFeature($id, "nether_vegetation", [
			"spreadWidth" => isset($config["spread_width"]) && is_int($config["spread_width"]) ? max(1, $config["spread_width"]) : 8,
			"spreadHeight" => isset($config["spread_height"]) && is_int($config["spread_height"]) ? max(1, $config["spread_height"]) : 4,
			"provider" => $parsed,
		]);
	}

	/**
	 * @param array<mixed> $provider
	 * @return array{stateId: int, topStateId: ?int}|null
	 */
	private static function resolveFirstEntry(array $provider, ?Block &$sampleBlock) : ?array{
		if(isset($provider["state"]) && is_array($provider["state"])){
			return self::resolveEntry($provider["state"], $sampleBlock);
		}
		if(isset($provider["entries"]) && is_array($provider["entries"])){
			foreach($provider["entries"] as $entry){
				if(is_array($entry) && isset($entry["data"]) && is_array($entry["data"])){
					return self::resolveEntry($entry["data"], $sampleBlock);
				}
			}
		}
		return null;
	}

	/**
	 * @param mixed $rawEntries
	 * @return list<array{stateId: int, topStateId: ?int, weight: int}>
	 */
	private static function resolveWeightedEntries(mixed $rawEntries, ?Block &$sampleBlock) : array{
		if(!is_array($rawEntries)){
			return [];
		}
		$out = [];
		foreach($rawEntries as $item){
			if(!is_array($item) || !isset($item["data"]) || !is_array($item["data"])){
				continue;
			}
			$entry = self::resolveEntry($item["data"], $sampleBlock);
			if($entry !== null){
				$weight = isset($item["weight"]) && is_int($item["weight"]) ? max(1, $item["weight"]) : 1;
				$out[] = [
					"stateId" => $entry["stateId"],
					"topStateId" => $entry["topStateId"],
					"weight" => $weight,
				];
			}
		}
		return $out;
	}

	/**
	 * @param mixed $rawStates
	 * @return list<array{stateId: int, topStateId: ?int}>
	 */
	private static function resolveStateList(mixed $rawStates, ?Block &$sampleBlock) : array{
		if(!is_array($rawStates)){
			return [];
		}
		$out = [];
		foreach($rawStates as $spec){
			if(is_array($spec)){
				$entry = self::resolveEntry($spec, $sampleBlock);
				if($entry !== null){
					$out[] = $entry;
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $spec
	 * @return array{stateId: int, topStateId: ?int}|null
	 */
	private static function resolveEntry(array $spec, ?Block &$sampleBlock) : ?array{
		$name = $spec["Name"] ?? null;
		if(!is_string($name) || $name === ""){
			return null;
		}
		$block = JavaBlockTranslator::translate($name, self::stringProps($spec["Properties"] ?? null));
		if($block === null){
			return null;
		}
		$sampleBlock ??= $block;
		$topStateId = null;
		if($block instanceof DoublePlant){
			$block = clone $block;
			$block->setTop(false);
			$top = clone $block;
			$top->setTop(true);
			$topStateId = $top->getStateId();
		}
		return [
			"stateId" => $block->getStateId(),
			"topStateId" => $topStateId,
		];
	}

	/** @return array<string, string> */
	private static function stringProps(mixed $raw) : array{
		if(!is_array($raw)){
			return [];
		}
		$out = [];
		foreach($raw as $k => $v){
			if(is_string($k) && (is_string($v) || is_int($v) || is_bool($v))){
				$out[$k] = is_bool($v) ? ($v ? "true" : "false") : (string) $v;
			}
		}
		return $out;
	}

	private static function toFloat(mixed $value, float $default) : float{
		return (is_float($value) || is_int($value)) ? (float) $value : $default;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
