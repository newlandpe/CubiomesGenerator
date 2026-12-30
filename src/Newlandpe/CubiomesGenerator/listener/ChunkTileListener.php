<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\listener;

use Newlandpe\CubiomesGenerator\event\VillageResidentEvent;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\generator\GeneratorRegistry;
use Newlandpe\CubiomesGenerator\loot\LootPopulator;
use Newlandpe\CubiomesGenerator\structure\placement\MineshaftSpawnerStateStore;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\placement\StructureConnector;
use Newlandpe\CubiomesGenerator\structure\placement\TileQuery;
use Newlandpe\CubiomesGenerator\structure\placement\VillageResidentQuery;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\block\tile\Barrel;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Container;
use pocketmine\block\tile\MonsterSpawner as MonsterSpawnerTile;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkPopulateEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\inventory\InventoryHolder;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\plugin\PluginLogger;
use pocketmine\world\Position;
use pocketmine\world\World;
use pocketmine\world\format\Chunk;
use function crc32;
use function max;
use function min;

final class ChunkTileListener implements Listener{

	public function __construct(
		private readonly GeneratorRegistry $generators,
		private readonly MineshaftSpawnerStateStore $mineshaftSpawnerStates,
		private readonly PluginLogger $logger
	){}

	/**
	 * The generator only writes block states. Blocks with data (chests, barrels,
	 * beds, flower pots, banners, ...) get their tile here, on the main thread.
	 *
	 * @priority LOWEST
	 */
	public function onChunkPopulate(ChunkPopulateEvent $event) : void{
		$world = $event->getWorld();
		$generator = $this->generators->get($world);
		if($generator === null){
			return;
		}
		$x = $event->getChunkX();
		$z = $event->getChunkZ();
		$minY = Dimension::minY($generator->getDimension());
		$maxY = Dimension::maxY($generator->getDimension());
		$pieces = $generator->structurePieces($x, $z);
		foreach(TileQuery::tileBlocks($x, $z, $pieces, $minY, $maxY) as [$bx, $by, $bz, $block]){
			//a later piece may have replaced it
			if($world->getBlockAt($bx, $by, $bz)->getTypeId() === $block->getTypeId()){
				$world->setBlockAt($bx, $by, $bz, clone $block, false);
				$tile = $world->getTileAt($bx, $by, $bz);
				if($tile instanceof Container){
					$this->fillContainer($tile, $world, $bx, $by, $bz, $pieces);
				}
			}
		}
		$features = $generator->calculateMineshaftFeatures($x, $z, $pieces);
		$chestMinecartClass = "Newlandpe\\VanillaMinecarts\\entity\\ChestMinecart";
		if(class_exists($chestMinecartClass)){
			foreach($features["minecarts"] as $spawn){
				$minecart = new $chestMinecartClass(new Location($spawn["x"], $spawn["y"], $spawn["z"], $world, 0.0, 0.0));
				if(!$minecart instanceof Entity){
					continue;
				}
				if($minecart instanceof InventoryHolder){
					LootPopulator::populateInventory($minecart->getInventory(), $spawn["lootTable"], $spawn["lootSeed"]);
				}
				$minecart->spawnToAll();
			}
		}
		foreach($features["spawners"] as $spawn){
			$worldFolder = $world->getFolderName() . ":" . $world->getSeed();
			if($this->mineshaftSpawnerStates->hasPlaced($worldFolder, $spawn["pieceKey"])){
				continue;
			}
			$existing = $this->findExistingSpawner($world, $spawn);
			if($existing !== null){
				$this->initializeSpawnerTile($world, $existing["x"], $existing["y"], $existing["z"], $spawn["entity"]);
				$this->rememberSpawner($worldFolder, $spawn["pieceKey"]);
				continue;
			}
			$this->initializeSpawnerTile($world, $spawn["x"], $spawn["y"], $spawn["z"], $spawn["entity"]);
			$this->rememberSpawner($worldFolder, $spawn["pieceKey"]);
		}
		if($pieces !== []){
			StructureConnector::connectChunk($world, $x, $z, $pieces, $minY, $maxY);
			if(VillageResidentEvent::hasHandlers() && ($library = StructureLibrary::get()) !== null){
				foreach(VillageResidentQuery::inChunk($world->getSeed(), $x, $z, $pieces, $library) as [$rx, $ry, $rz, $biome, $profession, $age, $zombie]){
					if($ry > $minY && $ry + 1 < $maxY){
						$pos = new Position($rx + 0.5, $ry, $rz + 0.5, $world);
						(new VillageResidentEvent($pos, $biome, $profession, $age, $zombie))->call();
					}
				}
			}
		}
	}

