<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

/** The generators which this plugin registers. */
enum GeneratorType : string{
	case OVERWORLD = "cubiomes";
	case NETHER = "cubiomes_nether";
	case END = "cubiomes_end";

	/** @return class-string<AbstractCubiomesGenerator> */
	public function generatorClass() : string{
		return match($this){
			self::OVERWORLD => CubiomesWorldGenerator::class,
			self::NETHER => CubiomesNetherGenerator::class,
			self::END => CubiomesEndGenerator::class,
		};
	}

	public function dimension() : int{
		return match($this){
			self::OVERWORLD => \Cubiomes\DIM_OVERWORLD,
			self::NETHER => \Cubiomes\DIM_NETHER,
			self::END => \Cubiomes\DIM_END,
		};
	}
}
