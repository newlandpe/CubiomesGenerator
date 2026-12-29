<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function ltrim;
use function preg_match;
use function str_starts_with;
use function substr;

/**
 * Resolves vanilla Java block tags (including nested "#..." tag references)
 * from data/minecraft/tags/block/.
 */
final class BlockTagResolver{

	/** @var array<string, array<string, true>> */
	private array $cache = [];

	/** @var array<string, true> */
	private array $visiting = [];

	public function __construct(private readonly string $tagsRoot){}

	/** @return array<string, true> normalized Java block names without minecraft: prefix */
	public function resolve(string $tag) : array{
		$name = self::normalize($tag);
		if(isset($this->cache[$name])){
			return $this->cache[$name];
		}
		if(isset($this->visiting[$name]) || preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $name) !== 1){
			return [];
		}
		$this->visiting[$name] = true;
		$result = [];
		$path = "$this->tagsRoot/$name.json";
		if(is_file($path)){
			$raw = @file_get_contents($path);
			$data = $raw !== false ? json_decode($raw, true) : null;
			if(is_array($data) && isset($data["values"]) && is_array($data["values"])){
				foreach($data["values"] as $entry){
					$value = null;
					if(is_string($entry)){
						$value = $entry;
					}elseif(is_array($entry) && isset($entry["id"]) && is_string($entry["id"])){
						$value = $entry["id"];
					}
					if($value === null || $value === ""){
						continue;
					}
					if(str_starts_with($value, "#")){
						foreach($this->resolve($value) as $nested => $_){
							$result[$nested] = true;
						}
					}else{
						$result[self::normalize($value)] = true;
					}
				}
			}
		}
		unset($this->visiting[$name]);
		return $this->cache[$name] = $result;
	}

	public static function normalize(string $id) : string{
		$clean = ltrim($id, "#");
		return str_starts_with($clean, "minecraft:") ? substr($clean, 10) : $clean;
	}
}
