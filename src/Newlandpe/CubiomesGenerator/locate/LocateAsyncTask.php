<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\locate;

use Cubiomes\WorldGenerator;
use pocketmine\scheduler\AsyncTask;
use function array_key_first;
use function count;
use function is_array;

/** Runs biome and structure searches off the main thread using a per-worker generator cache. */
final class LocateAsyncTask extends AsyncTask{

	private const CACHE_LIMIT = 8;

	private const DUMMY_BLOCK_MAP = [
		"air" => 0,
		"stone" => 1,
		"deepslate" => 2,
		"bedrock" => 3,
		"water" => 4,
		"grass" => 5,
		"dirt" => 6,
		"sand" => 7,
		"gravel" => 8,
		"snow" => 9,
	];

	/** @var array<string, WorldGenerator> */
	private static array $cache = [];

	/** @param \Closure(?LocateResult) : void $onComplete */
	public function __construct(
		private readonly string $mode,
		private readonly string $target,
		private readonly int $seed,
		private readonly int $mcVersion,
		private readonly int $dimension,
		private readonly int $flags,
		private readonly int $originX,
		private readonly int $originZ,
		\Closure $onComplete
	){
		$this->storeLocal("onComplete", $onComplete);
	}

	public function onRun() : void{
		$key = "$this->seed:$this->mcVersion:$this->dimension:$this->flags";
		if(!isset(self::$cache[$key])){
			if(count(self::$cache) >= self::CACHE_LIMIT){
				unset(self::$cache[array_key_first(self::$cache)]);
			}
			self::$cache[$key] = new WorldGenerator(
				$this->seed,
				self::DUMMY_BLOCK_MAP,
				$this->mcVersion,
				$this->dimension,
				$this->flags
			);
		}
		$native = self::$cache[$key];

		$result = $this->mode === "biome"
			? BiomeLocator::locate($native, $this->dimension, $this->target, $this->originX, $this->originZ)
			: StructureLocator::locate($native, $this->seed, $this->dimension, $this->target, $this->originX, $this->originZ);

		$this->setResult($result?->toArray());
	}

	public function onCompletion() : void{
		/** @var \Closure(?LocateResult) : void $onComplete */
		$onComplete = $this->fetchLocal("onComplete");
		$raw = $this->getResult();
		/** @var array{name: string, x: int, y: ?int, z: int, distance: int}|null $raw */
		$result = is_array($raw) ? LocateResult::fromArray($raw) : null;
		$onComplete($result);
	}
}
