<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use Newlandpe\CubiomesGenerator\structure\source\OverworldStructureSource;
use Newlandpe\CubiomesGenerator\structure\source\StructureSource;

/**
 * PocketMine-MP generator backed by ext-cubiomes: Overworld.
 */
final class CubiomesWorldGenerator extends AbstractCubiomesGenerator{

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset, \Cubiomes\DIM_OVERWORLD);
	}

	protected function createStructureSource() : StructureSource{
		return new OverworldStructureSource($this->native, $this->seed);
	}
}
