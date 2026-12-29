<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

use pocketmine\utils\Random;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function max;
use function str_starts_with;
use function substr;

/**
 * Strongly typed representation of a vanilla Java worldgen/structure/<name>.json
 * definition.
 */
final class StructureDefinition{

	/** @param array<string, mixed> $raw */
	public function __construct(
		public readonly string $name,
		public readonly string $type,
		public readonly ?string $startPool,
		public readonly ?string $startJigsawName,
		public readonly int $size,
		public readonly int $maxDistanceFromCenter,
		public readonly int $startHeightMin,
		public readonly int $startHeightMax,
		public readonly bool $startHeightMaxBelowTop,
		public readonly ?string $projectStartToHeightmap,
		public readonly string $terrainAdaptation,
		public readonly bool $useExpansionHack,
		public readonly array $raw
	){}

	public function resolveHeight(Random $random, int $maxWorldY = 128) : int{
		$hi = $this->startHeightMaxBelowTop ? ($maxWorldY - $this->startHeightMax) : $this->startHeightMax;
		if($hi <= $this->startHeightMin){
			return $this->startHeightMin;
		}
		return $this->startHeightMin + $random->nextBoundedInt($hi - $this->startHeightMin + 1);
	}

	/** @param array<string, mixed> $data */
	public static function fromArray(string $name, array $data) : self{
		$typeRaw = isset($data["type"]) && is_string($data["type"]) ? $data["type"] : "jigsaw";
		$type = self::stripNamespace($typeRaw);

		$startPool = isset($data["start_pool"]) && is_string($data["start_pool"])
			? self::stripNamespace($data["start_pool"])
			: null;

		$startJigsaw = isset($data["start_jigsaw_name"]) && is_string($data["start_jigsaw_name"])
			? self::stripNamespace($data["start_jigsaw_name"])
			: null;

		$size = isset($data["size"]) && is_int($data["size"]) ? max(1, $data["size"]) : 6;
		$maxDist = isset($data["max_distance_from_center"]) && is_int($data["max_distance_from_center"])
			? max(1, $data["max_distance_from_center"])
			: 80;

		[$hMin, $hMax, $hMaxBelowTop] = self::parseHeight($data["start_height"] ?? $data["height"] ?? null);

		$project = isset($data["project_start_to_heightmap"]) && is_string($data["project_start_to_heightmap"])
			? $data["project_start_to_heightmap"]
			: null;

		$adaptation = isset($data["terrain_adaptation"]) && is_string($data["terrain_adaptation"])
			? $data["terrain_adaptation"]
			: "none";

		$expansion = isset($data["use_expansion_hack"]) && is_bool($data["use_expansion_hack"])
			? $data["use_expansion_hack"]
			: false;

		return new self(
			self::stripNamespace($name),
			$type,
			$startPool,
			$startJigsaw,
			$size,
			$maxDist,
			$hMin,
			$hMax,
			$hMaxBelowTop,
			$project,
			$adaptation,
			$expansion,
			$data
		);
	}

	/** @return array{int, int, bool} */
	private static function parseHeight(mixed $node) : array{
		if(!is_array($node)){
			return [0, 0, false];
		}
		if(isset($node["absolute"]) && is_int($node["absolute"])){
			return [$node["absolute"], $node["absolute"], false];
		}
		if(isset($node["below_top"]) && is_int($node["below_top"])){
			return [$node["below_top"], $node["below_top"], true];
		}
		if(($node["type"] ?? "") === "minecraft:uniform" || isset($node["min_inclusive"], $node["max_inclusive"])){
			[$minVal, , ] = self::parseHeight($node["min_inclusive"] ?? null);
			[$maxVal, , $maxBelowTop] = self::parseHeight($node["max_inclusive"] ?? null);
			return [$minVal, $maxVal, $maxBelowTop];
		}
		return [0, 0, false];
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
