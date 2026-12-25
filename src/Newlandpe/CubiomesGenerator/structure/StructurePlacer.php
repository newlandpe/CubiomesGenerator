<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Coral;
use pocketmine\block\FloorCoralFan;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\SeaPickle;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use function abs;
use function max;
use function min;

/**
 * Writes the part of each piece which lies inside one chunk. Nothing outside
 * that chunk is read or written.
 */
final class StructurePlacer{

	private const SEA_LEVEL = 62;
	private const MIN_Y = Chunk::MIN_SUBCHUNK_INDEX << 4;
	private const MAX_Y = ((Chunk::MAX_SUBCHUNK_INDEX + 1) << 4) - 1;
	private const MAX_FOUNDATION = 24;
	private const MAX_CLEARING = 32;

	/** @var array<int, bool> */
	private array $open = [];
	private readonly int $minY;
	private readonly int $maxY;

	public function __construct(
		private readonly WorldGenerator $native,
		int $dimension = \Cubiomes\DIM_OVERWORLD
	){
		if($dimension === \Cubiomes\DIM_OVERWORLD){
			$this->minY = self::MIN_Y;
			$this->maxY = self::MAX_Y;
		}else{
			$this->minY = 0;
			$this->maxY = 127;
		}
	}

	/** @param list<PlacedPiece> $pieces */
	public function place(Chunk $chunk, int $chunkX, int $chunkZ, array $pieces) : void{
		$pieces = array_filter($pieces, static fn(PlacedPiece $p) => $p->intersectsChunk($chunkX, $chunkZ));
		//terrain work first, so that it never removes blocks of another piece
		foreach($pieces as $piece){
			if(($piece->flags & (PlacedPiece::CLEAR | PlacedPiece::FOUNDATION)) !== 0){
				$this->adaptTerrain($chunk, $chunkX, $chunkZ, $piece);
			}
		}
		$water = VanillaBlocks::WATER()->getStateId();
		$planks = VanillaBlocks::OAK_PLANKS()->getStateId();
		$wet = [];
		foreach($pieces as $piece){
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
				}elseif(($piece->flags & PlacedPiece::FLOOD) !== 0 && $id === Block::EMPTY_STATE_ID && $wy <= self::SEA_LEVEL){
					$id = $water;
				}
				if($wy >= $this->minY && $wy <= $this->maxY){
					$chunk->setBlockStateId($wx & 15, $wy, $wz & 15, $id);
					if(($piece->flags & PlacedPiece::FLOOD) !== 0 && $wy <= self::SEA_LEVEL && $this->needsWater($id)){
						$wet[$wy >> 4][] = [$wx & 15, $wy & 15, $wz & 15];
					}
				}
			}
		}
		foreach($wet as $subY => $positions){
			self::waterlog($chunk, $subY, $positions, $water);
		}
	}

	/** Coral and sea pickles die or leave a bubble of air without water in their own block. */
	private function needsWater(int $stateId) : bool{
		$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
		return $block instanceof Coral || $block instanceof FloorCoralFan || $block instanceof SeaPickle;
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

	/**
	 * Tile blocks of the pieces which lie in the chunk, at world coordinates.
	 *
	 * @param list<PlacedPiece> $pieces
	 * @return iterable<array{int, int, int, Block}>
	 */
	public static function tileBlocks(int $chunkX, int $chunkZ, array $pieces, int $minY = self::MIN_Y, int $maxY = self::MAX_Y) : iterable{
		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0 || !$piece->intersectsChunk($chunkX, $chunkZ)){
				continue;
			}
			foreach($piece->template->tileBlocks as $index => $block){
				[$x, $y, $z] = $piece->template->position($index);
				$wx = $piece->x + $x;
				$wy = $piece->y + $y;
				$wz = $piece->z + $z;
				if(($wx >> 4) === $chunkX && ($wz >> 4) === $chunkZ && $wy >= $minY && $wy <= $maxY){
					yield [$wx, $wy, $wz, $block];
				}
			}
		}
	}

	/**
	 * Preset inventory items stored in template NBT for the tile at world coordinates.
	 *
	 * @param list<PlacedPiece> $pieces
	 * @return array<int, Item>
	 */
	public static function tileItemsAt(int $wx, int $wy, int $wz, array $pieces) : array{
		$result = [];
		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0 || $piece->template->tileItems === []){
				continue;
			}
			$t = $piece->template;
			if($wx < $piece->x || $wx >= $piece->x + $t->sizeX
				|| $wy < $piece->y || $wy >= $piece->y + $t->sizeY
				|| $wz < $piece->z || $wz >= $piece->z + $t->sizeZ){
				continue;
			}
			$index = $t->index($wx - $piece->x, $wy - $piece->y, $wz - $piece->z);
			if(isset($t->tileItems[$index])){
				$result = $t->tileItems[$index];
			}
		}
		return $result;
	}

	/**
	 * The loot table which the template NBT names for the tile at world coordinates.
	 *
	 * @param list<PlacedPiece> $pieces
	 */
	public static function lootTableAt(int $wx, int $wy, int $wz, array $pieces) : ?string{
		$result = null;
		foreach($pieces as $piece){
			$t = $piece->template;
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0
				|| $wx < $piece->x || $wx >= $piece->x + $t->sizeX
				|| $wy < $piece->y || $wy >= $piece->y + $t->sizeY
				|| $wz < $piece->z || $wz >= $piece->z + $t->sizeZ){
				continue;
			}
			$result = $t->lootTables[$t->index($wx - $piece->x, $wy - $piece->y, $wz - $piece->z)] ?? $result;
		}
		return $result;
	}

	/**
	 * Finds chest loot metadata matching a placed chest at world coordinates.
	 *
	 * @param list<PlacedPiece> $pieces
	 * @return array{lootTable: string, lootSeed: int}|null
	 */
	public static function chestLootAt(int $wx, int $wz, array $pieces) : ?array{
		foreach($pieces as $piece){
			if($piece->chestLoot === []){
				continue;
			}
			if($wx < $piece->x || $wx >= $piece->x + $piece->template->sizeX
				|| $wz < $piece->z || $wz >= $piece->z + $piece->template->sizeZ){
				continue;
			}
			$best = null;
			$bestDist = PHP_INT_MAX;
			foreach($piece->chestLoot as $chest){
				if($chest["x"] === $wx && $chest["z"] === $wz){
					return ["lootTable" => $chest["lootTable"], "lootSeed" => $chest["lootSeed"]];
				}
				$dist = abs($chest["x"] - $wx) + abs($chest["z"] - $wz);
				if($dist < $bestDist){
					$bestDist = $dist;
					$best = ["lootTable" => $chest["lootTable"], "lootSeed" => $chest["lootSeed"]];
				}
			}
			if($best !== null){
				return $best;
			}
		}
		return null;
	}

	/** Whether a foundation has to fill this block. */
	private function isOpen(int $stateId) : bool{
		if(!isset($this->open[$stateId])){
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->open[$stateId] = $block->canBeReplaced() || $block instanceof Liquid || $block instanceof Leaves
				|| $block->getTypeId() === BlockTypeIds::SNOW_LAYER;
		}
		return $this->open[$stateId];
	}

	private function adaptTerrain(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		$t = $piece->template;
		$x0 = max($piece->x, $chunkX << 4);
		$x1 = min($piece->x + $t->sizeX - 1, ($chunkX << 4) + 15);
		$z0 = max($piece->z, $chunkZ << 4);
		$z1 = min($piece->z + $t->sizeZ - 1, ($chunkZ << 4) + 15);

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$x = $wx & 15;
				$z = $wz & 15;
				if(($piece->flags & PlacedPiece::CLEAR) !== 0){
					//cut the hillside (and overhanging foliage) above the piece
					$top = $piece->y + $t->sizeY;
					$limit = min($this->maxY, max($this->native->getSurfaceHeight($wx, $wz) + 8, $top + 4));
					for($y = max($top, $this->minY); $y <= min($limit, $top + self::MAX_CLEARING); ++$y){
						$chunk->setBlockStateId($x, $y, $z, Block::EMPTY_STATE_ID);
					}
				}
				if(($piece->flags & PlacedPiece::FOUNDATION) === 0 || $piece->foundation === null){
					continue;
				}
				//only under columns which have something solid in the lowest layer
				$floor = $t->blocks[$t->index($wx - $piece->x, 0, $wz - $piece->z)] ?? null;
				if($floor === null || $floor === Block::EMPTY_STATE_ID){
					continue;
				}
				for($y = $piece->y - 1; $y >= max($this->minY, $piece->y - self::MAX_FOUNDATION); --$y){
					if(!$this->isOpen($chunk->getBlockStateId($x, $y, $z))){
						break;
					}
					$chunk->setBlockStateId($x, $y, $z, $piece->foundation);
				}
			}
		}
	}
}
