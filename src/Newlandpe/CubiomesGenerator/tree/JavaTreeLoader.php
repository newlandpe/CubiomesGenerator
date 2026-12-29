<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use function basename;
use function file_get_contents;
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
 * Parses vanilla Java Edition worldgen/configured_feature JSON files of type
 * minecraft:tree and resolves block state providers to PocketMine state IDs.
 */
final class JavaTreeLoader{

	/** @var array<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST, int>|null */
	private static ?array $vineStates = null;

	/** @var array<int, array<int, int>> */
	private static array $cocoaStates = [];

	public static function loadFile(string $path, ?string $id = null) : ?TreeFeature{
		$raw = @file_get_contents($path);
		if($raw === false || $raw === ""){
			return null;
		}
		return self::parse($raw, $id ?? basename($path, ".json"));
	}

	public static function parse(string $json, string $id = "") : ?TreeFeature{
		$decoded = json_decode($json, true);
		if(!is_array($decoded)){
			return null;
		}
		$type = $decoded["type"] ?? null;
		if(!is_string($type) || self::stripNamespace($type) !== "tree"){
			return null;
		}
		$config = $decoded["config"] ?? null;
		if(!is_array($config)){
			return null;
		}

		$trunkPlacer = $config["trunk_placer"] ?? null;
		$foliagePlacer = $config["foliage_placer"] ?? null;
		$trunkProvider = $config["trunk_provider"] ?? null;
		$foliageProvider = $config["foliage_provider"] ?? null;
		if(!is_array($trunkPlacer) || !is_array($foliagePlacer) || !is_array($trunkProvider) || !is_array($foliageProvider)){
			return null;
		}
		$trunkTypeRaw = $trunkPlacer["type"] ?? null;
		$foliageTypeRaw = $foliagePlacer["type"] ?? null;
		if(!is_string($trunkTypeRaw) || !is_string($foliageTypeRaw)){
			return null;
		}

		$trunkStates = self::resolveTrunkStates($trunkProvider);
		if($trunkStates === null){
			return null;
		}
		$foliageStates = self::resolveWeightedStates($foliageProvider);
		if($foliageStates === []){
			return null;
		}

		$dirtProvider = $config["dirt_provider"] ?? null;
		$dirtState = is_array($dirtProvider) ? self::resolveSingleState($dirtProvider) : null;
		$forceDirt = isset($config["force_dirt"]) && is_bool($config["force_dirt"]) && $config["force_dirt"];

		$rootType = null;
		$rootConfig = null;
		$rootState = null;
		$muddyRootState = null;
		$aboveRootState = null;
		$rootPlacer = $config["root_placer"] ?? null;
		if(is_array($rootPlacer) && isset($rootPlacer["type"]) && is_string($rootPlacer["type"])){
			$rootType = self::stripNamespace($rootPlacer["type"]);
			/** @var array<string, mixed> $rootPlacer */
			$rootConfig = $rootPlacer;
			if(isset($rootPlacer["root_provider"]) && is_array($rootPlacer["root_provider"])){
				$rootState = self::resolveSingleState($rootPlacer["root_provider"]);
			}
			$mrp = $rootPlacer["mangrove_root_placement"] ?? null;
			if(is_array($mrp) && isset($mrp["muddy_roots_provider"]) && is_array($mrp["muddy_roots_provider"])){
				$muddyRootState = self::resolveSingleState($mrp["muddy_roots_provider"]);
			}
			$arp = $rootPlacer["above_root_placement"] ?? null;
			if(is_array($arp) && isset($arp["above_root_provider"]) && is_array($arp["above_root_provider"])){
				$aboveRootState = self::resolveSingleState($arp["above_root_provider"]);
			}
		}

		$decorators = [];
		$rawDecorators = $config["decorators"] ?? [];
		if(is_array($rawDecorators)){
			foreach($rawDecorators as $dec){
				if(!is_array($dec) || !isset($dec["type"]) || !is_string($dec["type"])){
					continue;
				}
				$decType = self::stripNamespace($dec["type"]);
				match($decType){
					"alter_ground" => (static function() use (&$decorators, $dec) : void{
						if(isset($dec["provider"]) && is_array($dec["provider"])){
							$sid = self::resolveSingleState($dec["provider"]);
							if($sid !== null){
								$decorators[] = ["type" => "alter_ground", "stateId" => $sid];
							}
						}
					})(),
					"trunk_vine" => $decorators[] = ["type" => "trunk_vine"],
					"leave_vine" => $decorators[] = [
						"type" => "leave_vine",
						"probability" => self::toFloat($dec["probability"] ?? 0.25, 0.25),
					],
					"cocoa" => $decorators[] = [
						"type" => "cocoa",
						"probability" => self::toFloat($dec["probability"] ?? 0.2, 0.2),
					],
					"attached_to_leaves" => (static function() use (&$decorators, $dec) : void{
						if(isset($dec["block_provider"]) && is_array($dec["block_provider"])){
							$sid = self::resolveSingleState($dec["block_provider"]);
							if($sid !== null){
								$decorators[] = [
									"type" => "attached_to_leaves",
									"stateId" => $sid,
									"probability" => self::toFloat($dec["probability"] ?? 0.14, 0.14),
								];
							}
						}
					})(),
					default => null,
				};
			}
		}

		$minLowerRadius = 0;
		$minUpperRadius = 1;
		$minSize = $config["minimum_size"] ?? null;
		if(is_array($minSize) && isset($minSize["type"]) && is_string($minSize["type"])){
			$msType = self::stripNamespace($minSize["type"]);
			if($msType === "two_layers_feature_size"){
				$minLowerRadius = max(0, (int) ($minSize["lower_size"] ?? 0));
				$minUpperRadius = max($minLowerRadius, (int) ($minSize["upper_size"] ?? 1));
			}elseif($msType === "three_layers_feature_size"){
				$minLowerRadius = max(0, (int) ($minSize["lower_size"] ?? 0));
				$minUpperRadius = max(
					$minLowerRadius,
					(int) ($minSize["middle_size"] ?? 0),
					(int) ($minSize["upper_size"] ?? 1)
				);
			}
		}

		$cleanId = self::stripNamespace($id);
		/** @var array<string, mixed> $trunkPlacer */
		/** @var array<string, mixed> $foliagePlacer */
		return new TreeFeature(
			$cleanId,
			self::stripNamespace($trunkTypeRaw),
			$trunkPlacer,
			$trunkStates,
			self::stripNamespace($foliageTypeRaw),
			$foliagePlacer,
			$foliageStates,
			$dirtState,
			$forceDirt,
			$rootType,
			$rootConfig,
			$rootState,
			$muddyRootState,
			$aboveRootState,
			$decorators,
			$rootType !== null || $cleanId === "swamp_oak",
			$minLowerRadius,
			$minUpperRadius
		);
	}

