<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\utils\Random;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function max;
use function preg_match;
use function str_starts_with;
use function substr;

/**
 * Loads vanilla Java Edition datapack metadata from data/minecraft/:
 * worldgen/structure, worldgen/template_pool, worldgen/processor_list,
 * tags/block, and structure/.
 */
final class JavaDatapack{

	/** @var array<string, array<string, mixed>|false> */
	private array $structures = [];

	/** @var array<string, StructureDefinition|false> */
	private array $definitions = [];

	/** @var array<string, TemplatePool|false> */
	private array $pools = [];

	private readonly StructureProcessor $processor;

	public function __construct(public readonly string $root){
		$tagsDir = is_dir("$root/tags/block") ? "$root/tags/block" : "$root/tags/blocks";
		$this->processor = new StructureProcessor("$root/worldgen/processor_list", new BlockTagResolver($tagsDir));
	}

	public static function discover(string $structuresDir, ?string $explicitDatapackRoot = null) : ?self{
		$candidates = [];
		if($explicitDatapackRoot !== null && $explicitDatapackRoot !== ""){
			$candidates[] = $explicitDatapackRoot;
			$candidates[] = "$explicitDatapackRoot/data/minecraft";
		}
		$parent = dirname($structuresDir);
		$candidates[] = $parent;
		$candidates[] = "$parent/datapack/data/minecraft";
		$candidates[] = "$parent/datapack";

		foreach($candidates as $candidate){
			if(is_dir("$candidate/worldgen")){
				return new self($candidate);
			}
		}
		return null;
	}

	public function structureDirectory() : ?string{
		if(is_dir("$this->root/structure")){
			return "$this->root/structure";
		}
		if(is_dir("$this->root/structures")){
			return "$this->root/structures";
		}
		return null;
	}

	public function configuredFeatureDirectory() : ?string{
		return is_dir("$this->root/worldgen/configured_feature")
			? "$this->root/worldgen/configured_feature"
			: null;
	}

	public function worldgenDirectory() : ?string{
		return is_dir("$this->root/worldgen") ? "$this->root/worldgen" : null;
	}

	public function placedFeatureDirectory() : ?string{
		return is_dir("$this->root/worldgen/placed_feature")
			? "$this->root/worldgen/placed_feature"
			: null;
	}

	public function biomeDirectory() : ?string{
		return is_dir("$this->root/worldgen/biome")
			? "$this->root/worldgen/biome"
			: null;
	}

	public function lootTableDirectory() : ?string{
		if(is_dir("$this->root/loot_table")){
			return "$this->root/loot_table";
		}
		if(is_dir("$this->root/loot_tables")){
			return "$this->root/loot_tables";
		}
		return null;
	}

