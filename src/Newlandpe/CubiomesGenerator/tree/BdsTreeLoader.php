<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use function file_get_contents;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function max;
use function str_contains;
use function strlen;

/**
 * Parses Bedrock Dedicated Server minecraft:tree_feature JSON files (including
 * stripping //-style line comments outside strings).
 */
final class BdsTreeLoader{

	private const TRUNK_TYPES = [
		"trunk",
		"fancy_trunk",
		"acacia_trunk",
		"mega_trunk",
		"cherry_trunk",
		"mangrove_trunk",
		"fallen_trunk",
		"poplar_trunk",
	];

	private const CANOPY_TYPES = [
		"canopy",
		"fancy_canopy",
		"spruce_canopy",
		"pine_canopy",
		"mega_canopy",
		"mega_pine_canopy",
		"acacia_canopy",
		"roofed_canopy",
		"cherry_canopy",
		"mangrove_canopy",
		"random_spread_canopy",
		"poplar_canopy",
	];

	public static function loadFile(string $path) : ?TreeFeature{
		$raw = @file_get_contents($path);
		if($raw === false || $raw === ""){
			return null;
		}
		return self::parse($raw);
	}

	public static function parse(string $json) : ?TreeFeature{
		$decoded = json_decode(self::stripJsonComments($json), true);
		if(!is_array($decoded) || !isset($decoded["minecraft:tree_feature"]) || !is_array($decoded["minecraft:tree_feature"])){
			return null;
		}
		$tree = $decoded["minecraft:tree_feature"];
		$id = $tree["description"]["identifier"] ?? null;
		if(!is_string($id) || $id === ""){
			return null;
		}

		$trunkType = null;
		$trunkConfig = [];
		foreach(self::TRUNK_TYPES as $type){
			if(isset($tree[$type]) && is_array($tree[$type])){
				$trunkType = $type;
				$trunkConfig = $tree[$type];
				break;
			}
		}
		if($trunkType === null || !isset($trunkConfig["trunk_block"])){
			return null;
		}
		$trunkSpec = $trunkConfig["trunk_block"];
		if(!is_string($trunkSpec) && !is_array($trunkSpec)){
			return null;
		}
		$trunkStates = BdsBlockResolver::resolveAxisVariants($trunkSpec);
		if($trunkStates === null){
			return null;
		}

		$canopyType = null;
		$canopyConfig = [];
		foreach(self::CANOPY_TYPES as $type){
			if(isset($tree[$type]) && is_array($tree[$type])){
				$canopyType = $type;
				$canopyConfig = $tree[$type];
				break;
			}
		}
		$leafStates = $canopyType !== null ? self::resolveLeafStates($canopyConfig) : [];
		if($canopyType !== null && $leafStates === []){
			return null;
		}

		// Optional branch canopy inside trunk.branches.branch_canopy
		$branchCanopyType = null;
		$branchCanopyConfig = null;
		$branchLeafStates = [];
		$branchCanopy = $trunkConfig["branches"]["branch_canopy"] ?? null;
		if(is_array($branchCanopy)){
			foreach(self::CANOPY_TYPES as $type){
				if(isset($branchCanopy[$type]) && is_array($branchCanopy[$type])){
					$branchCanopyType = $type;
					$branchCanopyConfig = $branchCanopy[$type];
					$branchLeafStates = self::resolveLeafStates($branchCanopyConfig);
					break;
				}
			}
		}

		// Base block under trunk (dirt, podzol, dirt_with_roots)
		$baseState = null;
		$baseBlock = $tree["base_block"] ?? null;
		if(is_string($baseBlock) || (is_array($baseBlock) && isset($baseBlock["name"]))){
			$baseState = BdsBlockResolver::resolveStateId($baseBlock);
		}elseif(is_array($baseBlock) && isset($baseBlock[0])){
			$baseState = BdsBlockResolver::resolveStateId($baseBlock[0]);
		}

		// Mangrove roots
		$rootsConfig = isset($tree["mangrove_roots"]) && is_array($tree["mangrove_roots"]) ? $tree["mangrove_roots"] : null;
		$rootState = $rootsConfig !== null ? BdsBlockResolver::resolveStateId($rootsConfig["root_block"] ?? null) : null;
		$muddyRootState = $rootsConfig !== null ? BdsBlockResolver::resolveStateId($rootsConfig["muddy_root_block"] ?? null) : null;
		$mudState = $rootsConfig !== null ? BdsBlockResolver::resolveStateId($rootsConfig["mud_block"] ?? null) : null;
		$aboveRootState = $rootsConfig !== null ? BdsBlockResolver::resolveStateId($rootsConfig["above_root"]["above_root_block"] ?? null) : null;

		$baseClusterConfig = isset($tree["base_cluster"]) && is_array($tree["base_cluster"]) ? $tree["base_cluster"] : null;

		$trunkDecorState = BdsBlockResolver::resolveStateId($trunkConfig["trunk_decoration"]["decoration_block"] ?? null);
		$canopyDecorState = BdsBlockResolver::resolveStateId($canopyConfig["canopy_decoration"]["decoration_block"] ?? null);
		$hangingBlockState = BdsBlockResolver::resolveStateId($canopyConfig["hanging_block"] ?? null);

		$allowSubmerged = isset($trunkConfig["can_be_submerged"]) || $rootsConfig !== null;
		$mayGrowOn = isset($tree["may_grow_on"]) && is_array($tree["may_grow_on"]) ? $tree["may_grow_on"] : [];
		$allowSnowSoil = false;
		$allowMudSoil = $rootsConfig !== null;
		foreach($mayGrowOn as $entry){
			if(is_string($entry)){
				if(str_contains($entry, "snow")){
					$allowSnowSoil = true;
				}
				if(str_contains($entry, "mud")){
					$allowMudSoil = true;
				}
			}
		}

		return new TreeFeature(
			$id,
			$trunkType,
			$trunkConfig,
			$trunkStates,
			$canopyType,
			$canopyConfig,
			$leafStates,
			$branchCanopyType,
			$branchCanopyConfig,
			$branchLeafStates,
			$baseState,
			$rootsConfig,
			$rootState,
			$muddyRootState,
			$mudState,
			$aboveRootState,
			$baseClusterConfig,
			$trunkDecorState,
			$canopyDecorState,
			$hangingBlockState,
			$allowSubmerged,
			$allowSnowSoil,
			$allowMudSoil
		);
	}

