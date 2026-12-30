<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use Newlandpe\CubiomesGenerator\structure\template\BlockRotator;
use Newlandpe\CubiomesGenerator\structure\VanillaDecorationRandom;
use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\Fence;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\SupportType;
use pocketmine\math\Facing;
use pocketmine\world\format\Chunk;

/** Runs the 1.21.1 mineshaft post-process against the generated chunk. */
final class MineshaftPiecePlacer{
	private const CHEST_MINECART_LOOT = "minecraft:chests/abandoned_mineshaft";

	private ?Chunk $heightmapChunk = null;
	/** @var array<int, int> */
	private array $oceanFloorHeightmap = [];

	private readonly int $air;
	private readonly int $caveAir;
	private readonly int $chain;
	private readonly int $web;
	private readonly int $spawner;
	private readonly int $railNorthSouth;
	private readonly int $railEastWest;
	private readonly int $torchNorth;
	private readonly int $torchSouth;

	public function __construct(private readonly WorldGenerator $native){
		$this->air = Block::EMPTY_STATE_ID;
		$this->caveAir = self::state("minecraft:cave_air", VanillaBlocks::AIR());
		$this->web = VanillaBlocks::COBWEB()->getStateId();
		$this->spawner = self::state("minecraft:spawner", VanillaBlocks::OAK_PLANKS());
		$this->chain = self::state("minecraft:iron_chain", VanillaBlocks::CHAIN(), ["axis" => "y"]);
		$this->railNorthSouth = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "north_south"]);
		$this->railEastWest = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "east_west"]);
		$this->torchNorth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "north"]);
		$this->torchSouth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "south"]);
	}

	/**
	 * @param list<array{x: float, y: float, z: float, lootTable: string, lootSeed: int}> $minecarts
	 * @param list<array{x: int, y: int, z: int, entity: string, pieceKey: string, minX: int, minY: int, minZ: int, maxX: int, maxY: int, maxZ: int}>|null $spawners
	 */
	public function place(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, VanillaDecorationRandom $random, array &$minecarts, ?array &$spawners = null) : void{
		$data = $piece->mineshaftData;
		if($data === null){
			return;
		}
		$this->prepareOceanFloorHeightmap($chunk);
		if($this->isInvalidLocation($chunk, $chunkX, $chunkZ, $piece, $data)){
			return;
		}
		$isRoom = $data->type === 2;
		$isCrossing = $data->type === 1;
		$isStairs = $data->type === 3;
		$wood = $data->mesa ? "dark_oak" : "oak";
		$planks = self::state("minecraft:" . $wood . "_planks", VanillaBlocks::OAK_PLANKS());
		$log = self::state("minecraft:" . $wood . "_log", VanillaBlocks::OAK_LOG(), ["axis" => "y"]);
		$fence = self::state("minecraft:" . $wood . "_fence", VanillaBlocks::OAK_FENCE());
		$fenceWest = self::state("minecraft:" . $wood . "_fence", VanillaBlocks::OAK_FENCE(), ["west" => "true"]);
		$fenceEast = self::state("minecraft:" . $wood . "_fence", VanillaBlocks::OAK_FENCE(), ["east" => "true"]);
		[$x0, $y0, $z0] = [$piece->x, $data->minY, $piece->z];
		[$x1, $y1, $z1] = [$piece->x + $piece->template->sizeX - 1, $data->maxY, $piece->z + $piece->template->sizeZ - 1];

		if($isRoom){
			$this->boxWorld($chunk, $chunkX, $chunkZ, $x0, $y0 + 1, $z0, $x1, min($y0 + 3, $y1), $z1, $this->caveAir, $data);
			foreach($data->entrances as [$ex0, $ey0, $ez0, $ex1, $ey1, $ez1]){
				$this->boxWorld($chunk, $chunkX, $chunkZ, $ex0, $ey1 - 2, $ez0, $ex1, $ey1, $ez1, $this->caveAir, $data);
			}
			$dx = $x1 - $x0 + 1;
			$dy = $y1 - ($y0 + 4) + 1;
			$dz = $z1 - $z0 + 1;
			if($dy > 0){
				$centerX = $dx / 2.0;
				$centerZ = $dz / 2.0;
				for($wy = $y0 + 4; $wy <= $y1; ++$wy){
					$ny = ($wy - ($y0 + 4)) / $dy;
					for($wx = $x0; $wx <= $x1; ++$wx){
						$nx = ($wx - $x0 - $centerX) / ($dx * 0.5);
						for($wz = $z0; $wz <= $z1; ++$wz){
							$nz = ($wz - $z0 - $centerZ) / ($dz * 0.5);
							if($nx * $nx + $ny * $ny + $nz * $nz <= 1.05){
								$this->setWorld($chunk, $chunkX, $chunkZ, $wx, $wy, $wz, $this->caveAir, $data);
							}
						}
					}
				}
			}
			return;
		}

		if($isCrossing){
			$twoFloored = $data->twoFloored;
			if($twoFloored){
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0 + 1, $y0, $z0, $x1 - 1, $y0 + 2, $z1, $this->caveAir, $data);
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0, $y0, $z0 + 1, $x1, $y0 + 2, $z1 - 1, $this->caveAir, $data);
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0 + 1, $y1 - 2, $z0, $x1 - 1, $y1, $z1, $this->caveAir, $data);
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0, $y1 - 2, $z0 + 1, $x1, $y1, $z1 - 1, $this->caveAir, $data);
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0 + 1, $y0 + 3, $z0 + 1, $x1 - 1, $y0 + 3, $z1 - 1, $this->caveAir, $data);
			}else{
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0 + 1, $y0, $z0, $x1 - 1, $y1, $z1, $this->caveAir, $data);
				$this->boxWorld($chunk, $chunkX, $chunkZ, $x0, $y0, $z0 + 1, $x1, $y1, $z1 - 1, $this->caveAir, $data);
			}
			foreach([[$x0 + 1, $z0 + 1], [$x0 + 1, $z1 - 1], [$x1 - 1, $z0 + 1], [$x1 - 1, $z1 - 1]] as [$wx, $wz]){
				if(!$this->isAir($this->getWorld($chunk, $chunkX, $chunkZ, $wx, $y1 + 1, $wz))){
					$this->boxWorld($chunk, $chunkX, $chunkZ, $wx, $y0, $wz, $wx, $y1, $wz, $planks, $data);
				}
			}
			for($wx = $x0; $wx <= $x1; ++$wx){
				for($wz = $z0; $wz <= $z1; ++$wz){
					$this->setPlanksWorld($chunk, $chunkX, $chunkZ, $wx, $y0 - 1, $wz, $planks, $data);
				}
			}
			return;
		}

		if($isStairs){
			$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 5, 0, 2, 7, 1, $this->caveAir);
			$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 0, 7, 2, 2, 8, $this->caveAir);
			for($i = 0; $i < 5; ++$i){
				$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 5 - $i - ($i < 4 ? 1 : 0), 2 + $i, 2, 7 - $i, 2 + $i, $this->caveAir);
			}
			return;
		}

		$this->corridor($chunk, $chunkX, $chunkZ, $piece, $data, $random, $planks, $log, $fence, $fenceWest, $fenceEast, $minecarts, $spawners);
	}

	public function finalizeChunk(Chunk $chunk) : void{
		$registry = RuntimeBlockStateRegistry::getInstance();
		$minY = Chunk::MIN_SUBCHUNK_INDEX * 16;
		$maxY = ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1;
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				for($y = $minY; $y <= $maxY; ++$y){
					$block = $registry->fromStateId($chunk->getBlockStateId($x, $y, $z));
					if(!$block instanceof Fence){
						continue;
					}
					foreach([[Facing::EAST, 1, 0, 0, Facing::WEST], [Facing::NORTH, 0, 0, -1, Facing::SOUTH], [Facing::SOUTH, 0, 0, 1, Facing::NORTH], [Facing::WEST, -1, 0, 0, Facing::EAST]] as [$facing, $dx, $dy, $dz, $neighborFace]){
						$neighborX = $x + $dx;
						$neighborZ = $z + $dz;
						if($neighborX < 0 || $neighborX >= 16 || $neighborZ < 0 || $neighborZ >= 16){
							continue;
						}
						$neighbor = $registry->fromStateId($chunk->getBlockStateId($neighborX, $y + $dy, $neighborZ));
						$connected = $neighbor instanceof Fence || $this->hasFullSupport($neighbor->getStateId(), $neighborFace);
						$block->setConnectedAt($facing, $connected);
					}
					$chunk->setBlockStateId($x, $y, $z, $block->getStateId());
				}
			}
		}
	}

	/**
	 * @param list<array{x: float, y: float, z: float, lootTable: string, lootSeed: int}> $minecarts
	 * @param list<array{x: int, y: int, z: int, entity: string, pieceKey: string, minX: int, minY: int, minZ: int, maxX: int, maxY: int, maxZ: int}>|null $spawners
	 */
	private function corridor(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, VanillaDecorationRandom $random, int $planks, int $log, int $fence, int $fenceWest, int $fenceEast, array &$minecarts, ?array &$spawners) : void{
		$direction = $data->direction & 3;
		$length = ($direction === 1 || $direction === 3) ? $piece->template->sizeX : $piece->template->sizeZ;
		for($y = 0; $y <= 1; ++$y){
			for($x = 0; $x <= 2; ++$x){
				for($z = 0; $z < $length; ++$z){
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z, $this->caveAir);
				}
			}
		}
		for($x = 0; $x <= 2; ++$x){
			for($z = 0; $z < $length; ++$z){
				if($random->nextFloat() <= 0.8){
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 2, $z, $this->caveAir);
				}
			}
		}
		if($data->spider){
			for($y = 0; $y <= 1; ++$y){
				for($x = 0; $x <= 2; ++$x){
					for($z = 0; $z < $length; ++$z){
						if($random->nextFloat() <= 0.6 && $this->isInteriorLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z)){
							$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z, $this->web);
						}
					}
				}
			}
		}

		$sections = intdiv($length, 5);
		$spiderPlaced = false;
		for($section = 0; $section < $sections; ++$section){
			$z = 2 + $section * 5;
			$supported = true;
			for($x = 0; $x <= 2; ++$x){
				if($this->isAirLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 3, $z)){
					$supported = false;
					break;
				}
			}
			if($supported){
				$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 0, $z, 0, 1, $z, $fenceWest);
				$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 2, 0, $z, 2, 1, $z, $fenceEast);
				if($random->nextBoundedInt(4) === 0){
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 2, $z, $planks);
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 2, 2, $z, $planks);
				}else{
					$this->boxLocal($chunk, $chunkX, $chunkZ, $piece, $data, 0, 2, $z, 2, 2, $z, $planks);
					if($random->nextFloat() < 0.05){
						$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 2, $z - 1, $this->torchSouth);
					}
					if($random->nextFloat() < 0.05){
						$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 2, $z + 1, $this->torchNorth);
					}
				}
			}
			foreach([[0.1, 0, -1], [0.1, 2, -1], [0.1, 0, 1], [0.1, 2, 1], [0.05, 0, -2], [0.05, 2, -2], [0.05, 0, 2], [0.05, 2, 2]] as [$chance, $x, $dz]){
				$webZ = $z + $dz;
				if($this->isInteriorLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 2, $webZ)
					&& $random->nextFloat() < $chance
					&& $this->hasSturdyNeighboursLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 2, $webZ)){
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 2, $webZ, $this->web);
				}
			}
			$this->tryChestMinecart($chunk, $chunkX, $chunkZ, $piece, $data, $random, 2, $z - 1, $minecarts);
			$this->tryChestMinecart($chunk, $chunkX, $chunkZ, $piece, $data, $random, 0, $z + 1, $minecarts);
			if($data->spider && !$spiderPlaced){
				$spiderZ = $z - 1 + $random->nextBoundedInt(3);
				if($this->insideLocalChunk($chunkX, $chunkZ, $piece, $data, 1, 0, $spiderZ)
					&& $this->isInteriorLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 0, $spiderZ)){
					[$spawnerX, $spawnerY, $spawnerZ] = $this->worldPosition($piece, $data, 1, 0, $spiderZ);
					if($spawners !== null){
						$spawners[] = [
							"x" => $spawnerX,
							"y" => $spawnerY,
							"z" => $spawnerZ,
							"entity" => "minecraft:cave_spider",
							"pieceKey" => $this->pieceKey($piece, $data),
							"minX" => $piece->x,
							"minY" => $data->minY,
							"minZ" => $piece->z,
							"maxX" => $piece->x + $piece->template->sizeX - 1,
							"maxY" => $data->maxY,
							"maxZ" => $piece->z + $piece->template->sizeZ - 1,
						];
					}else{
						//Direct placer probes without a main-thread state store still model the block.
						$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 0, $spiderZ, $this->spawner);
					}
					$spiderPlaced = true;
				}
			}
		}

		for($x = 0; $x <= 2; ++$x){
			for($z = 0; $z < $length; ++$z){
				$this->setPlanksLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, -1, $z, $planks);
			}
		}
		$this->doubleSupport($chunk, $chunkX, $chunkZ, $piece, $data, $log, $fence, 2);
		if($sections > 1){
			$this->doubleSupport($chunk, $chunkX, $chunkZ, $piece, $data, $log, $fence, $length - 2);
		}
		if($data->rails){
			$rail = $this->railNorthSouth;
			for($z = 0; $z < $length; ++$z){
				$floor = $this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, -1, $z);
				if(!$this->isAir($floor) && $this->isOpaqueFullCube($floor)){
					$chance = $this->isInteriorLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 0, $z) ? 0.7 : 0.9;
					if($random->nextFloat() < $chance){
						$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, 1, 0, $z, $rail);
					}
				}
			}
		}
	}

	/** @param list<array{x: float, y: float, z: float, lootTable: string, lootSeed: int}> $minecarts */
	private function tryChestMinecart(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, VanillaDecorationRandom $random, int $x, int $z, array &$minecarts) : void{
		if($random->nextBoundedInt(100) !== 0 || !$this->insideLocalChunk($chunkX, $chunkZ, $piece, $data, $x, 0, $z)){
			return;
		}
		$here = $this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 0, $z);
		$below = $this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, -1, $z);
		if(!$this->isAir($here) || $this->isAir($below)){
			return;
		}
		$shape = $random->nextBoolean() ? $this->railNorthSouth : $this->railEastWest;
		$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, 0, $z, $shape);
		$lootSeed = $random->nextLongValue();
		[$worldX, $worldY, $worldZ] = $this->worldPosition($piece, $data, $x, 0, $z);
		$minecarts[] = [
			"x" => $worldX + 0.5,
			"y" => $worldY + 0.0625,
			"z" => $worldZ + 0.5,
			"lootTable" => self::CHEST_MINECART_LOOT,
			"lootSeed" => $lootSeed,
		];
	}

	private function doubleSupport(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $log, int $fence, int $z) : void{
		foreach([0, 2] as $x){
			if($this->name($this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, -1, $z)) === ($data->mesa ? "minecraft:dark_oak_planks" : "minecraft:oak_planks")){
				$this->pillarOrChain($chunk, $chunkX, $chunkZ, $piece, $data, $x, -1, $z, $log, $fence);
			}
		}
	}

	private function pieceKey(PlacedPiece $piece, MineshaftPieceData $data) : string{
		return implode(":", [
			$data->startX,
			$data->startZ,
			$data->type,
			$piece->x,
			$data->minY,
			$piece->z,
			$piece->template->sizeX,
			$data->maxY - $data->minY + 1,
			$piece->template->sizeZ,
		]);
	}

	private function pillarOrChain(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z, int $log, int $fence) : void{
		if(!$this->insideLocalChunk($chunkX, $chunkZ, $piece, $data, $x, $y, $z)){
			return;
		}
		$belowActive = $aboveActive = true;
		for($distance = 1; $belowActive || $aboveActive; ++$distance){
			if($belowActive){
				$state = $this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y - $distance, $z);
				$replaceable = $this->isReplaceable($state) && $this->name($state) !== "minecraft:lava";
				if(!$replaceable && $this->hasFullSupport($state, Facing::UP)){
					for($fillY = $y - $distance + 1; $fillY < $y; ++$fillY){
						$this->setLocalUnconditionally($chunk, $chunkX, $chunkZ, $piece, $data, $x, $fillY, $z, $log);
					}
					return;
				}
				$belowActive = $distance <= 20 && $replaceable && $this->worldY($piece, $data, $x, $y - $distance, $z) > -63;
			}
			if($aboveActive){
				$state = $this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y + $distance, $z);
				$name = $this->name($state);
				$replaceable = $this->isReplaceable($state);
				if(!$replaceable && $this->hasFullSupport($state, Facing::DOWN) && !$this->isFalling($name)){
					$this->setLocalUnconditionally($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y + 1, $z, $fence);
					for($fillY = $y + 2; $fillY < $y + $distance; ++$fillY){
						$this->setLocalUnconditionally($chunk, $chunkX, $chunkZ, $piece, $data, $x, $fillY, $z, $this->chain);
					}
					return;
				}
				$aboveActive = $distance <= 50 && $replaceable && $this->worldY($piece, $data, $x, $y + $distance, $z) < 320;
			}
		}
	}

	private function setPlanksLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z, int $planks) : void{
		if($this->isInteriorLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z)
			&& !$this->hasFullSupport($this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z), Facing::UP)){
			$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z, $planks);
		}
	}

	private function hasSturdyNeighboursLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : bool{
		[$wx, $wy, $wz] = $this->worldPosition($piece, $data, $x, $y, $z);
		$count = 0;
		foreach([[1, 0, 0, Facing::WEST], [-1, 0, 0, Facing::EAST], [0, 1, 0, Facing::DOWN], [0, -1, 0, Facing::UP], [0, 0, 1, Facing::NORTH], [0, 0, -1, Facing::SOUTH]] as [$dx, $dy, $dz, $face]){
			$state = $this->getWorld($chunk, $chunkX, $chunkZ, $wx + $dx, $wy + $dy, $wz + $dz);
			if($this->hasFullSupport($state, $face) && ++$count >= 2){
				return true;
			}
		}
		return false;
	}

	private function isInteriorLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : bool{
		[$wx, $wy, $wz] = $this->worldPosition($piece, $data, $x, $y + 1, $z);
		if(!$this->insideChunk($chunkX, $chunkZ, $wx, $wz)){
			return false;
		}
		return $wy < ($this->oceanFloorHeightmap[(($wx & 15) << 4) | ($wz & 15)] ?? PHP_INT_MIN);
	}

	private function setLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z, int $state) : void{
		[$wx, $wy, $wz] = $this->worldPosition($piece, $data, $x, $y, $z);
		$this->setWorld($chunk, $chunkX, $chunkZ, $wx, $wy, $wz, $this->transformState($state, $data->direction), $data);
	}

	private function setLocalUnconditionally(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z, int $state) : void{
		[$wx, $wy, $wz] = $this->worldPosition($piece, $data, $x, $y, $z);
		$this->setWorldUnconditionally($chunk, $chunkX, $chunkZ, $wx, $wy, $wz, $this->transformState($state, $data->direction));
	}

	private function boxLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $state) : void{
		for($y = $y0; $y <= $y1; ++$y){
			for($x = $x0; $x <= $x1; ++$x){
				for($z = $z0; $z <= $z1; ++$z){
					$this->setLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z, $state);
				}
			}
		}
	}

	private function getLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : int{
		[$wx, $wy, $wz] = $this->worldPosition($piece, $data, $x, $y, $z);
		return $this->getWorld($chunk, $chunkX, $chunkZ, $wx, $wy, $wz);
	}

	private function isAirLocal(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : bool{
		return $this->isAir($this->getLocal($chunk, $chunkX, $chunkZ, $piece, $data, $x, $y, $z));
	}

	private function insideLocalChunk(int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : bool{
		[$wx, , $wz] = $this->worldPosition($piece, $data, $x, $y, $z);
		return $this->insideChunk($chunkX, $chunkZ, $wx, $wz);
	}

	/** @return array{int, int, int} */
	private function worldPosition(PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : array{
		$direction = $data->direction & 3;
		if($data->type === 0 || $data->type === 3){
			[$wx, $wz] = match($direction){
				0 => [$piece->x + $x, $piece->z + $piece->template->sizeZ - 1 - $z],
				1 => [$piece->x + $z, $piece->z + $x],
				2 => [$piece->x + $x, $piece->z + $z],
				default => [$piece->x + $piece->template->sizeX - 1 - $z, $piece->z + $x]
			};
			return [$wx, $piece->y + $y, $wz];
		}
		return [$piece->x + $x, $piece->y + $y, $piece->z + $z];
	}

	private function transformState(int $state, int $direction) : int{
		$direction &= 3;
		if($direction === 2 || $direction === 3){
			$state = BlockRotator::mirrorStateId($state, false);
		}
		if($direction === 1 || $direction === 3){
			$state = BlockRotator::rotateStateId($state, 1);
		}
		return $state;
	}

	private function boxWorld(Chunk $chunk, int $chunkX, int $chunkZ, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $state, MineshaftPieceData $data) : void{
		for($y = $y0; $y <= $y1; ++$y){
			for($x = $x0; $x <= $x1; ++$x){
				for($z = $z0; $z <= $z1; ++$z){
					$this->setWorld($chunk, $chunkX, $chunkZ, $x, $y, $z, $state, $data);
				}
			}
		}
	}

	private function setPlanksWorld(Chunk $chunk, int $chunkX, int $chunkZ, int $x, int $y, int $z, int $planks, MineshaftPieceData $data) : void{
		if($this->isUnderSeaWorld($chunkX, $chunkZ, $x, $y, $z)
			&& !$this->hasFullSupport($this->getWorld($chunk, $chunkX, $chunkZ, $x, $y, $z), Facing::UP)){
			$this->setWorld($chunk, $chunkX, $chunkZ, $x, $y, $z, $planks, $data);
		}
	}

	private function isUnderSeaWorld(int $chunkX, int $chunkZ, int $x, int $y, int $z) : bool{
		return $this->insideChunk($chunkX, $chunkZ, $x, $z)
			&& $y + 1 < ($this->oceanFloorHeightmap[(($x & 15) << 4) | ($z & 15)] ?? PHP_INT_MIN);
	}

	private function prepareOceanFloorHeightmap(Chunk $chunk) : void{
		if($this->heightmapChunk === $chunk){
			return;
		}
		$this->heightmapChunk = $chunk;
		$this->oceanFloorHeightmap = [];
		$minY = Chunk::MIN_SUBCHUNK_INDEX * 16;
		$maxY = ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1;
		$registry = RuntimeBlockStateRegistry::getInstance();
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$height = $minY;
				for($y = $maxY; $y >= $minY; --$y){
					if($registry->fromStateId($chunk->getBlockStateId($x, $y, $z))->isSolid()){
						$height = $y + 1;
						break;
					}
				}
				$this->oceanFloorHeightmap[($x << 4) | $z] = $height;
			}
		}
	}

	private function setWorld(Chunk $chunk, int $chunkX, int $chunkZ, int $x, int $y, int $z, int $state, MineshaftPieceData $data) : void{
		if(!$this->insideChunk($chunkX, $chunkZ, $x, $z) || $y < Chunk::MIN_SUBCHUNK_INDEX * 16 || $y > ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1){
			return;
		}
		$currentName = $this->name($chunk->getBlockStateId($x & 15, $y, $z & 15));
		$keep = $data->mesa
			? ["minecraft:dark_oak_planks", "minecraft:dark_oak_log", "minecraft:dark_oak_fence", "minecraft:iron_chain"]
			: ["minecraft:oak_planks", "minecraft:oak_log", "minecraft:oak_fence", "minecraft:iron_chain"];
		if(!in_array($currentName, $keep, true)){
			$this->writeBlock($chunk, $x & 15, $y, $z & 15, $state);
		}
	}

	private function setWorldUnconditionally(Chunk $chunk, int $chunkX, int $chunkZ, int $x, int $y, int $z, int $state) : void{
		if($this->insideChunk($chunkX, $chunkZ, $x, $z) && $y >= Chunk::MIN_SUBCHUNK_INDEX * 16 && $y <= ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1){
			$this->writeBlock($chunk, $x & 15, $y, $z & 15, $state);
		}
	}

	private function writeBlock(Chunk $chunk, int $x, int $y, int $z, int $state) : void{
		$oldState = $chunk->getBlockStateId($x, $y, $z);
		if($oldState === $state){
			return;
		}
		$chunk->setBlockStateId($x, $y, $z, $state);
		if($this->heightmapChunk !== $chunk){
			return;
		}

		$registry = RuntimeBlockStateRegistry::getInstance();
		$oldSolid = $registry->fromStateId($oldState)->isSolid();
		$newSolid = $registry->fromStateId($state)->isSolid();
		$heightIndex = ($x << 4) | $z;
		$height = $this->oceanFloorHeightmap[$heightIndex] ?? Chunk::MIN_SUBCHUNK_INDEX * 16;
		if($newSolid && $y + 1 > $height){
			$this->oceanFloorHeightmap[$heightIndex] = $y + 1;
		}elseif($oldSolid && !$newSolid && $height === $y + 1){
			$minY = Chunk::MIN_SUBCHUNK_INDEX * 16;
			for($scanY = $y - 1; $scanY >= $minY; --$scanY){
				if($registry->fromStateId($chunk->getBlockStateId($x, $scanY, $z))->isSolid()){
					$this->oceanFloorHeightmap[$heightIndex] = $scanY + 1;
					return;
				}
			}
			$this->oceanFloorHeightmap[$heightIndex] = $minY;
		}
	}

	private function getWorld(Chunk $chunk, int $chunkX, int $chunkZ, int $x, int $y, int $z) : int{
		if(!$this->insideChunk($chunkX, $chunkZ, $x, $z) || $y < Chunk::MIN_SUBCHUNK_INDEX * 16 || $y > ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1){
			return $this->air;
		}
		return $chunk->getBlockStateId($x & 15, $y, $z & 15);
	}

	private function isAir(int $state) : bool{
		return $state === $this->air || $this->name($state) === "minecraft:cave_air" || $this->name($state) === "minecraft:void_air";
	}

	private function isInvalidLocation(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece, MineshaftPieceData $data) : bool{
		$x0 = max($piece->x - 1, $chunkX << 4);
		$x1 = min($piece->x + $piece->template->sizeX, ($chunkX << 4) + 15);
		$z0 = max($piece->z - 1, $chunkZ << 4);
		$z1 = min($piece->z + $piece->template->sizeZ, ($chunkZ << 4) + 15);
		$y0 = max($data->minY - 1, Chunk::MIN_SUBCHUNK_INDEX * 16);
		$y1 = min($data->maxY + 1, ((Chunk::MAX_SUBCHUNK_INDEX + 1) * 16) - 1);
		if($x0 > $x1 || $z0 > $z1 || $y0 > $y1){
			return false;
		}
		if($this->native->getJavaBiomeAt(intdiv($x0 + $x1, 2), intdiv($y0 + $y1, 2), intdiv($z0 + $z1, 2)) === 183){
			return true;
		}
		for($x = $x0; $x <= $x1; ++$x){
			for($z = $z0; $z <= $z1; ++$z){
				if($this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x, $y0, $z))
					|| $this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x, $y1, $z))){
					return true;
				}
			}
		}
		for($x = $x0; $x <= $x1; ++$x){
			for($y = $y0; $y <= $y1; ++$y){
				if($this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x, $y, $z0))
					|| $this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x, $y, $z1))){
					return true;
				}
			}
		}
		for($z = $z0; $z <= $z1; ++$z){
			for($y = $y0; $y <= $y1; ++$y){
				if($this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x0, $y, $z))
					|| $this->isLiquid($this->getWorld($chunk, $chunkX, $chunkZ, $x1, $y, $z))){
					return true;
				}
			}
		}
		return false;
	}

	private function isLiquid(int $state) : bool{
		return in_array($this->name($state), ["minecraft:water", "minecraft:lava"], true);
	}

	private function isOpaqueFullCube(int $state) : bool{
		$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($state);
		return !$this->isAir($state) && $block->isFullCube() && $block->blocksDirectSkyLight();
	}

	private function hasFullSupport(int $state, int $face) : bool{
		return !$this->isAir($state) && RuntimeBlockStateRegistry::getInstance()->fromStateId($state)->getSupportType($face) === SupportType::FULL;
	}

	private function isReplaceable(int $state) : bool{
		return in_array($this->name($state), ["minecraft:air", "minecraft:cave_air", "minecraft:void_air", "minecraft:water", "minecraft:lava", "minecraft:glow_lichen", "minecraft:seagrass", "minecraft:tall_seagrass"], true);
	}

	private function isFalling(string $name) : bool{
		return in_array($name, ["minecraft:sand", "minecraft:red_sand", "minecraft:gravel", "minecraft:anvil", "minecraft:chipped_anvil", "minecraft:damaged_anvil", "minecraft:dragon_egg"], true) || str_ends_with($name, "_concrete_powder");
	}

	private function name(int $state) : string{
		return RuntimeBlockStateRegistry::getInstance()->fromStateId($state)->getName();
	}

	private function insideChunk(int $chunkX, int $chunkZ, int $x, int $z) : bool{
		return ($x >> 4) === $chunkX && ($z >> 4) === $chunkZ;
	}

	private function worldY(PlacedPiece $piece, MineshaftPieceData $data, int $x, int $y, int $z) : int{
		return $this->worldPosition($piece, $data, $x, $y, $z)[1];
	}

	private static function state(string $name, Block $fallback, array $properties = []) : int{
		return (JavaBlockTranslator::translate($name, $properties) ?? clone $fallback)->getStateId();
	}
}
