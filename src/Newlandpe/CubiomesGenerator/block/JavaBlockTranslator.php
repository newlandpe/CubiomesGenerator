<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\block;

use pocketmine\block\Block;
use function array_key_exists;
use function explode;
use function preg_match;
use function str_contains;
use function str_replace;
use function trim;

/**
 * Converts Java Edition block states to PocketMine blocks. The overworld
 * templates shipped with the Bedrock server are in Java's structure format.
 *
 * PocketMine's typed block API is used rather than Bedrock state tags, so the
 * result is always a valid state of the running server.
 */
final class JavaBlockTranslator{

	/** @var array<string, Block|false> */
	private static array $cache = [];

	/** Parses "minecraft:name[key=value,...]", as used by jigsaw final_state. */
	public static function fromString(string $state) : ?Block{
		$properties = [];
		if(preg_match('/^([^\[]+)(?:\[(.*)\])?$/D', trim($state), $m) !== 1){
			return null;
		}
		foreach(explode(",", $m[2] ?? "") as $pair){
			if(str_contains($pair, "=")){
				[$key, $value] = explode("=", $pair, 2);
				$properties[trim($key)] = trim($value);
			}
		}
		return self::translate($m[1], $properties);
	}

	/**
	 * @param array<string, string> $p block state properties
	 * @return Block|null null if the position should be left untouched
	 */
	public static function translate(string $javaName, array $p) : ?Block{
		[$name, $p] = LegacyStateModernizer::modernize(str_replace("minecraft:", "", $javaName), $p);
		$key = $name . ($p === [] ? "" : ":" . http_build_query($p));
		if(!array_key_exists($key, self::$cache)){
			$block = JavaBlockFactory::create($name, $p);
			self::$cache[$key] = $block === null ? false : BlockStateApplier::apply($block, $name, $p);
		}
		$block = self::$cache[$key];
		return $block === false ? null : clone $block;
	}
}
