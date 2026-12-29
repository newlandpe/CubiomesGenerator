<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\worldgen;

use pocketmine\utils\Random;
use function array_keys;

/**
 * Resolved configured_feature selector (direct feature, random_selector, or
 * random_boolean_selector) loaded from a vanilla Java Edition datapack.
 */
final class FeatureSelector{

	/**
	 * @param list<array{chance: float, feature: string}> $entries
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $kind,
		public readonly array $entries,
		public readonly string $defaultFeature,
		public readonly ?string $trueFeature = null
	){}

	public function pick(Random $rng) : string{
		if($this->kind === "random_selector"){
			foreach($this->entries as $entry){
				if($rng->nextFloat() < $entry["chance"]){
					return $entry["feature"];
				}
			}
			return $this->defaultFeature;
		}
		if($this->kind === "random_boolean_selector"){
			return $rng->nextBoundedInt(2) === 0
				? $this->defaultFeature
				: ($this->trueFeature ?? $this->defaultFeature);
		}
		return $this->defaultFeature;
	}

	/** @return list<string> */
	public function referencedFeatures() : array{
		$set = [$this->defaultFeature => true];
		if($this->trueFeature !== null){
			$set[$this->trueFeature] = true;
		}
		foreach($this->entries as $entry){
			$set[$entry["feature"]] = true;
		}
		return array_keys($set);
	}
}
