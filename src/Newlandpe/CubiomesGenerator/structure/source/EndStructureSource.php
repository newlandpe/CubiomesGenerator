<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\source;

use Cubiomes\WorldGenerator;
use function abs;

/** Adds the fixed gateways around the main island. */
final class EndStructureSource implements StructureSource{

	/** @var list<array{x: int, z: int}>|null */
	private ?array $fixedGateways = null;

	public function __construct(private readonly WorldGenerator $native){}

	/** @return list<array{x: int, z: int}> */
	public function fixedGateways() : array{
		return $this->fixedGateways ??= $this->native->getFixedEndGateways();
	}

	public function near(int $chunkX, int $chunkZ) : array{
		$structures = $this->native->getStructuresForChunk($chunkX, $chunkZ);
		$cx = ($chunkX << 4) + 8;
		$cz = ($chunkZ << 4) + 8;
		foreach($this->fixedGateways() as $gw){
			if(abs($gw["x"] - $cx) <= 16 && abs($gw["z"] - $cz) <= 16){
				$structures[] = ["type" => "end_gateway", "x" => $gw["x"], "z" => $gw["z"], "fixed" => true];
			}
		}
		return $structures;
	}
}
