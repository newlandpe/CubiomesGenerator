<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Stair;
use pocketmine\block\Thin;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Wall;
use pocketmine\block\utils\StairShape;
use pocketmine\block\utils\SupportType;
use pocketmine\block\utils\WallConnectionType;
use pocketmine\math\Facing;
use pocketmine\world\World;
use function count;
use function max;
use function min;

/**
 * Recomputes neighbor-dependent block states (stair corners and fence, wall,
 * glass pane, and iron bar connections) for freshly populated structure chunks
 * without triggering physics updates.
 */
final class StructureConnector{

	/** @var array<int, bool> */
	private static array $connectableCache = [];

	private static function isConnectable(int $stateId) : bool{
		if(!isset(self::$connectableCache[$stateId])){
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			self::$connectableCache[$stateId] = $block instanceof Stair
				|| $block instanceof Fence
				|| $block instanceof Wall
				|| $block instanceof Thin;
		}
		return self::$connectableCache[$stateId];
	}

	private static function side(World $world, int $x, int $y, int $z, int $facing, int $minY, int $maxY) : Block{
		[$dx, $dy, $dz] = Facing::OFFSET[$facing];
		$nx = $x + $dx;
		$ny = $y + $dy;
		$nz = $z + $dz;
		if($ny < $minY || $ny > $maxY || !$world->isChunkLoaded($nx >> 4, $nz >> 4)){
			return VanillaBlocks::AIR();
		}
		return $world->getBlockAt($nx, $ny, $nz);
	}

