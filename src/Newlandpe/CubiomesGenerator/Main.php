<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Newlandpe\CubiomesGenerator\structure\LootPopulator;
use Newlandpe\CubiomesGenerator\structure\SetDirectoryTask;
use Newlandpe\CubiomesGenerator\structure\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\StructurePlacer;
use pocketmine\block\Chest;
use pocketmine\block\tile\Chest as ChestTile;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkPopulateEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginBase;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;

final class Main extends PluginBase implements Listener{

	/** @var array<int, CubiomesWorldGenerator> world ID => main-thread instance */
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
			$this->getLogger()->notice("No structure templates in $directory: structures are disabled. " .
				"See README for instructions to provide templates.");
			return;
		}
		StructureLibrary::setDirectory($directory);
		//each worker thread has its own statics; the task precedes any generation task
		$pool = $this->getServer()->getAsyncPool();
		$pool->addWorkerStartHook(static function(int $worker) use ($pool, $directory) : void{
			$pool->submitTaskToWorker(new SetDirectoryTask($directory), $worker);
		});
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
	}

	/**
	 * The generator only writes block states. Blocks with data (chests, beds,
	 * flower pots, banners, ...) get their tile here, on the main thread.
	 *
	 * @priority LOWEST
	 */
	public function onChunkPopulate(ChunkPopulateEvent $event) : void{
		$world = $event->getWorld();
		$data = $world->getProvider()->getWorldData();
		if($data->getGenerator() !== "cubiomes"){
			return;
		}
		$generator = $this->generators[$world->getId()]
			??= new CubiomesWorldGenerator($world->getSeed(), $data->getGeneratorOptions());
		$x = $event->getChunkX();
		$z = $event->getChunkZ();
		$pieces = $generator->structurePieces($x, $z);
		foreach(StructurePlacer::tileBlocks($x, $z, $pieces) as [$bx, $by, $bz, $block]){
			//a later piece may have replaced it
			if($world->getBlockAt($bx, $by, $bz)->getTypeId() === $block->getTypeId()){
				$world->setBlockAt($bx, $by, $bz, clone $block, false);
				if($block instanceof Chest){
					$tile = $world->getTileAt($bx, $by, $bz);
					$loot = StructurePlacer::chestLootAt($bx, $bz, $pieces);
					if($tile instanceof ChestTile && $loot !== null){
						LootPopulator::populate($tile, $loot["lootTable"], $loot["lootSeed"], $generator->getMcVersion());
					}
				}
			}
		}
	}

	public function onWorldUnload(WorldUnloadEvent $event) : void{
		unset($this->generators[$event->getWorld()->getId()]);
	}
}
