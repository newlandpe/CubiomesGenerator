<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use pocketmine\world\World;

/** Main-thread generator instances, one per loaded world. */
final class GeneratorRegistry{

	/** @var array<int, AbstractCubiomesGenerator> world ID => instance */
	private array $generators = [];

	public function get(World $world) : ?AbstractCubiomesGenerator{
		$data = $world->getProvider()->getWorldData();
		$type = GeneratorType::tryFrom($data->getGenerator());
		if($type === null){
			return null;
		}
		$class = $type->generatorClass();
		return $this->generators[$world->getId()] ??= new $class($world->getSeed(), $data->getGeneratorOptions());
	}

	public function forget(World $world) : void{
		unset($this->generators[$world->getId()]);
	}
}