	/** @return array<string, mixed>|null */
	public function structureConfig(string $name) : ?array{
		$clean = self::stripNamespace($name);
		if(isset($this->structures[$clean])){
			return $this->structures[$clean] ?: null;
		}
		if(preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $clean) !== 1){
			$this->structures[$clean] = false;
			return null;
		}
		$path = "$this->root/worldgen/structure/$clean.json";
		if(!is_file($path)){
			$this->structures[$clean] = false;
			return null;
		}
		$raw = @file_get_contents($path);
		$data = $raw !== false ? json_decode($raw, true) : null;
		if(!is_array($data)){
			$this->structures[$clean] = false;
			return null;
		}
		/** @var array<string, mixed> $data */
		$this->structures[$clean] = $data;
		return $data;
	}

	public function structure(string $name) : ?StructureDefinition{
		$clean = self::stripNamespace($name);
		if(isset($this->definitions[$clean])){
			return $this->definitions[$clean] ?: null;
		}
		$config = $this->structureConfig($clean);
		if($config === null){
			$this->definitions[$clean] = false;
			return null;
		}
		$def = StructureDefinition::fromArray($clean, $config);
		$this->definitions[$clean] = $def;
		return $def;
	}

	public function terrainAdaptation(string $structureName) : ?string{
		$config = $this->structureConfig($structureName);
		$value = $config["terrain_adaptation"] ?? null;
		return is_string($value) ? $value : null;
	}

	public function templatePool(string $poolName) : ?TemplatePool{
		$clean = self::stripNamespace($poolName);
		if(isset($this->pools[$clean])){
			return $this->pools[$clean] ?: null;
		}
		if($clean === "" || $clean === "empty" || preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $clean) !== 1){
			$this->pools[$clean] = false;
			return null;
		}
		$path = "$this->root/worldgen/template_pool/$clean.json";
		if(!is_file($path)){
			$this->pools[$clean] = false;
			return null;
		}
		$raw = @file_get_contents($path);
		$data = $raw !== false ? json_decode($raw, true) : null;
		if(!is_array($data) || !isset($data["elements"]) || !is_array($data["elements"])){
			$this->pools[$clean] = false;
			return null;
		}

		$fallback = isset($data["fallback"]) && is_string($data["fallback"])
			? self::stripNamespace($data["fallback"])
			: "empty";

		$entries = [];
		foreach($data["elements"] as $item){
			if(!is_array($item)){
				continue;
			}
			$weight = isset($item["weight"]) && is_int($item["weight"]) ? max(1, $item["weight"]) : 1;
			$element = $item["element"] ?? null;
			if(!is_array($element)){
				continue;
			}
			$entry = $this->parseElement($element, $weight);
			if($entry !== null){
				$entries[] = $entry;
			}
		}

		$pool = new TemplatePool($clean, $fallback, $entries);
		$this->pools[$clean] = $pool;
		return $pool;
	}

	public function applyProcessors(StructureTemplate $template, ?string $processorList, Random $random) : StructureTemplate{
		return $this->processor->apply($template, $processorList, $random);
	}

	public function processorFor(string $poolName, string $location) : ?string{
		$pool = $this->templatePool($poolName);
		if($pool === null){
			return null;
		}
		$target = self::stripNamespace($location);
		foreach($pool->elements as $entry){
			if(!$entry->isEmpty && $entry->location === $target){
				return $entry->processors;
			}
		}
		return null;
	}

	/** @param array<mixed> $element */
	private function parseElement(array $element, int $weight) : ?TemplatePoolEntry{
		$typeRaw = $element["element_type"] ?? "";
		if(!is_string($typeRaw)){
			return null;
		}
		$type = self::stripNamespace($typeRaw);
		if($type === "empty_pool_element"){
			return new TemplatePoolEntry("", $weight, "rigid", null, true);
		}
		if($type === "single_pool_element" || $type === "legacy_single_pool_element"){
			$location = $element["location"] ?? null;
			if(!is_string($location) || $location === ""){
				return null;
			}
			$projection = isset($element["projection"]) && is_string($element["projection"])
				? $element["projection"]
				: "rigid";
			$processors = isset($element["processors"]) && is_string($element["processors"])
				? self::stripNamespace($element["processors"])
				: null;
			return new TemplatePoolEntry(self::stripNamespace($location), $weight, $projection, $processors);
		}
		if($type === "list_pool_element" && isset($element["elements"]) && is_array($element["elements"])){
			$primary = null;
			/** @var list<array{location: string, processors: ?string}> $overlays */
			$overlays = [];
			foreach($element["elements"] as $sub){
				if(!is_array($sub)){
					continue;
				}
				$parsed = $this->parseElement($sub, $weight);
				if($parsed === null || $parsed->isEmpty){
					continue;
				}
				if($primary === null){
					$primary = $parsed;
				}else{
					$overlays[] = ["location" => $parsed->location, "processors" => $parsed->processors];
					foreach($parsed->overlays as $extra){
						$overlays[] = $extra;
					}
				}
			}
			if($primary !== null){
				if($overlays === []){
					return $primary;
				}
				return new TemplatePoolEntry(
					$primary->location,
					$primary->weight,
					$primary->projection,
					$primary->processors,
					false,
					$overlays
				);
			}
		}
		return null;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
