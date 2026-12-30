<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\generator;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\StructurePlanner;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\placement\StructurePlacer;
use Newlandpe\CubiomesGenerator\structure\source\EndStructureSource;
use Newlandpe\CubiomesGenerator\structure\source\NetherStructureSource;
use Newlandpe\CubiomesGenerator\structure\source\StructureSource;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use Newlandpe\CubiomesGenerator\tree\TreePlacer;
use Newlandpe\CubiomesGenerator\vegetation\VegetationLibrary;
use Newlandpe\CubiomesGenerator\vegetation\VegetationPlacer;
use pocketmine\block\Block;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\SubChunk;
use pocketmine\world\generator\Generator;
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

	private readonly StructureSource $source;
	private readonly StructurePlacer $placer;
	private readonly ?TreePlacer $treePlacer;
	private readonly ?VegetationPlacer $vegetationPlacer;
	private ?EndStructureSource $endSource = null;
	private ?StructurePlanner $planner = null;
	private ?StructureLibrary $library = null;

	public function __construct(int $seed, string $preset, int $dimension){
		parent::__construct($seed, $preset);
		$this->mcVersion = GeneratorPreset::parseVersion($preset);
		$this->flags = GeneratorPreset::parseFlags($preset);
		$this->dimension = $dimension;
		$this->native = new WorldGenerator($seed, BlockStateMap::create(), $this->mcVersion, $dimension, $this->flags);
		$this->source = $this->createStructureSource();
		$this->placer = new StructurePlacer($this->native, $dimension, $seed);
		$this->treePlacer = ($dimension === \Cubiomes\DIM_OVERWORLD && TreeLibrary::get() !== null)
			? new TreePlacer($this->native, $seed, Dimension::minY($dimension), Dimension::maxY($dimension))
			: null;
		$this->vegetationPlacer = VegetationLibrary::get() !== null
			? new VegetationPlacer($this->native, $seed, $dimension, Dimension::minY($dimension), Dimension::maxY($dimension))
			: null;
	}

	protected function createStructureSource() : StructureSource{
		return new NetherStructureSource($this->native);
	}

	public function generateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
		$world->setChunk($chunkX, $chunkZ, $this->createChunk($chunkX, $chunkZ));
	}

	private function createChunk(int $chunkX, int $chunkZ) : Chunk{
		[$blocks, $biomes] = $this->native->generateChunk($chunkX, $chunkZ);

		$subChunks = [];
		foreach($blocks as $y => $layer){
			$palette = $layer->getPalette();
			$isAir = count($palette) === 1 && $palette[0] === Block::EMPTY_STATE_ID;
			$subChunks[$y] = new SubChunk(Block::EMPTY_STATE_ID, $isAir ? [] : [$layer], $biomes[$y]);
		}
		return new Chunk($subChunks, false);
	}

	public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
		//ores, trees and plants are generated natively by generateChunk()
		$chunk = $world->getChunk($chunkX, $chunkZ);
		if($chunk === null){
			return;
		}
		//trees and vegetation run first so structures always clear and overwrite them cleanly
		$this->treePlacer?->populate($chunk, $chunkX, $chunkZ, $this->planner());
		$this->vegetationPlacer?->populate($chunk, $chunkX, $chunkZ);
		$pieces = $this->structurePieces($chunkX, $chunkZ);
		if($pieces !== []){
			$this->placer->place($chunk, $chunkX, $chunkZ, $pieces);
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
		return ($this->endSource ??= $this->source instanceof EndStructureSource ? $this->source : new EndStructureSource($this->native))->fixedGateways();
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

	private function planner() : StructurePlanner{
		$library = StructureLibrary::get();
		if($this->planner === null || $library !== $this->library){
			$this->library = $library;
			$this->planner = new StructurePlanner($library, $this->native, $this->seed);
		}
		return $this->planner;
	}

	/**
	 * Pieces of every structure near the chunk. Template-based structures require
	 * fetched templates; procedural structures generate even without them.
	 *
	 * @return list<PlacedPiece>
	 */
	public function structurePieces(int $chunkX, int $chunkZ) : array{
		$planner = $this->planner();
		$pieces = [];
		foreach($this->source->near($chunkX, $chunkZ) as $structure){
			foreach($planner->plan($structure) as $piece){
				if($piece->intersectsChunk($chunkX, $chunkZ)){
					$pieces[] = $piece;
				}
			}
		}
		return $pieces;
	}

	/**
	 * Main-thread counterpart for the worker's block placement pass. PocketMine
	 * uses a separate generator instance in each async worker, so entity metadata
	 * from populateChunk() cannot be read by ChunkPopulateEvent.
	 *
	 * @param list<PlacedPiece> $pieces
	 * @return array{
	 *     minecarts: list<array{x: float, y: float, z: float, lootTable: string, lootSeed: int}>,
	 *     spawners: list<array{x: int, y: int, z: int, entity: string, pieceKey: string, minX: int, minY: int, minZ: int, maxX: int, maxY: int, maxZ: int}>
	 * }
	 */
	public function calculateMineshaftFeatures(int $chunkX, int $chunkZ, array $pieces) : array{
		foreach($pieces as $piece){
			if($piece->mineshaftData !== null){
				$chunk = $this->createChunk($chunkX, $chunkZ);
				$this->treePlacer?->populate($chunk, $chunkX, $chunkZ, $this->planner());
				$this->vegetationPlacer?->populate($chunk, $chunkX, $chunkZ);
				return $this->placer->place($chunk, $chunkX, $chunkZ, $pieces);
			}
		}
		return ["minecarts" => [], "spawners" => []];
	}
}
