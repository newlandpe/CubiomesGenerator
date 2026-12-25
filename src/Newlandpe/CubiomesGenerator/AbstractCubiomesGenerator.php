<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\Features;
use Newlandpe\CubiomesGenerator\structure\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\StructurePlacer;
use Newlandpe\CubiomesGenerator\structure\StructurePlanner;
use pocketmine\block\Block;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\SubChunk;
use pocketmine\world\generator\Generator;
use function abs;
use function count;

/**
 * Shared PocketMine-MP generator base backed by ext-cubiomes.
 *
 * PocketMine creates one instance per AsyncWorker thread, so every thread owns
 * an independent native generator.
 */
abstract class AbstractCubiomesGenerator extends Generator{

	protected WorldGenerator $native;
	protected int $mcVersion;
	protected int $dimension;
	private ?StructurePlanner $planner = null;
	private ?StructureLibrary $library = null;
	/** @var list<array{x: int, z: int}>|null */
	private ?array $strongholds = null;

	public function __construct(int $seed, string $preset, int $dimension){
		parent::__construct($seed, $preset);
		$this->mcVersion = CubiomesWorldGenerator::parseVersion($preset);
		$this->dimension = $dimension;
		$this->native = new WorldGenerator($seed, CubiomesWorldGenerator::blockStateMap(), $this->mcVersion, $dimension);
	}

	public function generateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
		[$blocks, $biomes] = $this->native->generateChunk($chunkX, $chunkZ);

		$subChunks = [];
		foreach($blocks as $y => $layer){
			$palette = $layer->getPalette();
			$isAir = count($palette) === 1 && $palette[0] === Block::EMPTY_STATE_ID;
			$subChunks[$y] = new SubChunk(Block::EMPTY_STATE_ID, $isAir ? [] : [$layer], $biomes[$y]);
		}
		$world->setChunk($chunkX, $chunkZ, new Chunk($subChunks, false));
	}

	public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
		//ores, trees and plants are generated natively by generateChunk()
		$chunk = $world->getChunk($chunkX, $chunkZ);
		$pieces = $this->structurePieces($chunkX, $chunkZ);
		if($chunk !== null && $pieces !== []){
			(new StructurePlacer($this->native, $this->dimension))->place($chunk, $chunkX, $chunkZ, $pieces);
		}
	}

	public function getMcVersion() : int{
		return $this->mcVersion;
	}

	public function getDimension() : int{
		return $this->dimension;
	}

	public function isSlimeChunk(int $chunkX, int $chunkZ) : bool{
		return $this->native->isSlimeChunk($chunkX, $chunkZ);
	}

	/**
	 * Pieces of every structure near the chunk. Template-based structures require
	 * fetched templates; procedural structures generate even without them.
	 *
	 * @return list<PlacedPiece>
	 */
	public function structurePieces(int $chunkX, int $chunkZ) : array{
		$library = StructureLibrary::get();
		if($this->planner === null || $library !== $this->library){
			$this->library = $library;
			$this->planner = new StructurePlanner($library, $this->native, $this->seed);
		}
		$structures = $this->native->getStructuresForChunk($chunkX, $chunkZ);
		if($this->dimension === \Cubiomes\DIM_OVERWORLD){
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
		}
		$pieces = [];
		foreach($structures as $structure){
			foreach($this->planner->plan($structure) as $piece){
				if($piece->intersectsChunk($chunkX, $chunkZ)){
					$pieces[] = $piece;
				}
			}
		}
		return $pieces;
	}
}