	/**
	 * @param array<string, mixed> $canopyConfig
	 * @return list<array{stateId: int, weight: int}>
	 */
	private static function resolveLeafStates(array $canopyConfig) : array{
		$out = [];
		if(isset($canopyConfig["leaf_block"])){
			$stateId = BdsBlockResolver::resolveStateId($canopyConfig["leaf_block"]);
			if($stateId !== null){
				$out[] = ["stateId" => $stateId, "weight" => 1];
			}
		}
		if(isset($canopyConfig["leaf_blocks"]) && is_array($canopyConfig["leaf_blocks"])){
			foreach($canopyConfig["leaf_blocks"] as $pair){
				if(!is_array($pair) || !isset($pair[0])){
					continue;
				}
				$stateId = BdsBlockResolver::resolveStateId($pair[0]);
				if($stateId !== null){
					$weight = isset($pair[1]) && is_int($pair[1]) ? max(1, $pair[1]) : 1;
					$out[] = ["stateId" => $stateId, "weight" => $weight];
				}
			}
		}
		return $out;
	}

	/** Removes // line comments while keeping string literals intact. */
	public static function stripJsonComments(string $raw) : string{
		$len = strlen($raw);
		$out = "";
		$inString = false;
		$escaped = false;
		for($i = 0; $i < $len; ++$i){
			$c = $raw[$i];
			if($inString){
				$out .= $c;
				if($escaped){
					$escaped = false;
				}elseif($c === "\\"){
					$escaped = true;
				}elseif($c === '"'){
					$inString = false;
				}
				continue;
			}
			if($c === '"'){
				$inString = true;
				$out .= $c;
			}elseif($c === "/" && $i + 1 < $len && $raw[$i + 1] === "/"){
				while($i < $len && $raw[$i] !== "\n"){
					++$i;
				}
				if($i < $len){
					$out .= "\n";
				}
			}else{
				$out .= $c;
			}
		}
		return $out;
	}
}
