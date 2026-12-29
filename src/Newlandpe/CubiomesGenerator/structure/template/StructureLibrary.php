<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use Newlandpe\CubiomesGenerator\structure\datapack\JavaDatapack;
use function array_keys;
use function array_values;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function preg_match;
use function scandir;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The templates fetched by bin/fetch-structures.php (or supplied by a Java
 * datapack), parsed once per thread.
 */
final class StructureLibrary{

	private static ?string $directory = null;
	private static ?string $datapackDirectory = null;
	private static ?self $instance = null;

	/** @var array<string, StructureTemplate|false> */
	private array $templates = [];
	/** @var array<string, list<string>> */
	private array $pools = [];

	/** @var array<string, array<mixed>|false> */
	private array $lootTables = [];

	private bool $datapackResolved = false;
	private ?JavaDatapack $datapack = null;

	public function __construct(
		private readonly string $root,
		private readonly ?string $explicitDatapackRoot = null
	){}

	/** Set once per thread; statics are thread-local under ZTS. */
	public static function setDirectory(string $directory, ?string $datapackDirectory = null) : void{
		if($directory !== self::$directory || $datapackDirectory !== self::$datapackDirectory){
			self::$directory = $directory;
			self::$datapackDirectory = $datapackDirectory;
			self::$instance = null;
		}
	}

	public static function get() : ?self{
		if(self::$instance === null && self::$directory !== null && is_dir(self::$directory)){
			self::$instance = new self(self::$directory, self::$datapackDirectory);
		}
		return self::$instance;
	}

	public function datapack() : ?JavaDatapack{
		if(!$this->datapackResolved){
			$this->datapackResolved = true;
			$this->datapack = JavaDatapack::discover($this->root, $this->explicitDatapackRoot);
		}
		return $this->datapack;
	}

	/** @param string $name path below the root without extension */
	public function template(string $name) : ?StructureTemplate{
		$name = str_starts_with($name, "minecraft:") ? substr($name, 10) : $name;
		if(!isset($this->templates[$name])){
			$this->templates[$name] = false;
			$dpStructures = $this->datapack()?->structureDirectory();
			$roots = $dpStructures !== null && $dpStructures !== $this->root
				? [$dpStructures, $this->root]
				: [$this->root];
			foreach(self::aliases($name) as $candidate){
				foreach($roots as $root){
					foreach([".mcstructure", ".nbt"] as $extension){
						$path = "$root/$candidate$extension";
						if(is_file($path)){
							try{
								$this->templates[$name] = TemplateLoader::load($path);
							}catch(TemplateException $e){
								\GlobalLogger::get()->warning("[CubiomesGenerator] " . $e->getMessage());
							}
							break 3;
						}
					}
				}
			}
		}
		return $this->templates[$name] ?: null;
	}

