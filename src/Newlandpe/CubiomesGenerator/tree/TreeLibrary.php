<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use function is_dir;
use function is_file;
use function preg_match;

/**
 * Thread-local cache of BDS minecraft:tree_feature definitions extracted into
 * plugin_data/CubiomesGenerator/features/.
 */
final class TreeLibrary{

	private static ?string $directory = null;
	private static ?self $instance = null;

	/** @var array<string, TreeFeature|false> */
	private array $features = [];

	public function __construct(private readonly string $root){}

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

	/** @param string $name feature filename without .json (e.g. "oak_tree_feature") */
	public function feature(string $name) : ?TreeFeature{
		if(!isset($this->features[$name])){
			$this->features[$name] = false;
			if(preg_match('/^[a-z0-9_]+$/D', $name) === 1){
				$path = "$this->root/$name.json";
				if(is_file($path)){
					$this->features[$name] = BdsTreeLoader::loadFile($path) ?? false;
				}
			}
		}
		return $this->features[$name] ?: null;
	}
}
