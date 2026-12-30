<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use pocketmine\block\Block;
use pocketmine\block\BaseRail;
use pocketmine\block\BaseSign;
use pocketmine\block\BaseCoral;
use pocketmine\block\Candle;
use pocketmine\block\Chain;
use pocketmine\block\Chest;
use pocketmine\block\CopperGrate;
use pocketmine\block\EnderChest;
use pocketmine\block\Fence;
use pocketmine\block\FlowerPot;
use pocketmine\block\Ladder;
use pocketmine\block\Lantern;
use pocketmine\block\Leaves;
use pocketmine\block\MangroveRoots;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\SeaPickle;
use pocketmine\block\Slab;
use pocketmine\block\Stair;
use pocketmine\block\Thin;
use pocketmine\block\Trapdoor;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Wall;
use pocketmine\block\utils\SlabType;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use function max;

/**
 * Writes the part of each piece which lies inside one chunk. Nothing outside
 * that chunk is read or written.
 */
final class StructurePlacer{

	private const SEA_LEVEL = Dimension::SEA_LEVEL;

	private readonly int $minY;
	private readonly int $maxY;
	private readonly TerrainAdapter $terrain;
	private readonly MineshaftPiecePlacer $mineshaftPlacer;

	public function __construct(
		private readonly WorldGenerator $native,
		int $dimension = \Cubiomes\DIM_OVERWORLD,
		private readonly int $seed = 0
	){
		$this->minY = Dimension::minY($dimension);
		$this->maxY = Dimension::maxY($dimension);
		$this->terrain = new TerrainAdapter($native, $this->minY, $this->maxY);
		$this->mineshaftPlacer = new MineshaftPiecePlacer($native);
	}

