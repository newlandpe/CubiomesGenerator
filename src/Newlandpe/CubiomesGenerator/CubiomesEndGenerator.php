<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

/**
 * PocketMine-MP generator backed by ext-cubiomes in the End dimension.
 */
final class CubiomesEndGenerator extends AbstractCubiomesGenerator{

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset, \Cubiomes\DIM_END);
	}
}
