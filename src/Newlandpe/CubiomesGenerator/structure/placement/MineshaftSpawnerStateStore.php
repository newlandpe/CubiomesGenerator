<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use pocketmine\plugin\PluginLogger;
use function dirname;
use function array_keys;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function rename;
use function unlink;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;

/** Persists which generated mineshaft corridors already got a cave spider spawner. */
final class MineshaftSpawnerStateStore{

	/** @var array<string, true> */
	private array $placed = [];

	public function __construct(private readonly string $path, private readonly PluginLogger $logger){
		if(!file_exists($path)){
			return;
		}

		try{
			$contents = file_get_contents($path);
			$keys = $contents === false ? null : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
			if(!is_array($keys)){
				throw new \UnexpectedValueException("Expected a JSON array of placed mineshaft spawner keys");
			}
			foreach($keys as $key){
				if(is_string($key)){
					$this->placed[$key] = true;
				}
			}
		}catch(\Throwable $e){
			$this->logger->warning("Could not load mineshaft spawner state from $path: " . $e->getMessage());
		}
	}

	public function hasPlaced(string $worldFolder, string $pieceKey) : bool{
		return isset($this->placed[self::key($worldFolder, $pieceKey)]);
	}

	/** Returns false if the state is kept in memory but could not be written to disk. */
	public function markPlaced(string $worldFolder, string $pieceKey) : bool{
		$key = self::key($worldFolder, $pieceKey);
		if(isset($this->placed[$key])){
			return true;
		}

		$this->placed[$key] = true;
		try{
			$this->save();
			return true;
		}catch(\Throwable $e){
			$this->logger->critical("Could not persist mineshaft spawner state to {$this->path}: " . $e->getMessage());
			return false;
		}
	}

	private function save() : void{
		$directory = dirname($this->path);
		if(!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)){
			throw new \RuntimeException("Could not create directory $directory");
		}

		$tempPath = $this->path . ".tmp";
		$encoded = json_encode(array_keys($this->placed), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
		if(file_put_contents($tempPath, $encoded, LOCK_EX) === false){
			throw new \RuntimeException("Could not write temporary state file $tempPath");
		}
		if(!rename($tempPath, $this->path)){
			@unlink($tempPath);
			throw new \RuntimeException("Could not replace state file {$this->path}");
		}
	}

	private static function key(string $worldFolder, string $pieceKey) : string{
		return $worldFolder . ":" . $pieceKey;
	}
}
