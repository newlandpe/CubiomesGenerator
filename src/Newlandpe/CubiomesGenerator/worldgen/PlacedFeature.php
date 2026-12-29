<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\worldgen;

use pocketmine\utils\Random;
use function ceil;
use function cos;
use function floor;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function log;
use function max;
use function min;
use function round;
use function sqrt;
use function str_starts_with;
use function substr;

/**
 * Parsed vanilla Java Edition worldgen/placed_feature JSON containing
 * placement modifiers that control spawn count, rarity, water depth, and
 * biome filtering.
 */
final class PlacedFeature{

	/**
	 * @param list<array<string, mixed>> $modifiers
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $feature,
		public readonly array $modifiers,
		public readonly ?int $maxWaterDepth,
		public readonly bool $biomeFilter,
		public readonly bool $isLayerBased
	){}

	/** @param array<mixed> $data */
	public static function parse(string $id, array $data) : ?self{
		$featureRaw = $data["feature"] ?? null;
		if(!is_string($featureRaw) || $featureRaw === ""){
			return null;
		}
		$feature = self::stripNamespace($featureRaw);
		$modifiers = [];
		$maxWaterDepth = null;
		$biomeFilter = false;
		$isLayerBased = false;

		$placement = $data["placement"] ?? [];
		if(is_array($placement)){
			foreach($placement as $m){
				if(!is_array($m) || !isset($m["type"]) || !is_string($m["type"])){
					continue;
				}
				$type = self::stripNamespace($m["type"]);
				switch($type){
					case "rarity_filter":
						$modifiers[] = [
							"type" => "rarity_filter",
							"chance" => max(1, (int) ($m["chance"] ?? 1)),
						];
						break;
					case "count":
						$modifiers[] = [
							"type" => "count",
							"count" => $m["count"] ?? 1,
						];
						break;
					case "count_on_every_layer":
						$isLayerBased = true;
						$modifiers[] = [
							"type" => "count_on_every_layer",
							"count" => $m["count"] ?? 1,
						];
						break;
					case "noise_threshold_count":
						$modifiers[] = [
							"type" => "noise_threshold_count",
							"noiseLevel" => self::toFloat($m["noise_level"] ?? -0.8, -0.8),
							"below" => (int) ($m["below_noise"] ?? 0),
							"above" => (int) ($m["above_noise"] ?? 0),
						];
						break;
					case "noise_based_count":
						$modifiers[] = [
							"type" => "noise_based_count",
							"ratio" => (int) ($m["noise_to_count_ratio"] ?? 0),
							"factor" => max(1.0, self::toFloat($m["noise_factor"] ?? 1.0, 1.0)),
							"offset" => self::toFloat($m["noise_offset"] ?? 0.0, 0.0),
						];
						break;
					case "surface_water_depth_filter":
						$maxWaterDepth = max(0, (int) ($m["max_water_depth"] ?? 0));
						break;
					case "biome":
						$biomeFilter = true;
						break;
				}
			}
		}

		return new self(
			self::stripNamespace($id),
			$feature,
			$modifiers,
			$maxWaterDepth,
			$biomeFilter,
			$isLayerBased
		);
	}

	/** Evaluates placement count modifiers in exact vanilla JSON order. */
	public function evaluateCount(Random $rng, int $blockX, int $blockZ) : int{
		$count = 1;
		foreach($this->modifiers as $mod){
			$type = $mod["type"] ?? "";
			if($type === "rarity_filter"){
				$chance = is_int($mod["chance"] ?? null) ? max(1, $mod["chance"]) : 1;
				$passed = 0;
				for($i = 0; $i < $count; ++$i){
					if($rng->nextBoundedInt($chance) === 0){
						++$passed;
					}
				}
				$count = $passed;
			}elseif($type === "count" || $type === "count_on_every_layer"){
				$spec = $mod["count"] ?? 1;
				$next = 0;
				for($i = 0; $i < $count; ++$i){
					$next += max(0, self::evalIntProvider($spec, $rng));
				}
				$count = $next;
			}elseif($type === "noise_threshold_count"){
				$noiseLevel = is_float($mod["noiseLevel"] ?? null) ? $mod["noiseLevel"] : -0.8;
				$below = is_int($mod["below"] ?? null) ? $mod["below"] : 0;
				$above = is_int($mod["above"] ?? null) ? $mod["above"] : 0;
				$n = self::smoothNoise($blockX * 0.005, $blockZ * 0.005, 2345);
				$count *= max(0, $n < $noiseLevel ? $below : $above);
			}elseif($type === "noise_based_count"){
				$ratio = is_int($mod["ratio"] ?? null) ? $mod["ratio"] : 0;
				$factor = is_float($mod["factor"] ?? null) ? max(1.0, $mod["factor"]) : 1.0;
				$offset = is_float($mod["offset"] ?? null) ? $mod["offset"] : 0.0;
				$n = self::smoothNoise($blockX / $factor, $blockZ / $factor, 2345);
				$count *= max(0, (int) ceil(($n + $offset) * $ratio));
			}
			if($count <= 0){
				return 0;
			}
		}
		return $count;
	}

