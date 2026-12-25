<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\SubChunk;
use pocketmine\world\generator\Generator;
use function count;

/**
 * PocketMine-MP generator backed by ext-cubiomes in the Nether dimension.
 */
final class CubiomesNetherGenerator extends Generator{

	private WorldGenerator $native;

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset);
		$mcVersion = CubiomesWorldGenerator::parseVersion($preset);
		$this->native = new WorldGenerator($seed, CubiomesWorldGenerator::blockStateMap(), $mcVersion, \Cubiomes\DIM_NETHER);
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
		//terrain, biomes and ores are generated natively by generateChunk()
	}
}
