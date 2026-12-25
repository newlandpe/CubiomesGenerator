<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use pocketmine\block\Block;
use pocketmine\item\Item;
use pocketmine\world\format\Chunk;
use function abs;

/** Answers which blocks of placed pieces need tile data. */
final class TileQuery{

	private const MIN_Y = Chunk::MIN_SUBCHUNK_INDEX << 4;

	private const MAX_Y = ((Chunk::MAX_SUBCHUNK_INDEX + 1) << 4) - 1;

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
}
