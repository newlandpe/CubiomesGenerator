<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\source;

/** Lists the structures which may reach into a chunk of one dimension. */
interface StructureSource{

	/** @return list<array<string, mixed>> */
	public function near(int $chunkX, int $chunkZ) : array;
}
