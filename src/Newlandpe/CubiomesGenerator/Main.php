<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Newlandpe\CubiomesGenerator\command\LocateCommand;
use Newlandpe\CubiomesGenerator\generator\GeneratorPreset;
use Newlandpe\CubiomesGenerator\generator\GeneratorRegistry;
use Newlandpe\CubiomesGenerator\generator\GeneratorType;
use Newlandpe\CubiomesGenerator\generator\SpawnLocator;
use Newlandpe\CubiomesGenerator\listener\ChunkTileListener;
use Newlandpe\CubiomesGenerator\listener\LocateCommandPacketListener;
use Newlandpe\CubiomesGenerator\structure\template\SetDirectoryTask;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use Newlandpe\CubiomesGenerator\vegetation\VegetationLibrary;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginBase;
use pocketmine\world\World;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use function count;
use function is_dir;
use function mkdir;
use function scandir;

final class Main extends PluginBase{

	private GeneratorRegistry $generators;

	protected function onLoad() : void{
		$this->generators = new GeneratorRegistry();
		$validator = static function(string $preset) : ?InvalidGeneratorOptionsException{
			try{
				GeneratorPreset::parseVersion($preset);
				return null;
			}catch(InvalidGeneratorOptionsException $e){
				return $e;
			}
		};
		foreach(GeneratorType::cases() as $type){
			$dimension = $type->dimension();
			GeneratorManager::getInstance()->addGenerator(
				$type->generatorClass(),
				$type->value,
				$validator,
				spawnPositionProvider: static fn(int $seed) : Vector3 => SpawnLocator::find($seed, $dimension)
			);
		}
	}

	protected function onEnable() : void{
		//see README for ways to provide a Java Edition datapack (structures and trees)
		$directory = $this->getDataFolder() . "structures";
		if(!is_dir($directory)){
			@mkdir($directory, 0777, true);
		}

		$hasStructures = count(scandir($directory) ?: []) > 2;
		$datapackDir = $this->getDataFolder() . "datapack";
		$datapackStructures = "$datapackDir/data/minecraft/structure";
		$hasDatapack = is_dir("$datapackDir/data/minecraft/worldgen") || is_dir($this->getDataFolder() . "worldgen");
		$effectiveStructures = $hasStructures ? $directory : (is_dir($datapackStructures) ? $datapackStructures : null);
		$effectiveDatapack = $hasDatapack ? $datapackDir : null;
		$configuredFeatures = is_dir("$datapackDir/data/minecraft/worldgen/configured_feature")
			? "$datapackDir/data/minecraft/worldgen/configured_feature"
			: (is_dir($this->getDataFolder() . "worldgen/configured_feature")
				? $this->getDataFolder() . "worldgen/configured_feature"
				: null);

		if($effectiveStructures === null){
			$this->getLogger()->notice("No structure templates in $directory or $datapackStructures: template structures are disabled (procedural structures remain enabled). " .
				"See README for instructions to provide a Java Edition datapack.");
		}else{
			StructureLibrary::setDirectory($effectiveStructures, $effectiveDatapack);
		}

		if($configuredFeatures === null){
			$this->getLogger()->notice("No Java configured_feature files in $datapackDir: Overworld trees and vegetation are disabled. " .
				"See README for instructions to provide a Java Edition datapack.");
		}else{
			TreeLibrary::setDirectory($configuredFeatures);
			VegetationLibrary::setDirectory($configuredFeatures);
		}

		if($effectiveStructures !== null || $configuredFeatures !== null){
			//each worker thread has its own statics; the task precedes any generation task
			$pool = $this->getServer()->getAsyncPool();
			$pool->addWorkerStartHook(static function(int $worker) use ($pool, $effectiveStructures, $configuredFeatures, $effectiveDatapack) : void{
				$pool->submitTaskToWorker(new SetDirectoryTask($effectiveStructures, $configuredFeatures, $effectiveDatapack), $worker);
			});
		}
		$this->getServer()->getPluginManager()->registerEvents(new ChunkTileListener($this->generators), $this);
		$this->getServer()->getPluginManager()->registerEvents(new LocateCommandPacketListener(), $this);
		$this->getServer()->getCommandMap()->register("cubiomesgenerator", new LocateCommand($this));
	}

	public function isSlimeChunk(World $world, int $chunkX, int $chunkZ) : bool{
		return $this->generators->get($world)?->isSlimeChunk($chunkX, $chunkZ) ?? false;
	}
}
