<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use Newlandpe\CubiomesGenerator\structure\source\EndStructureSource;
use Newlandpe\CubiomesGenerator\structure\source\StructureSource;

/**
 * PocketMine-MP generator backed by ext-cubiomes: End.
 */
final class CubiomesEndGenerator extends AbstractCubiomesGenerator{

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset, \Cubiomes\DIM_END);
	}

	protected function createStructureSource() : StructureSource{
		return new EndStructureSource($this->native);
	}
}
