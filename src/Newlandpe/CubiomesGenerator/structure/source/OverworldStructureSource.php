<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\source;

use Cubiomes\WorldGenerator;
use function abs;

/** Adds features and strongholds to the regular structures. */
final class OverworldStructureSource implements StructureSource{

	/** @var list<array{x: int, z: int}>|null */
	private ?array $strongholds = null;

	public function __construct(private readonly WorldGenerator $native, private readonly int $seed){}

	public function near(int $chunkX, int $chunkZ) : array{
		$structures = $this->native->getStructuresForChunk($chunkX, $chunkZ);
		foreach(Features::near($this->native, $this->seed, $chunkX, $chunkZ) as $feature){
			$structures[] = $feature;
		}
		$this->strongholds ??= $this->native->getStrongholds(128);
		$cx = ($chunkX << 4) + 8;
		$cz = ($chunkZ << 4) + 8;
		foreach($this->strongholds as $sh){
			if(abs($sh["x"] - $cx) <= 136 && abs($sh["z"] - $cz) <= 136){
				$structures[] = ["type" => "stronghold", "x" => $sh["x"], "z" => $sh["z"]];
			}
		}
		return $structures;
	}
}