	/** @param array{x: int, y: int, z: int, entity: string, pieceKey: string, minX: int, minY: int, minZ: int, maxX: int, maxY: int, maxZ: int} $spawn
	 * @return array{x: int, y: int, z: int}|null
	 */
	private function findExistingSpawner(World $world, array $spawn) : ?array{
		$stateId = VanillaBlocks::MONSTER_SPAWNER()->getStateId();
		for($chunkX = $spawn["minX"] >> 4; $chunkX <= ($spawn["maxX"] >> 4); ++$chunkX){
			for($chunkZ = $spawn["minZ"] >> 4; $chunkZ <= ($spawn["maxZ"] >> 4); ++$chunkZ){
				$chunk = $world->getChunk($chunkX, $chunkZ);
				if($chunk === null){
					try{
						$loadedData = $world->getProvider()->loadChunk($chunkX, $chunkZ);
					}catch(\Throwable $e){
						$this->logger->debug("Could not inspect old mineshaft chunk $chunkX:$chunkZ: " . $e->getMessage());
						continue;
					}
					if($loadedData === null){
						continue;
					}
					$data = $loadedData->getData();
					$chunk = new Chunk($data->getSubChunks(), $data->isPopulated());
				}
				$minX = max($spawn["minX"], $chunkX << 4);
				$maxX = min($spawn["maxX"], ($chunkX << 4) + 15);
				$minZ = max($spawn["minZ"], $chunkZ << 4);
				$maxZ = min($spawn["maxZ"], ($chunkZ << 4) + 15);
				for($x = $minX; $x <= $maxX; ++$x){
					for($z = $minZ; $z <= $maxZ; ++$z){
						for($y = $spawn["minY"]; $y <= $spawn["maxY"]; ++$y){
							if($chunk->getBlockStateId($x & 15, $y, $z & 15) === $stateId){
								return ["x" => $x, "y" => $y, "z" => $z];
							}
						}
					}
				}
			}
		}
		return null;
	}

	private function initializeSpawnerTile(World $world, int $x, int $y, int $z, string $entity) : void{
		$world->setBlockAt($x, $y, $z, VanillaBlocks::MONSTER_SPAWNER(), false);
		$tile = $world->getTileAt($x, $y, $z);
		if($tile !== null && !$tile instanceof MonsterSpawnerTile){
			$world->removeTile($tile);
			$tile = null;
		}
		if($tile === null){
			$tile = new MonsterSpawnerTile($world, new Vector3($x, $y, $z));
			$world->addTile($tile);
		}
		if($tile instanceof MonsterSpawnerTile){
			$tile->readSaveData(CompoundTag::create()->setString("EntityIdentifier", $entity));
			$tile->setDirty();
		}
	}

	private function rememberSpawner(string $worldFolder, string $pieceKey) : void{
		if(!$this->mineshaftSpawnerStates->markPlaced($worldFolder, $pieceKey)){
			$this->logger->warning("The cave spider spawner state is only in memory; it may be placed again after restart if this corridor reaches another chunk.");
		}
	}

	/** @param list<PlacedPiece> $pieces */
	private function fillContainer(Container $tile, World $world, int $x, int $y, int $z, array $pieces) : void{
		$presetItems = TileQuery::tileItemsAt($x, $y, $z, $pieces);
		if($presetItems !== []){
			$inventory = $tile->getInventory();
			$size = $inventory->getSize();
			foreach($presetItems as $slot => $item){
				if($slot >= 0 && $slot < $size){
					$inventory->setItem($slot, clone $item);
				}
			}
			return;
		}
		if(!$tile instanceof Chest && !$tile instanceof Barrel){
			return;
		}
		$table = TileQuery::lootTableAt($x, $y, $z, $pieces);
		$loot = TileQuery::chestLootAt($x, $z, $pieces);
		if($table !== null){
			$lootSeed = ($loot !== null && $loot["lootTable"] === $table)
				? $loot["lootSeed"]
				: crc32($world->getSeed() . ":$x:$y:$z");
			LootPopulator::populate($tile, $table, $lootSeed);
		}elseif($loot !== null){
			LootPopulator::populate($tile, $loot["lootTable"], $loot["lootSeed"]);
		}
	}

	public function onWorldUnload(WorldUnloadEvent $event) : void{
		$this->generators->forget($event->getWorld());
	}
}