	/** @param list<PlacedPiece> $pieces */
	public static function connectChunk(World $world, int $chunkX, int $chunkZ, array $pieces, int $minY, int $maxY) : void{
		/** @var array<string, array{int, int, int}> $targets */
		$targets = [];

		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0 || !$piece->intersectsChunk($chunkX, $chunkZ)){
				continue;
			}
			if($piece->mineshaftData !== null){
				$minX = max($chunkX << 4, $piece->x);
				$maxX = min(($chunkX << 4) + 15, $piece->x + $piece->template->sizeX - 1);
				$minZ = max($chunkZ << 4, $piece->z);
				$maxZ = min(($chunkZ << 4) + 15, $piece->z + $piece->template->sizeZ - 1);
				$pieceMinY = max($minY, $piece->mineshaftData->minY);
				$pieceMaxY = min($maxY, $piece->mineshaftData->maxY);
				for($x = $minX; $x <= $maxX; ++$x){
					for($z = $minZ; $z <= $maxZ; ++$z){
						for($y = $pieceMinY; $y <= $pieceMaxY; ++$y){
							if(!($world->getBlockAt($x, $y, $z) instanceof Fence)){
								continue;
							}
							$targets["$x:$y:$z"] = [$x, $y, $z];
							foreach([Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST] as $face){
								[$dx, , $dz] = Facing::OFFSET[$face];
								$nx = $x + $dx;
								$nz = $z + $dz;
								if((($nx >> 4) !== $chunkX || ($nz >> 4) !== $chunkZ) && $world->isChunkLoaded($nx >> 4, $nz >> 4)){
									$targets["$nx:$y:$nz"] = [$nx, $y, $nz];
								}
							}
						}
					}
				}
				continue;
			}
			$t = $piece->template;
			foreach($t->blocks as $index => $id){
				if(!self::isConnectable($id)){
					continue;
				}
				[$x, $y, $z] = $t->position($index);
				$wx = $piece->x + $x;
				$wy = $piece->y + $y;
				$wz = $piece->z + $z;
				if(($wx >> 4) !== $chunkX || ($wz >> 4) !== $chunkZ || $wy < $minY || $wy > $maxY){
					continue;
				}
				$targets["$wx:$wy:$wz"] = [$wx, $wy, $wz];

				$lx = $wx & 15;
				$lz = $wz & 15;
				if($lx === 0 && $world->isChunkLoaded(($wx - 1) >> 4, $wz >> 4)){
					$nx = $wx - 1;
					$targets["$nx:$wy:$wz"] = [$nx, $wy, $wz];
				}elseif($lx === 15 && $world->isChunkLoaded(($wx + 1) >> 4, $wz >> 4)){
					$nx = $wx + 1;
					$targets["$nx:$wy:$wz"] = [$nx, $wy, $wz];
				}
				if($lz === 0 && $world->isChunkLoaded($wx >> 4, ($wz - 1) >> 4)){
					$nz = $wz - 1;
					$targets["$wx:$wy:$nz"] = [$wx, $wy, $nz];
				}elseif($lz === 15 && $world->isChunkLoaded($wx >> 4, ($wz + 1) >> 4)){
					$nz = $wz + 1;
					$targets["$wx:$wy:$nz"] = [$wx, $wy, $nz];
				}
			}
		}

		foreach($targets as [$wx, $wy, $wz]){
			$block = $world->getBlockAt($wx, $wy, $wz);
			if(!($block instanceof Stair || $block instanceof Fence || $block instanceof Wall || $block instanceof Thin)){
				continue;
			}
			$oldState = $block->getStateId();
			$updated = clone $block;

			if($updated instanceof Stair){
				$facing = $updated->getFacing();
				$upsideDown = $updated->isUpsideDown();
				$clockwise = Facing::rotateY($facing, true);
				$back = self::side($world, $wx, $wy, $wz, $facing, $minY, $maxY);
				$front = self::side($world, $wx, $wy, $wz, Facing::opposite($facing), $minY, $maxY);
				if($back instanceof Stair && $back->isUpsideDown() === $upsideDown && Facing::axis($back->getFacing()) !== Facing::axis($facing)){
					$shape = $back->getFacing() === $clockwise ? StairShape::OUTER_RIGHT : StairShape::OUTER_LEFT;
				}elseif($front instanceof Stair && $front->isUpsideDown() === $upsideDown && Facing::axis($front->getFacing()) !== Facing::axis($facing)){
					$shape = $front->getFacing() === $clockwise ? StairShape::INNER_RIGHT : StairShape::INNER_LEFT;
				}else{
					$shape = StairShape::STRAIGHT;
				}
				$updated->setShape($shape);
			}elseif($updated instanceof Fence){
				foreach([Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST] as $face){
					$side = self::side($world, $wx, $wy, $wz, $face, $minY, $maxY);
					$connected = $side::class === $updated::class
						|| $side instanceof FenceGate
						|| $side->getSupportType(Facing::opposite($face)) === SupportType::FULL;
					$updated->setConnectedAt($face, $connected);
				}
			}elseif($updated instanceof Thin){
				foreach([Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST] as $face){
					$side = self::side($world, $wx, $wy, $wz, $face, $minY, $maxY);
					$connected = $side instanceof Thin
						|| $side instanceof Wall
						|| $side->getSupportType(Facing::opposite($face)) === SupportType::FULL;
					$updated->setConnectedAt($face, $connected);
				}
			}else{
				/** @var array<2|3|4|5, WallConnectionType> $connections */
				$connections = [];
				foreach([Facing::NORTH, Facing::EAST, Facing::SOUTH, Facing::WEST] as $face){
					$side = self::side($world, $wx, $wy, $wz, $face, $minY, $maxY);
					if($side instanceof Wall
						|| $side instanceof FenceGate
						|| $side instanceof Thin
						|| $side->getSupportType(Facing::opposite($face)) === SupportType::FULL){
						$connections[$face] = WallConnectionType::SHORT;
					}
				}
				$updated->setConnections($connections);
				$above = self::side($world, $wx, $wy, $wz, Facing::UP, $minY, $maxY);
				$straight = count($connections) === 2 && (
					(isset($connections[Facing::NORTH]) && isset($connections[Facing::SOUTH]))
					|| (isset($connections[Facing::EAST]) && isset($connections[Facing::WEST]))
				);
				$updated->setPost($above->getTypeId() !== BlockTypeIds::AIR || !$straight);
			}

			if($updated->getStateId() !== $oldState){
				$world->setBlockAt($wx, $wy, $wz, $updated, false);
			}
		}
	}
}