	/** @return array<Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST, int> */
	public static function vineStates() : array{
		if(self::$vineStates === null){
			self::$vineStates = [
				Facing::NORTH => VanillaBlocks::VINES()->setFace(Facing::NORTH, true)->getStateId(),
				Facing::EAST => VanillaBlocks::VINES()->setFace(Facing::EAST, true)->getStateId(),
				Facing::SOUTH => VanillaBlocks::VINES()->setFace(Facing::SOUTH, true)->getStateId(),
				Facing::WEST => VanillaBlocks::VINES()->setFace(Facing::WEST, true)->getStateId(),
			];
		}
		return self::$vineStates;
	}

	/** @param Facing::NORTH|Facing::EAST|Facing::SOUTH|Facing::WEST $facing */
	public static function cocoaState(int $facing, int $age) : int{
		$age = max(0, $age > 2 ? 2 : $age);
		return self::$cocoaStates[$facing][$age] ??= VanillaBlocks::COCOA_POD()
			->setFacing($facing)
			->setAge($age)
			->getStateId();
	}

	/**
	 * @param array<mixed> $provider
	 * @return array{y: int, x: int, z: int}|null
	 */
	private static function resolveTrunkStates(array $provider) : ?array{
		$stateSpec = self::extractFirstState($provider);
		if($stateSpec === null){
			return null;
		}
		$name = $stateSpec["Name"] ?? null;
		if(!is_string($name) || $name === ""){
			return null;
		}
		$props = self::stringProps($stateSpec["Properties"] ?? null);
		$base = JavaBlockTranslator::translate($name, $props);
		if($base === null){
			return null;
		}
		$baseId = $base->getStateId();
		$yProps = $props;
		$yProps["axis"] = "y";
		$xProps = $props;
		$xProps["axis"] = "x";
		$zProps = $props;
		$zProps["axis"] = "z";
		return [
			"y" => JavaBlockTranslator::translate($name, $yProps)?->getStateId() ?? $baseId,
			"x" => JavaBlockTranslator::translate($name, $xProps)?->getStateId() ?? $baseId,
			"z" => JavaBlockTranslator::translate($name, $zProps)?->getStateId() ?? $baseId,
		];
	}

