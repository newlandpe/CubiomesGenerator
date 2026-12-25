<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\source;

use Cubiomes\WorldGenerator;

final class NetherStructureSource implements StructureSource{

	public function __construct(private readonly WorldGenerator $native){}

	public function near(int $chunkX, int $chunkZ) : array{
		return $this->native->getStructuresForChunk($chunkX, $chunkZ);
	}
}
