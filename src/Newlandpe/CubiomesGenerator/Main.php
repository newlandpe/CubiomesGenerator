<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Newlandpe\CubiomesGenerator\structure\LootPopulator;
use Newlandpe\CubiomesGenerator\structure\SetDirectoryTask;
use Newlandpe\CubiomesGenerator\structure\StructureConnector;
use Newlandpe\CubiomesGenerator\structure\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\StructurePlacer;
use pocketmine\block\tile\Barrel;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Container;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkPopulateEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginBase;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use pocketmine\world\World;
use function crc32;

final class Main extends PluginBase implements Listener{

	/** @var array<int, AbstractCubiomesGenerator> world ID => main-thread instance */
	private array $generators = [];


	protected function onLoad() : void{
		$validator = static function(string $preset) : ?InvalidGeneratorOptionsException{
			try{
				CubiomesWorldGenerator::parseVersion($preset);
				return null;
			}catch(InvalidGeneratorOptionsException $e){
				return $e;
			}
		};
		$manager = GeneratorManager::getInstance();
		$manager->addGenerator(
			CubiomesWorldGenerator::class,
			"cubiomes",
			$validator,
			spawnPositionProvider: static fn(int $seed) : Vector3 => CubiomesWorldGenerator::findSpawn($seed, \Cubiomes\DIM_OVERWORLD)
		);
		$manager->addGenerator(
			CubiomesNetherGenerator::class,
			"cubiomes_nether",
			$validator,
			spawnPositionProvider: static fn(int $seed) : Vector3 => CubiomesWorldGenerator::findSpawn($seed, \Cubiomes\DIM_NETHER)
		);
		$manager->addGenerator(
			CubiomesEndGenerator::class,
			"cubiomes_end",
			$validator,
			spawnPositionProvider: static fn(int $seed) : Vector3 => CubiomesWorldGenerator::findSpawn($seed, \Cubiomes\DIM_END)
		);
	}

	protected function onEnable() : void{
		//see README for ways to provide templates
		$directory = $this->getDataFolder() . "structures";
		if(!is_dir($directory)){
			@mkdir($directory, 0777, true);
		}
		if(count(scandir($directory) ?: []) <= 2){
			$this->getLogger()->notice("No structure templates in $directory: template structures are disabled (procedural structures remain enabled). " .
				"See README for instructions to provide templates.");
		}else{
			StructureLibrary::setDirectory($directory);
			//each worker thread has its own statics; the task precedes any generation task
			$pool = $this->getServer()->getAsyncPool();
			$pool->addWorkerStartHook(static function(int $worker) use ($pool, $directory) : void{
				$pool->submitTaskToWorker(new SetDirectoryTask($directory), $worker);
			});
		}
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
	}

	public function isSlimeChunk(World $world, int $chunkX, int $chunkZ) : bool{
		return $this->generatorFor($world)?->isSlimeChunk($chunkX, $chunkZ) ?? false;
	}

	private function generatorFor(World $world) : ?AbstractCubiomesGenerator{
		$data = $world->getProvider()->getWorldData();
		$name = $data->getGenerator();
		if($name !== "cubiomes" && $name !== "cubiomes_nether" && $name !== "cubiomes_end"){
			return null;
		}
		if(!isset($this->generators[$world->getId()])){
			$seed = $world->getSeed();
			$options = $data->getGeneratorOptions();
			$this->generators[$world->getId()] = match($name){
				"cubiomes_nether" => new CubiomesNetherGenerator($seed, $options),
				"cubiomes_end" => new CubiomesEndGenerator($seed, $options),
				default => new CubiomesWorldGenerator($seed, $options),
			};
		}
		return $this->generators[$world->getId()];
	}

	/**
	 * The generator only writes block states. Blocks with data (chests, barrels,
	 * beds, flower pots, banners, ...) get their tile here, on the main thread.
	 *
	 * @priority LOWEST
	 */
	public function onChunkPopulate(ChunkPopulateEvent $event) : void{
		$world = $event->getWorld();
		$generator = $this->generatorFor($world);
		if($generator === null){
			return;
		}
		$x = $event->getChunkX();
		$z = $event->getChunkZ();
		$minY = $generator->getDimension() === \Cubiomes\DIM_OVERWORLD ? -64 : 0;
		$maxY = $generator->getDimension() === \Cubiomes\DIM_OVERWORLD ? 319 : 127;
		$pieces = $generator->structurePieces($x, $z);
		foreach(StructurePlacer::tileBlocks($x, $z, $pieces, $minY, $maxY) as [$bx, $by, $bz, $block]){
			//a later piece may have replaced it
			if($world->getBlockAt($bx, $by, $bz)->getTypeId() === $block->getTypeId()){
				$world->setBlockAt($bx, $by, $bz, clone $block, false);
				$tile = $world->getTileAt($bx, $by, $bz);
				if($tile instanceof Container){
					$presetItems = StructurePlacer::tileItemsAt($bx, $by, $bz, $pieces);
					if($presetItems !== []){
						$inventory = $tile->getInventory();
						$size = $inventory->getSize();
						foreach($presetItems as $slot => $item){
							if($slot >= 0 && $slot < $size){
								$inventory->setItem($slot, clone $item);
							}
						}
					}elseif($tile instanceof Chest || $tile instanceof Barrel){
						$loot = StructurePlacer::chestLootAt($bx, $bz, $pieces);
						if($loot !== null){
							LootPopulator::populate($tile, $loot["lootTable"], $loot["lootSeed"], $generator->getMcVersion());
						}else{
							//structures without cubiomes loot (villages) name their table in the template
							$table = StructurePlacer::lootTableAt($bx, $by, $bz, $pieces);
							if($table !== null){
								LootPopulator::populateBedrock($tile, $table, crc32($world->getSeed() . ":$bx:$by:$bz"));
							}
						}
					}
				}
			}
		}
		if($pieces !== []){
			StructureConnector::connectChunk($world, $x, $z, $pieces, $minY, $maxY);
		}
	}

	public function onWorldUnload(WorldUnloadEvent $event) : void{
		unset($this->generators[$event->getWorld()->getId()]);
	}
}