	/**
	 * @param array<mixed> $provider
	 * @return list<array{stateId: int, weight: int}>
	 */
	private static function resolveWeightedStates(array $provider) : array{
		$type = isset($provider["type"]) && is_string($provider["type"]) ? self::stripNamespace($provider["type"]) : "";
		if($type === "weighted_state_provider"){
			$out = [];
			$entries = $provider["entries"] ?? [];
			if(is_array($entries)){
				foreach($entries as $entry){
					if(!is_array($entry) || !isset($entry["data"]) || !is_array($entry["data"])){
						continue;
					}
					$sid = self::translateStateArray($entry["data"]);
					if($sid !== null){
						$weight = isset($entry["weight"]) && is_int($entry["weight"]) ? max(1, $entry["weight"]) : 1;
						$out[] = ["stateId" => $sid, "weight" => $weight];
					}
				}
			}
			return $out;
		}
		$sid = self::resolveSingleState($provider);
		return $sid !== null ? [["stateId" => $sid, "weight" => 1]] : [];
	}

	/** @param array<mixed> $provider */
	private static function resolveSingleState(array $provider) : ?int{
		$spec = self::extractFirstState($provider);
		return $spec !== null ? self::translateStateArray($spec) : null;
	}

	/**
	 * @param array<mixed> $provider
	 * @return array<string, mixed>|null
	 */
	private static function extractFirstState(array $provider) : ?array{
		$type = isset($provider["type"]) && is_string($provider["type"]) ? self::stripNamespace($provider["type"]) : "";
		if($type === "randomized_int_state_provider" && isset($provider["source"]) && is_array($provider["source"])){
			return self::extractFirstState($provider["source"]);
		}
		if($type === "weighted_state_provider" && isset($provider["entries"]) && is_array($provider["entries"])){
			foreach($provider["entries"] as $entry){
				if(is_array($entry) && isset($entry["data"]) && is_array($entry["data"])){
					/** @var array<string, mixed> $data */
					$data = $entry["data"];
					return $data;
				}
			}
			return null;
		}
		if(isset($provider["state"]) && is_array($provider["state"])){
			/** @var array<string, mixed> $state */
			$state = $provider["state"];
			return $state;
		}
		return null;
	}

	/** @param array<mixed> $spec */
	private static function translateStateArray(array $spec) : ?int{
		$name = $spec["Name"] ?? null;
		if(!is_string($name) || $name === ""){
			return null;
		}
		return JavaBlockTranslator::translate($name, self::stringProps($spec["Properties"] ?? null))?->getStateId();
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
		if(is_float($value) || is_int($value)){
			return (float) $value;
		}
		return $default;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