	/**
	 * @param list<PlacedPiece> $pieces
	 * @return array{
	 *     minecarts: list<array{x: float, y: float, z: float, lootTable: string, lootSeed: int}>,
	 *     spawners: list<array{x: int, y: int, z: int, entity: string, pieceKey: string, minX: int, minY: int, minZ: int, maxX: int, maxY: int, maxZ: int}>
	 * }
	 */
	public function place(Chunk $chunk, int $chunkX, int $chunkZ, array $pieces) : array{
		$pieces = array_filter($pieces, static fn(PlacedPiece $p) => $p->intersectsChunk($chunkX, $chunkZ));
		//pass 1: foundations and sloped beard mounds
		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::FOUNDATION) !== 0){
				$this->terrain->adaptFoundation($chunk, $chunkX, $chunkZ, $piece);
			}
			if($piece->fillDownColumns !== []){
				$this->terrain->fillColumnsDown($chunk, $chunkX, $chunkZ, $piece);
			}
		}
		//pass 2: interior clearing, beveled slopes, and underground caverns
		foreach($pieces as $piece){
			if(($piece->flags & (PlacedPiece::CLEAR | PlacedPiece::BEARD_THIN | PlacedPiece::CARVE_CAVERN)) !== 0){
				$this->terrain->adaptClearing($chunk, $chunkX, $chunkZ, $piece);
			}
		}
		$water = VanillaBlocks::WATER()->getStateId();
		$floodKeepStates = [
			$water,
			VanillaBlocks::ICE()->getStateId(),
			VanillaBlocks::PACKED_ICE()->getStateId(),
			VanillaBlocks::BLUE_ICE()->getStateId(),
		];
		$planks = VanillaBlocks::OAK_PLANKS()->getStateId();
		$wet = [];
		$mineshaftRandoms = [];
		$minecarts = [];
		$spawners = [];
		$hasMineshaft = false;
		foreach($pieces as $piece){
			if($piece->mineshaftData !== null){
				$hasMineshaft = true;
				$data = $piece->mineshaftData;
				$key = (int) $data->mesa;
				$mineshaftRandoms[$key] ??= new \Newlandpe\CubiomesGenerator\structure\VanillaDecorationRandom(
					$this->seed,
					$chunkX,
					$chunkZ,
					$data->mesa ? 2 : 1,
					3
				);
				$this->mineshaftPlacer->place($chunk, $chunkX, $chunkZ, $piece, $mineshaftRandoms[$key], $minecarts, $spawners);
				continue;
			}
			$t = $piece->template;
			foreach($t->blocks as $index => $id){
				[$x, $y, $z] = $t->position($index);
				$wx = $piece->x + $x;
				$wz = $piece->z + $z;
				if(($wx >> 4) !== $chunkX || ($wz >> 4) !== $chunkZ){
					continue;
				}
				$wy = $piece->y + $y;
				if(($piece->flags & PlacedPiece::TERRAIN) !== 0){
					if($id === Block::EMPTY_STATE_ID){
						continue;
					}
					$surface = $this->native->getSurfaceHeight($wx, $wz);
					if($surface < self::SEA_LEVEL && $y === 0){
						$id = $planks; //streets cross water as a boardwalk
					}
					$wy = max($surface, self::SEA_LEVEL) + $y;
				}elseif(($piece->flags & PlacedPiece::KEEP_AIR) !== 0 && $id === Block::EMPTY_STATE_ID){
					continue;
				}
				$insideFlood = ($piece->flags & PlacedPiece::FLOOD) !== 0 && $wy <= self::SEA_LEVEL;
				$existing = $insideFlood && $wy >= $this->minY && $wy <= $this->maxY
					? $chunk->getBlockStateId($wx & 15, $wy, $wz & 15)
					: null;
				if($insideFlood && $id === Block::EMPTY_STATE_ID){
					if($existing !== null && in_array($existing, $floodKeepStates, true)){
						continue;
					}
					$id = $water;
				}
				if($wy >= $this->minY && $wy <= $this->maxY){
					$subY = $wy >> 4;
					$positionKey = (($wx & 15) << 8) | (($wy & 15) << 4) | ($wz & 15);
					unset($wet[$subY][$positionKey]);
					$chunk->setBlockStateId($wx & 15, $wy, $wz & 15, $id);
					if($insideFlood && $this->needsWater($id, $existing === $water)){
						$wet[$subY][$positionKey] = [$wx & 15, $wy & 15, $wz & 15];
					}
				}
			}
		}
		foreach($wet as $subY => $positions){
			self::waterlog($chunk, $subY, array_values($positions), $water);
		}
		if($hasMineshaft){
			$this->mineshaftPlacer->finalizeChunk($chunk);
		}
		return ["minecarts" => $minecarts, "spawners" => $spawners];
	}

	/** Waterlog water-capable blocks placed into existing water; coral and sea pickles always need water. */
	private function needsWater(int $stateId, bool $existingWasWater) : bool{
		$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
		if($block instanceof BaseCoral || $block instanceof SeaPickle){
			return true;
		}
		if(!$existingWasWater){
			return false;
		}
		return $block instanceof BaseRail
			|| $block instanceof BaseSign
			|| $block instanceof Candle
			|| $block instanceof Chain
			|| $block instanceof Chest
			|| $block instanceof CopperGrate
			|| $block instanceof EnderChest
			|| $block instanceof Fence
			|| $block instanceof FlowerPot
			|| $block instanceof Ladder
			|| $block instanceof Lantern
			|| $block instanceof Leaves
			|| $block instanceof MangroveRoots
			|| ($block instanceof Slab && $block->getSlabType() !== SlabType::DOUBLE)
			|| $block instanceof Stair
			|| $block instanceof Thin
			|| $block instanceof Trapdoor
			|| $block instanceof Wall;
	}

	/**
	 * Puts water into the second block layer, which Chunk has no setter for.
	 *
	 * @param list<array{int, int, int}> $positions
	 */
	private static function waterlog(Chunk $chunk, int $subY, array $positions, int $water) : void{
		$old = $chunk->getSubChunk($subY);
		$layers = $old->getBlockLayers();
		$layers[1] ??= new PalettedBlockArray($old->getEmptyBlockId());
		foreach($positions as [$x, $y, $z]){
			$layers[1]->set($x, $y, $z, $water);
		}
		$chunk->setSubChunk($subY, new SubChunk($old->getEmptyBlockId(), $layers, $old->getBiomeArray()));
	}
}
