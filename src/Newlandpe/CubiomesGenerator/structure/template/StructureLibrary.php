<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use Newlandpe\CubiomesGenerator\structure\datapack\JavaDatapack;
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
use function substr;

/**
 * Loads Java Edition datapack structure templates (.nbt), pools, and loot tables,
 * parsed once per thread.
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
			foreach($roots as $root){
				$path = "$root/$name.nbt";
				if(is_file($path)){
					try{
						$this->templates[$name] = TemplateLoader::load($path);
					}catch(TemplateException $e){
						\GlobalLogger::get()->warning("[CubiomesGenerator] " . $e->getMessage());
					}
					break;
				}
			}
		}
		return $this->templates[$name] ?: null;
	}

	/**
	 * A Java Edition loot table (loot_table/) inside the configured datapack
	 * or alongside the structure directory.
	 *
	 * @return array<mixed>|null
	 */
	public function lootTable(string $name) : ?array{
		$name = str_starts_with($name, "minecraft:") ? substr($name, 10) : $name;
		if(str_starts_with($name, "loot_table/")){
			$name = substr($name, 11);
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
				$candidates[] = dirname($this->root) . "/loot_table/$name.json";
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
	 * available; otherwise falls back to scanning the pool directory for .nbt files.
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
		foreach($roots as $root){
			$directory = is_dir("$root/$pool") ? $pool : dirname($pool);
			if($directory !== "." && is_dir("$root/$directory")){
				foreach(scandir("$root/$directory") ?: [] as $file){
					if(preg_match('/^(.+)\.nbt$/D', $file, $m) === 1){
						$names["$directory/{$m[1]}"] = "$directory/{$m[1]}";
					}
				}
			}
		}
		return $this->pools[$pool] = array_values($names);
	}
}
