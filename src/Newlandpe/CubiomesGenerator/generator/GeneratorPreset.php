<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use pocketmine\world\generator\InvalidGeneratorOptionsException;
use function explode;
use function str_contains;
use function trim;

/** Parses generator options: "[version][:flag,flag]". */
final class GeneratorPreset{

	private const VERSIONS = [
		"" => \Cubiomes\MC_1_21,
		"1.13" => \Cubiomes\MC_1_13,
		"1.14" => \Cubiomes\MC_1_14,
		"1.15" => \Cubiomes\MC_1_15,
		"1.16.1" => \Cubiomes\MC_1_16_1,
		"1.16" => \Cubiomes\MC_1_16,
		"1.17" => \Cubiomes\MC_1_17,
		"1.18" => \Cubiomes\MC_1_18,
		"1.19.2" => \Cubiomes\MC_1_19_2,
		"1.19" => \Cubiomes\MC_1_19,
		"1.20" => \Cubiomes\MC_1_20,
		"1.21.1" => \Cubiomes\MC_1_21_1,
		"1.21.3" => \Cubiomes\MC_1_21_3,
		"1.21.4" => \Cubiomes\MC_1_21_4,
		"1.21.5" => \Cubiomes\MC_1_21_5,
		"1.21.6" => \Cubiomes\MC_1_21_6,
		"1.21.9" => \Cubiomes\MC_1_21_9,
		"1.21.11" => \Cubiomes\MC_1_21_11,
		"1.21" => \Cubiomes\MC_1_21,
		"26.1" => \Cubiomes\MC_26_1,
		"26.2" => \Cubiomes\MC_26_2,
		"26.3" => \Cubiomes\MC_26_3,
		"26.4" => \Cubiomes\MC_26_4,
		"newest" => \Cubiomes\MC_NEWEST,
	];

	private const FLAGS = [
		"large_biomes" => \Cubiomes\LARGE_BIOMES,
		"force_ocean_variants" => \Cubiomes\FORCE_OCEAN_VARIANTS,
	];

	/** @throws InvalidGeneratorOptionsException */
	public static function parseVersion(string $preset) : int{
		self::parseFlags($preset);
		if(str_contains($preset, ":")){
			[$versionPart] = explode(":", $preset, 2);
		}elseif($preset !== "" && !isset(self::VERSIONS[$preset])){
			//standalone flag preset such as "large_biomes"
			return \Cubiomes\MC_1_21;
		}else{
			$versionPart = $preset;
		}
		return self::VERSIONS[$versionPart] ?? throw new InvalidGeneratorOptionsException(
			"Unknown cubiomes generator option \"$preset\" (expected [1.13..1.21.11|26.1..26.4|newest][:large_biomes,force_ocean_variants])"
		);
	}

	/** @throws InvalidGeneratorOptionsException */
	public static function parseFlags(string $preset) : int{
		if($preset === ""){
			return 0;
		}
		if(str_contains($preset, ":")){
			[, $flagPart] = explode(":", $preset, 2);
		}elseif(isset(self::VERSIONS[$preset])){
			return 0;
		}else{
			$flagPart = $preset;
		}
		if($flagPart === ""){
			return 0;
		}
		$flags = 0;
		foreach(explode(",", $flagPart) as $name){
			$name = trim($name);
			if($name === ""){
				continue;
			}
			$flags |= self::FLAGS[$name] ?? throw new InvalidGeneratorOptionsException(
				"Unknown cubiomes generator flag \"$name\" (expected large_biomes or force_ocean_variants)"
			);
		}
		return $flags;
	}
}