	public static function evalIntProvider(mixed $spec, Random $rng) : int{
		if(is_int($spec)){
			return $spec;
		}
		if(!is_array($spec)){
			return 0;
		}
		$type = isset($spec["type"]) && is_string($spec["type"]) ? self::stripNamespace($spec["type"]) : "";
		if($type === "constant"){
			return isset($spec["value"]) && is_int($spec["value"]) ? $spec["value"] : 0;
		}
		if($type === "weighted_list" && isset($spec["distribution"]) && is_array($spec["distribution"])){
			$total = 0;
			foreach($spec["distribution"] as $entry){
				if(is_array($entry)){
					$total += max(1, (int) ($entry["weight"] ?? 1));
				}
			}
			if($total <= 0){
				return 0;
			}
			$pick = $rng->nextBoundedInt($total);
			foreach($spec["distribution"] as $entry){
				if(is_array($entry)){
					$pick -= max(1, (int) ($entry["weight"] ?? 1));
					if($pick < 0){
						return self::evalIntProvider($entry["data"] ?? 0, $rng);
					}
				}
			}
			return 0;
		}
		if($type === "clamped"){
			$min = (int) ($spec["min_inclusive"] ?? 0);
			$max = (int) ($spec["max_inclusive"] ?? $min);
			$val = self::evalIntProvider($spec["source"] ?? $min, $rng);
			return max($min, min($max, $val));
		}
		if($type === "clamped_normal"){
			$mean = self::toFloat($spec["mean"] ?? 0.0, 0.0);
			$dev = max(0.0, self::toFloat($spec["deviation"] ?? 1.0, 1.0));
			$min = (int) ($spec["min_inclusive"] ?? 0);
			$max = (int) ($spec["max_inclusive"] ?? $min);
			$u1 = max(1e-7, $rng->nextFloat());
			$u2 = $rng->nextFloat();
			$z = sqrt(-2.0 * log($u1)) * cos(6.283185307179586 * $u2);
			return max($min, min($max, (int) round($mean + $dev * $z)));
		}
		if($type === "biased_to_bottom" && isset($spec["min_inclusive"], $spec["max_inclusive"])){
			$min = (int) $spec["min_inclusive"];
			$max = (int) $spec["max_inclusive"];
			if($max <= $min){
				return $min;
			}
			return $min + $rng->nextBoundedInt($rng->nextBoundedInt($max - $min + 1) + 1);
		}
		if(isset($spec["min_inclusive"], $spec["max_inclusive"])){
			$min = (int) $spec["min_inclusive"];
			$max = (int) $spec["max_inclusive"];
			return $max <= $min ? $min : $min + $rng->nextBoundedInt($max - $min + 1);
		}
		if(isset($spec["value"]) && is_int($spec["value"])){
			return $spec["value"];
		}
		return 0;
	}

	/** 2D Simplex noise gradients matching vanilla Minecraft's SimplexNoise. */
	private const SIMPLEX_GRAD = [
		[1, 1], [-1, 1], [1, -1], [-1, -1],
		[1, 0], [-1, 0], [1, 0], [-1, 0],
		[0, 1], [0, -1], [0, 1], [0, -1],
	];

	private const SIMPLEX_F2 = 0.3660254037844386; // 0.5 * (sqrt(3) - 1)
	private const SIMPLEX_G2 = 0.21132486540518713; // (3 - sqrt(3)) / 6

	public static function smoothNoise(float $x, float $z, int $seed) : float{
		$s = ($x + $z) * self::SIMPLEX_F2;
		$i = (int) floor($x + $s);
		$j = (int) floor($z + $s);
		$t = ($i + $j) * self::SIMPLEX_G2;
		$x0 = $x - ($i - $t);
		$z0 = $z - ($j - $t);

		if($x0 > $z0){
			$i1 = 1;
			$j1 = 0;
		}else{
			$i1 = 0;
			$j1 = 1;
		}

		$x1 = $x0 - $i1 + self::SIMPLEX_G2;
		$z1 = $z0 - $j1 + self::SIMPLEX_G2;
		$x2 = $x0 - 1.0 + 2.0 * self::SIMPLEX_G2;
		$z2 = $z0 - 1.0 + 2.0 * self::SIMPLEX_G2;

		$n0 = self::simplexCorner($i, $j, $x0, $z0, $seed);
		$n1 = self::simplexCorner($i + $i1, $j + $j1, $x1, $z1, $seed);
		$n2 = self::simplexCorner($i + 1, $j + 1, $x2, $z2, $seed);

		$value = 70.0 * ($n0 + $n1 + $n2);
		return max(-1.0, min(1.0, $value));
	}

	private static function simplexCorner(int $ix, int $iz, float $x, float $z, int $seed) : float{
		$t = 0.5 - $x * $x - $z * $z;
		if($t < 0.0){
			return 0.0;
		}
		$h = ($ix * 374761393 + $iz * 668265263 + $seed * 1442695041) & 0x7fffffff;
		$h = (($h ^ ($h >> 13)) * 1274126177) & 0x7fffffff;
		$h = ($h ^ ($h >> 16)) % 12;
		$g = self::SIMPLEX_GRAD[$h];
		$t *= $t;
		return $t * $t * ($g[0] * $x + $g[1] * $z);
	}

	private static function toFloat(mixed $value, float $default) : float{
		return (is_float($value) || is_int($value)) ? (float) $value : $default;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
