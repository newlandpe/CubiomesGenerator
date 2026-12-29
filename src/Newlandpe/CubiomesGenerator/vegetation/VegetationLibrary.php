<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\vegetation;

use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use Newlandpe\CubiomesGenerator\worldgen\WorldgenFeatureLibrary;
use function dirname;
use function is_dir;
use function is_file;
use function preg_match;
use function str_starts_with;
use function substr;

/**
 * Thread-local cache of Java Edition vegetation configured_feature definitions
 * from datapack/data/minecraft/worldgen/configured_feature/.
 */
final class VegetationLibrary{

	private static ?string $directory = null;
	private static ?self $instance = null;

	/** @var array<string, VegetationFeature|false> */
	private array $features = [];

	public function __construct(private readonly string $root){}

	/** Set once per thread; statics are thread-local under ZTS. */
	public static function setDirectory(?string $directory) : void{
		if($directory !== self::$directory){
			self::$directory = $directory;
			self::$instance = null;
		}
		if($directory !== null){
			$worldgenDir = dirname($directory);
			if(is_dir("$worldgenDir/placed_feature")){
				WorldgenFeatureLibrary::setDirectory($worldgenDir);
			}
		}elseif(TreeLibrary::get() === null){
			WorldgenFeatureLibrary::setDirectory(null);
		}
	}

	public static function get() : ?self{
		if(self::$instance === null && self::$directory !== null && is_dir(self::$directory)){
			self::$instance = new self(self::$directory);
		}
		return self::$instance;
	}

	/** @param string $name configured_feature name without .json (e.g. "flower_forest") */
	public function feature(string $name) : ?VegetationFeature{
		$clean = str_starts_with($name, "minecraft:") ? substr($name, 10) : $name;
		if(!isset($this->features[$clean])){
			$this->features[$clean] = false;
			if(preg_match('/^[a-z0-9_]+$/D', $clean) === 1){
				$path = "$this->root/$clean.json";
				if(is_file($path)){
					$this->features[$clean] = JavaVegetationLoader::loadFile($path, $clean) ?? false;
				}
			}
		}
		return $this->features[$clean] ?: null;
	}
}