	/**
	 * A Java (loot_table/) or Bedrock (loot_tables/) loot table next to the
	 * structures folder or inside the configured Java datapack.
	 *
	 * @return array<mixed>|null
	 */
	public function lootTable(string $name) : ?array{
		$name = str_starts_with($name, "minecraft:") ? substr($name, 10) : $name;
		if(str_starts_with($name, "loot_table/")){
			$name = substr($name, 11);
		}elseif(str_starts_with($name, "loot_tables/")){
			$name = substr($name, 12);
		}
		if(str_ends_with($name, ".json")){
			$name = substr($name, 0, -5);
		}
		if(!isset($this->lootTables[$name])){
			$this->lootTables[$name] = false;
			if(preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $name) === 1){
				$candidates = [];
				$dpLoot = $this->datapack()?->lootTableDirectory();
				if($dpLoot !== null){
					$candidates[] = "$dpLoot/$name.json";
				}
				$parent = dirname($this->root);
				$candidates[] = "$parent/loot_table/$name.json";
				$candidates[] = "$parent/loot_tables/$name.json";
				foreach($candidates as $path){
					if(!is_file($path)){
						continue;
					}
					$data = json_decode((string) file_get_contents($path), true);
					if(is_array($data)){
						$this->lootTables[$name] = $data;
					}else{
						\GlobalLogger::get()->warning("[CubiomesGenerator] Invalid loot table: $path");
					}
					break;
				}
			}
		}
		return $this->lootTables[$name] ?: null;
	}

	/**
	 * Templates of a jigsaw pool. Uses Java worldgen/template_pool JSON when
	 * available; otherwise falls back to scanning pool folders (with Java/BDS
	 * prefix aliases).
	 *
	 * @return list<string> template names
	 */
	public function pool(string $pool) : array{
		$pool = str_replace("minecraft:", "", $pool);
		if(isset($this->pools[$pool])){
			return $this->pools[$pool];
		}
		//the name comes from a data file: never leave the root
		if(preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $pool) !== 1){
			return $this->pools[$pool] = [];
		}

		$dpPool = $this->datapack()?->templatePool($pool);
		if($dpPool !== null && !$dpPool->isEmpty()){
			$seen = [];
			foreach($dpPool->elements as $entry){
				if(!$entry->isEmpty && $entry->location !== ""){
					$seen[$entry->location] = $entry->location;
				}
			}
			return $this->pools[$pool] = array_values($seen);
		}

		$dpStructures = $this->datapack()?->structureDirectory();
		$roots = $dpStructures !== null && $dpStructures !== $this->root
			? [$dpStructures, $this->root]
			: [$this->root];
		$names = [];
		foreach(self::poolAliases($pool) as $candidatePool){
			foreach($roots as $root){
				$directory = is_dir("$root/$candidatePool") ? $candidatePool : dirname($candidatePool);
				if($directory !== "." && is_dir("$root/$directory")){
					foreach(scandir("$root/$directory") ?: [] as $file){
						if(preg_match('/^(.+)\.(?:nbt|mcstructure)$/D', $file, $m) === 1){
							$names["$directory/{$m[1]}"] = "$directory/{$m[1]}";
						}
					}
				}
			}
		}
		return $this->pools[$pool] = array_values($names);
	}

	/**
	 * Maps between Bedrock (BDS) and Java Edition structure template paths.
	 *
	 * @return list<string>
	 */
	private static function aliases(string $name) : array{
		$out = [$name => true];
		$add = static function(string $alias) use (&$out) : void{
			$out[$alias] = true;
		};

		if($name === "endcity/second_floor"){
			$add("end_city/second_floor_1");
		}
		if($name === "end_city/second_floor_1"){
			$add("endcity/second_floor");
		}
		if(str_starts_with($name, "endcity/")){
			$add("end_city/" . substr($name, 8));
		}elseif(str_starts_with($name, "end_city/")){
			$add("endcity/" . substr($name, 9));
		}

		if(preg_match('~^fossils/fossil_(skull|spine)_0?(\d+)$~D', $name, $m) === 1){
			$add("fossil/{$m[1]}_{$m[2]}");
		}elseif(preg_match('~^fossil/(skull|spine)_(\d+)$~D', $name, $m) === 1){
			$num = (int) $m[2];
			$add("fossils/fossil_{$m[1]}_" . ($num < 10 ? "0$num" : (string) $num));
		}

		if($name === "igloo/igloo_top_trapdoor" || $name === "igloo/igloo_top_no_trapdoor"){
			$add("igloo/top");
		}elseif(preg_match('~^igloo/igloo_(middle|bottom)$~D', $name, $m) === 1){
			$add("igloo/{$m[1]}");
		}

		if(str_starts_with($name, "mansion/")){
			$rest = substr($name, 8);
			$add("woodland_mansion/$rest");
			if($rest === "carpet_south" || $rest === "carpet_west" || $rest === "indoors_wall" || $rest === "indoors_door"){
				$add("woodland_mansion/{$rest}_1");
			}
		}elseif(str_starts_with($name, "woodland_mansion/")){
			$rest = substr($name, 17);
			$add("mansion/$rest");
		}

		if(str_starts_with($name, "pillageroutpost/")){
			$add("pillager_outpost/" . substr($name, 16));
		}elseif(str_starts_with($name, "pillager_outpost/")){
			$add("pillageroutpost/" . substr($name, 17));
		}

		if(preg_match('~^ruin/(big_)?ruin_warm(\d+)$~D', $name, $m) === 1){
			$add("underwater_ruin/{$m[1]}warm_{$m[2]}");
		}elseif(preg_match('~^underwater_ruin/(big_)?warm_(\d+)$~D', $name, $m) === 1){
			$add("ruin/{$m[1]}ruin_warm{$m[2]}");
		}
		if(preg_match('~^ruin/(big_)?ruin(\d+)_(brick|cracked|mossy)$~D', $name, $m) === 1){
			$add("underwater_ruin/{$m[1]}{$m[3]}_{$m[2]}");
		}elseif(preg_match('~^underwater_ruin/(big_)?(brick|cracked|mossy)_(\d+)$~D', $name, $m) === 1){
			$add("ruin/{$m[1]}ruin{$m[3]}_{$m[2]}");
		}
		if(str_starts_with($name, "ruin/")){
			$add("underwater_ruin/" . substr($name, 5));
		}elseif(str_starts_with($name, "underwater_ruin/")){
			$add("ruin/" . substr($name, 16));
		}

		return array_keys($out);
	}

	/** @return list<string> */
	private static function poolAliases(string $pool) : array{
		$pairs = [
			"ruin" => "underwater_ruin",
			"pillageroutpost" => "pillager_outpost",
			"mansion" => "woodland_mansion",
			"endcity" => "end_city",
			"fossils" => "fossil",
		];
		$out = [$pool];
		foreach($pairs as $bds => $java){
			if($pool === $bds){
				$out[] = $java;
			}elseif($pool === $java){
				$out[] = $bds;
			}elseif(str_starts_with($pool, "$bds/")){
				$out[] = "$java/" . substr($pool, strlen($bds) + 1);
			}elseif(str_starts_with($pool, "$java/")){
				$out[] = "$bds/" . substr($pool, strlen($java) + 1);
			}
		}
		return $out;
	}
}
