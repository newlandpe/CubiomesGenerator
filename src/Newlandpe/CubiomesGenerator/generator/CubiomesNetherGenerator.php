<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

/**
 * PocketMine-MP generator backed by ext-cubiomes: Nether.
 */
final class CubiomesNetherGenerator extends AbstractCubiomesGenerator{

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset, \Cubiomes\DIM_NETHER);
	}
}
