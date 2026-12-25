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
	protected int $flags;
	private ?StructurePlanner $planner = null;
	private ?StructureLibrary $library = null;
	/** @var list<array{x: int, z: int}>|null */
	private ?array $strongholds = null;
	/** @var list<array{x: int, z: int}>|null */
	private ?array $fixedEndGateways = null;

	public function __construct(int $seed, string $preset, int $dimension){
		parent::__construct($seed, $preset);
		$this->mcVersion = CubiomesWorldGenerator::parseVersion($preset);
		$this->flags = CubiomesWorldGenerator::parseFlags($preset);
		$this->dimension = $dimension;
		$this->native = new WorldGenerator($seed, CubiomesWorldGenerator::blockStateMap(), $this->mcVersion, $dimension, $this->flags);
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

	public function getFlags() : int{
		return $this->flags;
	}

	public function isSlimeChunk(int $chunkX, int $chunkZ) : bool{
		return $this->native->isSlimeChunk($chunkX, $chunkZ);
	}

	/** @return list<array{x: int, z: int}> */
	public function getFixedEndGateways() : array{
		return $this->fixedEndGateways ??= $this->native->getFixedEndGateways();
	}

	/** @return array{chunkX: int, chunkZ: int, x: int, z: int} */
	public function getLinkedEndGateway(int $srcX, int $srcZ) : array{
		return $this->native->getLinkedEndGateway($srcX, $srcZ);
	}

	/** @return array{small: int, church: int, library: int, woodHut: int, butcher: int, farmLarge: int, farmSmall: int, blacksmith: int, large: int} */
	public function getVillageHouseList(int $chunkX, int $chunkZ) : array{
		return $this->native->getVillageHouseList($chunkX, $chunkZ);
	}

	/**
	 * @param list<int> $required
	 * @param list<int> $excluded
	 * @param list<int> $matchAny
	 */
	public function checkForBiomes(int $x, int $z, int $w, int $h, array $required, array $excluded = [], array $matchAny = [], int $scale = 4, int $y = 0) : bool{
		return $this->native->checkForBiomes($x, $z, $w, $h, $required, $excluded, $matchAny, $scale, $y);
	}

	/** @return list<array{x: int, z: int, size: int}> */
	public function getBiomeCenters(int $x, int $z, int $w, int $h, int $biomeId, int $minSize = 1, int $tolerance = 1, int $limit = 64) : array{
		return $this->native->getBiomeCenters($x, $z, $w, $h, $biomeId, $minSize, $tolerance, $limit);
	}

	/** @param list<int> $targetBiomes */
	public function monteCarloBiomes(int $x, int $z, int $w, int $h, array $targetBiomes, float $coverage, float $confidence = 0.95, int $scale = 4, int $y = 0) : bool{
		return $this->native->monteCarloBiomes($x, $z, $w, $h, $targetBiomes, $coverage, $confidence, $scale, $y);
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
		}elseif($this->dimension === \Cubiomes\DIM_END){
			$cx = ($chunkX << 4) + 8;
			$cz = ($chunkZ << 4) + 8;
			foreach($this->getFixedEndGateways() as $gw){
				if(abs($gw["x"] - $cx) <= 16 && abs($gw["z"] - $cz) <= 16){
					$structures[] = ["type" => "end_gateway", "x" => $gw["x"], "z" => $gw["z"], "fixed" => true];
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
