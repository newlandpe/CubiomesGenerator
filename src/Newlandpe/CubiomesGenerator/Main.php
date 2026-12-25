<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator;

use Newlandpe\CubiomesGenerator\generator\GeneratorPreset;
use Newlandpe\CubiomesGenerator\generator\GeneratorRegistry;
use Newlandpe\CubiomesGenerator\generator\GeneratorType;
use Newlandpe\CubiomesGenerator\generator\SpawnLocator;
use Newlandpe\CubiomesGenerator\listener\ChunkTileListener;
use Newlandpe\CubiomesGenerator\structure\template\SetDirectoryTask;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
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
		$this->getServer()->getPluginManager()->registerEvents(new ChunkTileListener($this->generators), $this);
	}

	public function isSlimeChunk(World $world, int $chunkX, int $chunkZ) : bool{
		return $this->generators->get($world)?->isSlimeChunk($chunkX, $chunkZ) ?? false;
	}
}
