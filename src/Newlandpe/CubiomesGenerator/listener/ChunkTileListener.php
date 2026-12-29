<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\listener;

use Newlandpe\CubiomesGenerator\event\VillageResidentEvent;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\generator\GeneratorRegistry;
use Newlandpe\CubiomesGenerator\loot\LootPopulator;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\placement\StructureConnector;
use Newlandpe\CubiomesGenerator\structure\placement\TileQuery;
use Newlandpe\CubiomesGenerator\structure\placement\VillageResidentQuery;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\block\tile\Barrel;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Container;
use pocketmine\block\tile\MonsterSpawner as MonsterSpawnerTile;
use pocketmine\block\MonsterSpawner as MonsterSpawnerBlock;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkPopulateEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\inventory\InventoryHolder;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\Position;
use pocketmine\world\World;
use function crc32;

final class ChunkTileListener implements Listener{

	public function __construct(private readonly GeneratorRegistry $generators){}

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
			$block = $world->getBlockAt($spawn["x"], $spawn["y"], $spawn["z"]);
			if(!$block instanceof MonsterSpawnerBlock){
				continue;
			}
			$tile = $world->getTileAt($spawn["x"], $spawn["y"], $spawn["z"]);
			if($tile === null){
				$tile = new MonsterSpawnerTile($world, new Vector3($spawn["x"], $spawn["y"], $spawn["z"]));
				$world->addTile($tile);
			}
			if($tile instanceof MonsterSpawnerTile){
				$tile->readSaveData(CompoundTag::create()->setString("EntityIdentifier", $spawn["entity"]));
				$tile->setDirty();
			}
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
