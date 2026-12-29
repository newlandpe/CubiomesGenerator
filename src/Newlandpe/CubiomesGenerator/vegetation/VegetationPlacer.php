<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\vegetation;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\worldgen\FeatureSelector;
use Newlandpe\CubiomesGenerator\worldgen\PlacedFeature;
use Newlandpe\CubiomesGenerator\worldgen\WorldgenFeatureLibrary;
use pocketmine\block\Bamboo;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function count;
use function floor;
use function hash;
use function hexdec;
use function intdiv;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;
use function substr;

/**
 * Deterministic multi-dimension vegetation placer driven by vanilla Java
 * Edition worldgen/biome/, worldgen/placed_feature/, and
 * worldgen/configured_feature/ JSON definitions.
 */
final class VegetationPlacer{

	private const MUSHROOM_MARGIN = 6;
	private const FUNGUS_MARGIN = 4;
	private const CHORUS_MARGIN = 6;

	private readonly int $grassId;
	private readonly int $dirtId;
	private readonly int $podzolId;
	private readonly int $waterId;
	private readonly int $crimsonNyliumId;
	private readonly int $warpedNyliumId;
	private readonly int $chorusPlantId;
	private readonly int $chorusFlowerId;
	private readonly int $chorusDeadFlowerId;

	/** @var array<int, int> */
	private array $bambooStates = [];

	/** @var array<int, bool> */
	private array $soilCache = [];
	/** @var array<int, bool> */
	private array $sandCache = [];
	/** @var array<int, bool> */
	private array $deadBushSoilCache = [];
	/** @var array<int, bool> */
	private array $waterCache = [];
	/** @var array<int, bool> */
	private array $mushroomSoilCache = [];
	/** @var array<int, bool> */
	private array $replaceableCache = [];
	/** @var array<int, bool> */
	private array $mushroomStemReplaceableCache = [];
	/** @var array<int, bool> */
	private array $netherSolidCache = [];

	public function __construct(
		private readonly WorldGenerator $native,
		private readonly int $seed,
		private readonly int $dimension,
		private readonly int $minY,
		private readonly int $maxY
	){
		$this->grassId = VanillaBlocks::GRASS()->getStateId();
		$this->dirtId = VanillaBlocks::DIRT()->getStateId();
		$this->podzolId = VanillaBlocks::PODZOL()->getStateId();
		$this->waterId = VanillaBlocks::WATER()->getStateId();
		$this->crimsonNyliumId = VanillaBlocks::CRIMSON_NYLIUM()->getStateId();
		$this->warpedNyliumId = VanillaBlocks::WARPED_NYLIUM()->getStateId();
		$this->chorusPlantId = VanillaBlocks::CHORUS_PLANT()->getStateId();
		$this->chorusFlowerId = VanillaBlocks::CHORUS_FLOWER()->setAge(0)->getStateId();
		$this->chorusDeadFlowerId = VanillaBlocks::CHORUS_FLOWER()->setAge(5)->getStateId();
	}

	public function populate(Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$library = VegetationLibrary::get();
		$wgLib = WorldgenFeatureLibrary::get();
		if($library === null || $wgLib === null){
			return;
		}
		match($this->dimension){
			\Cubiomes\DIM_OVERWORLD => $this->populateOverworld($library, $wgLib, $chunk, $chunkX, $chunkZ),
			\Cubiomes\DIM_NETHER => $this->populateNether($library, $wgLib, $chunk, $chunkX, $chunkZ),
			\Cubiomes\DIM_END => $this->populateEnd($library, $wgLib, $chunk, $chunkX, $chunkZ),
			default => null,
		};
	}

	private function populateOverworld(VegetationLibrary $library, WorldgenFeatureLibrary $wgLib, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$this->populateHugeMushrooms($library, $wgLib, $chunk, $chunkX, $chunkZ);

		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$centerH = $this->native->getSurfaceHeight($bx + 8, $bz + 8);
		$biome = $this->native->getJavaBiomeAt($bx + 8, max($this->minY, min($this->maxY, $centerH)), $bz + 8);

		/** @var array<int, int|false> $surfaceCache */
		$surfaceCache = [];

		foreach($wgLib->biomeVegetalFeatures($biome) as $pf){
			$vf = $library->feature($pf->feature);
			if($vf === null || ($vf->type !== "patch" && $vf->type !== "bamboo")){
				continue;
			}
			$rng = self::rng($this->seed, "java_veg_pf:{$pf->id}:$chunkX:$chunkZ");
			$count = $pf->evaluateCount($rng, $bx, $bz);
			for($i = 0; $i < $count; ++$i){
				$lx = $rng->nextBoundedInt(16);
				$lz = $rng->nextBoundedInt(16);
				if($vf->type === "bamboo"){
					$stalkSeed = $rng->nextInt() & 0x7fffffff;
					$wx = $bx + $lx;
					$wz = $bz + $lz;
					if($pf->biomeFilter){
						$groundY = $this->native->getSurfaceHeight($wx, $wz);
						if($groundY < Dimension::SEA_LEVEL || $groundY >= $this->maxY - 18){
							continue;
						}
						$posBiome = $this->native->getJavaBiomeAt($wx, $groundY, $wz);
						if(!$wgLib->biomeHasPlacedFeature($posBiome, $pf->id)){
							continue;
						}
					}
					$this->placeBamboo($chunk, $chunkX, $chunkZ, $lx, $lz, new Random($stalkSeed), (float) ($vf->config["podzolChance"] ?? 0.2), $surfaceCache);
				}else{
					$this->placePatch($chunk, $chunkX, $chunkZ, $lx, $lz, $rng, $vf->config, $surfaceCache);
				}
			}
		}
	}

	private function populateHugeMushrooms(VegetationLibrary $library, WorldgenFeatureLibrary $wgLib, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$red = $library->feature("huge_red_mushroom");
		$brown = $library->feature("huge_brown_mushroom");
		if($red === null && $brown === null){
			return;
		}
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::MUSHROOM_MARGIN;
		$hiX = $bx + 15 + self::MUSHROOM_MARGIN;
		$loZ = $bz - self::MUSHROOM_MARGIN;
		$hiZ = $bz + 15 + self::MUSHROOM_MARGIN;

		for($tcx = $chunkX - 1; $tcx <= $chunkX + 1; ++$tcx){
			for($tcz = $chunkZ - 1; $tcz <= $chunkZ + 1; ++$tcz){
				$tbx = $tcx << 4;
				$tbz = $tcz << 4;
				$centerH = $this->native->getSurfaceHeight($tbx + 8, $tbz + 8);
				$cBiome = $this->native->getJavaBiomeAt($tbx + 8, max($this->minY, min($this->maxY, $centerH)), $tbz + 8);

				/** @var list<array{PlacedFeature, FeatureSelector}> $mushFeatures */
				$mushFeatures = [];
				foreach($wgLib->biomeVegetalFeatures($cBiome) as $pf){
					$selector = $wgLib->selector($pf->feature);
					if($selector === null){
						continue;
					}
					foreach($selector->referencedFeatures() as $ref){
						if($ref === "huge_red_mushroom" || $ref === "huge_brown_mushroom"){
							$mushFeatures[] = [$pf, $selector];
							break;
						}
					}
				}
				if($mushFeatures === []){
					continue;
				}

				foreach($mushFeatures as [$pf, $selector]){
					// Shares the exact RNG salt and draw sequence with TreePlacer so
					// random_selector picks either a tree or a huge mushroom per slot.
					$rng = self::rng($this->seed, "java_tree_pf:{$pf->id}:$tcx:$tcz");
					$count = $pf->evaluateCount($rng, $tbx, $tbz);
					for($i = 0; $i < $count; ++$i){
						$wx = $tbx + $rng->nextBoundedInt(16);
						$wz = $tbz + $rng->nextBoundedInt(16);
						$picked = $selector->pick($rng);
						$mushSeed = $rng->nextInt() & 0x7fffffff;
						if($picked !== "huge_red_mushroom" && $picked !== "huge_brown_mushroom"){
							continue;
						}
						if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
							continue;
						}
						$groundY = $this->native->getSurfaceHeight($wx, $wz);
						if($groundY < Dimension::SEA_LEVEL || $groundY >= $this->maxY - 14){
							continue;
						}
						if($pf->biomeFilter){
							$posBiome = $this->native->getJavaBiomeAt($wx, $groundY, $wz);
							if(!$wgLib->biomeHasPlacedFeature($posBiome, $pf->id)){
								continue;
							}
						}
						$mushRng = new Random($mushSeed);
						$height = 4 + $mushRng->nextBoundedInt(3);
						if($mushRng->nextBoundedInt(12) === 0){
							$height *= 2;
						}
						if($groundY + $height + 2 >= $this->maxY){
							continue;
						}
						$feat = $picked === "huge_red_mushroom" ? ($red ?? $brown) : ($brown ?? $red);
						$this->placeHugeMushroom($chunk, $chunkX, $chunkZ, $wx, $groundY + 1, $wz, $height, $feat->config);
					}
				}
			}
		}
	}

	/** @param array<string, mixed> $cfg */
	private function placeHugeMushroom(Chunk $chunk, int $chunkX, int $chunkZ, int $ox, int $baseY, int $oz, int $height, array $cfg) : void{
		$capId = is_int($cfg["capStateId"] ?? null) ? $cfg["capStateId"] : null;
		$stemId = is_int($cfg["stemStateId"] ?? null) ? $cfg["stemStateId"] : null;
		if($capId === null || $stemId === null){
			return;
		}
		$isRed = (bool) ($cfg["isRed"] ?? false);
		$radius = is_int($cfg["radius"] ?? null) ? max(1, $cfg["radius"]) : ($isRed ? 2 : 3);

		for($i = 0; $i < $height; ++$i){
			$this->setMushroomStem($chunk, $chunkX, $chunkZ, $ox, $baseY + $i, $oz, $stemId);
		}

		if($isRed){
			for($dy = $height - 3; $dy <= $height; ++$dy){
				$r = $dy < $height ? $radius : $radius - 1;
				for($dx = -$r; $dx <= $r; ++$dx){
					for($dz = -$r; $dz <= $r; ++$dz){
						if($dy === $height || abs($dx) === $r || abs($dz) === $r){
							if($dy === $height || abs($dx) !== $r || abs($dz) !== $r){
								$this->setClipped($chunk, $chunkX, $chunkZ, $ox + $dx, $baseY + $dy, $oz + $dz, $capId, false);
							}
						}
					}
				}
			}
		}else{
			$ly = $baseY + $height;
			for($dx = -$radius; $dx <= $radius; ++$dx){
				for($dz = -$radius; $dz <= $radius; ++$dz){
					if(abs($dx) !== $radius || abs($dz) !== $radius){
						$this->setClipped($chunk, $chunkX, $chunkZ, $ox + $dx, $ly, $oz + $dz, $capId, false);
					}
				}
			}
		}
	}

	/**
	 * @param array<string, mixed>    $cfg
	 * @param array<int, int|false>   $surfaceCache
	 */
	private function placePatch(Chunk $chunk, int $chunkX, int $chunkZ, int $originX, int $originZ, Random $rng, array $cfg, array &$surfaceCache) : void{
		$provider = $cfg["provider"] ?? null;
		if(!is_array($provider)){
			return;
		}
		if(($provider["kind"] ?? null) === "selector"){
			$patches = $provider["patches"] ?? [];
			if(!is_array($patches) || $patches === []){
				return;
			}
			$chosen = $patches[$rng->nextBoundedInt(count($patches))];
			if(is_array($chosen)){
				/** @var array<string, mixed> $chosen */
				$this->placePatch($chunk, $chunkX, $chunkZ, $originX, $originZ, $rng, $chosen, $surfaceCache);
			}
			return;
		}

		$tries = is_int($cfg["tries"] ?? null) ? max(1, $cfg["tries"]) : 32;
		$xzSpread = is_int($cfg["xzSpread"] ?? null) ? max(0, $cfg["xzSpread"]) : 7;
		$placementKind = is_string($cfg["placementKind"] ?? null) ? $cfg["placementKind"] : "ground";
		$avoidPodzol = (bool) ($cfg["avoidPodzol"] ?? false);
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;

		for($i = 0; $i < $tries; ++$i){
			$lx = $originX + $rng->nextBoundedInt($xzSpread + 1) - $rng->nextBoundedInt($xzSpread + 1);
			$lz = $originZ + $rng->nextBoundedInt($xzSpread + 1) - $rng->nextBoundedInt($xzSpread + 1);
			if($lx < 0 || $lx > 15 || $lz < 0 || $lz > 15){
				continue;
			}
			$wx = $bx + $lx;
			$wz = $bz + $lz;

			if($placementKind === "water_surface"){
				$y = Dimension::SEA_LEVEL;
				if($chunk->getBlockStateId($lx, $y + 1, $lz) !== Block::EMPTY_STATE_ID){
					continue;
				}
				if(!$this->isWater($chunk->getBlockStateId($lx, $y, $lz))){
					continue;
				}
				$entry = $this->pickProviderEntry($provider, $wx, $wz, $rng);
				if($entry !== null){
					$chunk->setBlockStateId($lx, $y + 1, $lz, $entry["stateId"]);
				}
				continue;
			}

			$surfaceY = $this->findSurfaceY($chunk, $lx, $lz, $wx, $wz, $surfaceCache);
			if($surfaceY === null || $surfaceY + 2 >= $this->maxY){
				continue;
			}
			$groundId = $chunk->getBlockStateId($lx, $surfaceY, $lz);
			$aboveId = $chunk->getBlockStateId($lx, $surfaceY + 1, $lz);
			if($aboveId !== Block::EMPTY_STATE_ID){
				continue;
			}

			if($placementKind === "water_edge"){
				if((!$this->isSoil($groundId) && !$this->isSand($groundId)) || !$this->hasAdjacentWater($chunk, $lx, $surfaceY, $lz, $wx, $wz)){
					continue;
				}
				$entry = $provider["entry"] ?? null;
				if(is_array($entry) && is_int($entry["stateId"] ?? null)){
					$minH = is_int($provider["minHeight"] ?? null) ? $provider["minHeight"] : 2;
					$maxH = is_int($provider["maxHeight"] ?? null) ? $provider["maxHeight"] : 4;
					$h = $minH + $rng->nextBoundedInt(max(1, $maxH - $minH + 1));
					for($k = 1; $k <= $h && $surfaceY + $k < $this->maxY; ++$k){
						if($chunk->getBlockStateId($lx, $surfaceY + $k, $lz) !== Block::EMPTY_STATE_ID){
							break;
						}
						$chunk->setBlockStateId($lx, $surfaceY + $k, $lz, $entry["stateId"]);
					}
				}
				continue;
			}

			if($placementKind === "sand"){
				if(!$this->isSand($groundId)){
					continue;
				}
				if(($provider["kind"] ?? null) === "column"){
					if($lx < 1 || $lx > 14 || $lz < 1 || $lz > 14){
						continue;
					}
					if($chunk->getBlockStateId($lx - 1, $surfaceY + 1, $lz) !== Block::EMPTY_STATE_ID
						|| $chunk->getBlockStateId($lx + 1, $surfaceY + 1, $lz) !== Block::EMPTY_STATE_ID
						|| $chunk->getBlockStateId($lx, $surfaceY + 1, $lz - 1) !== Block::EMPTY_STATE_ID
						|| $chunk->getBlockStateId($lx, $surfaceY + 1, $lz + 1) !== Block::EMPTY_STATE_ID){
						continue;
					}
					$entry = $provider["entry"] ?? null;
					if(is_array($entry) && is_int($entry["stateId"] ?? null)){
						$minH = is_int($provider["minHeight"] ?? null) ? $provider["minHeight"] : 1;
						$maxH = is_int($provider["maxHeight"] ?? null) ? $provider["maxHeight"] : 3;
						$h = $minH + $rng->nextBoundedInt(max(1, $maxH - $minH + 1));
						for($k = 1; $k <= $h && $surfaceY + $k < $this->maxY; ++$k){
							if($chunk->getBlockStateId($lx, $surfaceY + $k, $lz) !== Block::EMPTY_STATE_ID){
								break;
							}
							$chunk->setBlockStateId($lx, $surfaceY + $k, $lz, $entry["stateId"]);
						}
					}
				}else{
					$entry = $this->pickProviderEntry($provider, $wx, $wz, $rng);
					if($entry !== null){
						$chunk->setBlockStateId($lx, $surfaceY + 1, $lz, $entry["stateId"]);
					}
				}
				continue;
			}

			if($placementKind === "dead_bush"){
				if(!$this->isDeadBushSoil($groundId)){
					continue;
				}
			}elseif($placementKind === "grass_only"){
				if($groundId !== $this->grassId){
					continue;
				}
			}elseif($placementKind === "mushroom"){
				if(!$this->isMushroomSoil($groundId)){
					continue;
				}
			}else{
				if(!$this->isSoil($groundId) || ($avoidPodzol && $groundId === $this->podzolId)){
					continue;
				}
			}

			$entry = $this->pickProviderEntry($provider, $wx, $wz, $rng);
			if($entry === null){
				continue;
			}
			$topStateId = $entry["topStateId"] ?? null;
			if(is_int($topStateId)){
				if($chunk->getBlockStateId($lx, $surfaceY + 2, $lz) !== Block::EMPTY_STATE_ID){
					continue;
				}
				$chunk->setBlockStateId($lx, $surfaceY + 1, $lz, $entry["stateId"]);
				$chunk->setBlockStateId($lx, $surfaceY + 2, $lz, $topStateId);
			}else{
				$chunk->setBlockStateId($lx, $surfaceY + 1, $lz, $entry["stateId"]);
			}
		}
	}

	/** @param array<int, int|false> $surfaceCache */
	private function placeBamboo(Chunk $chunk, int $chunkX, int $chunkZ, int $lx, int $lz, Random $rng, float $podzolChance, array &$surfaceCache) : void{
		$wx = ($chunkX << 4) + $lx;
		$wz = ($chunkZ << 4) + $lz;
		$surfaceY = $this->findSurfaceY($chunk, $lx, $lz, $wx, $wz, $surfaceCache);
		if($surfaceY === null || $surfaceY + 18 >= $this->maxY){
			return;
		}
		if(!$this->isSoil($chunk->getBlockStateId($lx, $surfaceY, $lz))){
			return;
		}
		if($chunk->getBlockStateId($lx, $surfaceY + 1, $lz) !== Block::EMPTY_STATE_ID){
			return;
		}
		$height = 5 + $rng->nextBoundedInt(12);
		$thick = $height >= 10;
		for($k = 1; $k <= $height; ++$k){
			$y = $surfaceY + $k;
			if($chunk->getBlockStateId($lx, $y, $lz) !== Block::EMPTY_STATE_ID){
				break;
			}
			$leafSize = match(true){
				$k >= $height - 1 => Bamboo::LARGE_LEAVES,
				$k === $height - 2 => Bamboo::SMALL_LEAVES,
				default => Bamboo::NO_LEAVES,
			};
			$chunk->setBlockStateId($lx, $y, $lz, $this->bambooState($thick, $leafSize));
		}
		if($podzolChance > 0.0 && $rng->nextFloat() < $podzolChance){
			for($dx = -2; $dx <= 2; ++$dx){
				for($dz = -2; $dz <= 2; ++$dz){
					$px = $lx + $dx;
					$pz = $lz + $dz;
					if($px < 0 || $px > 15 || $pz < 0 || $pz > 15 || ($dx * $dx + $dz * $dz > 6)){
						continue;
					}
					if($this->isSoil($chunk->getBlockStateId($px, $surfaceY, $pz))){
						$chunk->setBlockStateId($px, $surfaceY, $pz, $this->podzolId);
					}
				}
			}
		}
	}

	private function populateNether(VegetationLibrary $library, WorldgenFeatureLibrary $wgLib, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$biome = $this->native->getJavaBiomeAt($bx + 8, 64, $bz + 8);
		$biomeFeatures = $wgLib->biomeVegetalFeatures($biome);
		if($biomeFeatures === []){
			return;
		}

		/** @var array<int, list<array{int, int, int}>> $nyliumByBand */
		$nyliumByBand = [];
		/** @var array<int, list<array{int, int, int}>> $nyliumById */
		$nyliumById = [];
		$scanned = false;

		foreach($biomeFeatures as $pf){
			$vf = $library->feature($pf->feature);
			if($vf === null){
				continue;
			}
			if($vf->type === "nether_vegetation"){
				if(!$scanned){
					$scanned = true;
					for($lx = 0; $lx < 16; ++$lx){
						for($lz = 0; $lz < 16; ++$lz){
							for($y = 32; $y < 118; ++$y){
								$id = $chunk->getBlockStateId($lx, $y, $lz);
								if(($id === $this->crimsonNyliumId || $id === $this->warpedNyliumId)
									&& $chunk->getBlockStateId($lx, $y + 1, $lz) === Block::EMPTY_STATE_ID){
									$nyliumByBand[intdiv($y, 8)][] = [$lx, $y, $lz];
									$nyliumById[$id][] = [$lx, $y, $lz];
								}
							}
						}
					}
				}
				if($nyliumByBand === []){
					continue;
				}
				$prov = $vf->config["provider"] ?? null;
				if(!is_array($prov)){
					continue;
				}
				$wantNylium = str_contains($vf->id, "crimson") ? $this->crimsonNyliumId : $this->warpedNyliumId;
				if(!isset($nyliumById[$wantNylium])){
					continue;
				}
				$spreadW = is_int($vf->config["spreadWidth"] ?? null) ? max(1, $vf->config["spreadWidth"]) : 8;
				$spreadH = is_int($vf->config["spreadHeight"] ?? null) ? max(1, $vf->config["spreadHeight"]) : 4;
				$rng = self::rng($this->seed, "java_nether_veg_pf:{$pf->id}:$chunkX:$chunkZ");
				foreach($nyliumByBand as $bandSpots){
					$count = $pf->evaluateCount($rng, $bx, $bz);
					$spotCount = count($bandSpots);
					for($i = 0; $i < $count; ++$i){
						[$ox, $oy, $oz] = $bandSpots[$rng->nextBoundedInt($spotCount)];
						$attempts = $spreadW * $spreadW;
						for($a = 0; $a < $attempts; ++$a){
							$lx = $ox + $rng->nextBoundedInt($spreadW) - $rng->nextBoundedInt($spreadW);
							$ly = $oy + $rng->nextBoundedInt($spreadH) - $rng->nextBoundedInt($spreadH);
							$lz = $oz + $rng->nextBoundedInt($spreadW) - $rng->nextBoundedInt($spreadW);
							if($lx < 0 || $lx > 15 || $lz < 0 || $lz > 15 || $ly < 32 || $ly >= 118){
								continue;
							}
							if($chunk->getBlockStateId($lx, $ly, $lz) !== $wantNylium
								|| $chunk->getBlockStateId($lx, $ly + 1, $lz) !== Block::EMPTY_STATE_ID){
								continue;
							}
							$entry = $this->pickProviderEntry($prov, $bx + $lx, $bz + $lz, $rng);
							if($entry !== null){
								$chunk->setBlockStateId($lx, $ly + 1, $lz, $entry["stateId"]);
							}
						}
					}
				}
			}elseif($vf->type === "patch" && (($vf->config["placementKind"] ?? "") === "mushroom")){
				$prov = $vf->config["provider"] ?? null;
				if(!is_array($prov)){
					continue;
				}
				$rng = self::rng($this->seed, "java_nether_veg_pf:{$pf->id}:$chunkX:$chunkZ");
				$count = $pf->evaluateCount($rng, $bx, $bz);
				$tries = is_int($vf->config["tries"] ?? null) ? max(1, $vf->config["tries"]) : 32;
				$spread = is_int($vf->config["xzSpread"] ?? null) ? max(0, $vf->config["xzSpread"]) : 7;
				for($i = 0; $i < $count; ++$i){
					$ox = $rng->nextBoundedInt(16);
					$oz = $rng->nextBoundedInt(16);
					$oy = 32 + $rng->nextBoundedInt(80);
					for($t = 0; $t < $tries; ++$t){
						$lx = $ox + $rng->nextBoundedInt($spread + 1) - $rng->nextBoundedInt($spread + 1);
						$lz = $oz + $rng->nextBoundedInt($spread + 1) - $rng->nextBoundedInt($spread + 1);
						$ly = $oy + $rng->nextBoundedInt(7) - 3;
						if($lx < 0 || $lx > 15 || $lz < 0 || $lz > 15 || $ly < 32 || $ly >= 118){
							continue;
						}
						if($chunk->getBlockStateId($lx, $ly + 1, $lz) !== Block::EMPTY_STATE_ID
							|| !$this->isNetherSolid($chunk->getBlockStateId($lx, $ly, $lz))){
							continue;
						}
						$entry = $this->pickProviderEntry($prov, $bx + $lx, $bz + $lz, $rng);
						if($entry !== null){
							$chunk->setBlockStateId($lx, $ly + 1, $lz, $entry["stateId"]);
						}
					}
				}
			}
		}

		// Cross-chunk huge Nether fungi driven by biome placed_feature (count_on_every_layer: 8)
		$loX = $bx - self::FUNGUS_MARGIN;
		$hiX = $bx + 15 + self::FUNGUS_MARGIN;
		$loZ = $bz - self::FUNGUS_MARGIN;
		$hiZ = $bz + 15 + self::FUNGUS_MARGIN;
		for($tcx = $chunkX - 1; $tcx <= $chunkX + 1; ++$tcx){
			for($tcz = $chunkZ - 1; $tcz <= $chunkZ + 1; ++$tcz){
				$tbx = $tcx << 4;
				$tbz = $tcz << 4;
				$cBiome = $this->native->getJavaBiomeAt($tbx + 8, 64, $tbz + 8);
				foreach($wgLib->biomeVegetalFeatures($cBiome) as $pf){
					$feat = $library->feature($pf->feature);
					if($feat === null || $feat->type !== "huge_fungus"){
						continue;
					}
					$rng = self::rng($this->seed, "java_huge_fungus_pf:{$pf->id}:$tcx:$tcz");
					$count = $pf->evaluateCount($rng, $tbx, $tbz);
					for($i = 0; $i < $count; ++$i){
						$wx = $tbx + $rng->nextBoundedInt(16);
						$wz = $tbz + $rng->nextBoundedInt(16);
						$fSeed = $rng->nextInt() & 0x7fffffff;
						if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
							continue;
						}
						if($pf->biomeFilter && !$wgLib->biomeHasPlacedFeature($this->native->getJavaBiomeAt($wx, 64, $wz), $pf->id)){
							continue;
						}
						$frng = new Random($fSeed);
						$stemH = 4 + $frng->nextBoundedInt(9);
						$hatR = $frng->nextBoundedInt(3) === 0 ? 2 : 1;
						if(($wx >> 4) === $chunkX && ($wz >> 4) === $chunkZ){
							$foundY = null;
							$wantBase = (int) ($feat->config["baseStateId"] ?? $this->crimsonNyliumId);
							for($y = 112; $y >= 32; --$y){
								if($chunk->getBlockStateId($wx & 15, $y, $wz & 15) === $wantBase
									&& $chunk->getBlockStateId($wx & 15, $y + 1, $wz & 15) === Block::EMPTY_STATE_ID){
									$foundY = $y + 1;
									break;
								}
							}
							if($foundY === null){
								continue;
							}
							$baseY = $foundY;
						}else{
							$baseY = $this->native->getSurfaceHeight($wx, $wz) + 1;
							if($baseY < 32 || $baseY > 110){
								continue;
							}
						}
						$this->placeHugeFungus($chunk, $chunkX, $chunkZ, $wx, $baseY, $wz, $stemH, $hatR, $frng, $feat->config);
					}
				}
			}
		}
	}

	/** @param array<string, mixed> $cfg */
	private function placeHugeFungus(Chunk $chunk, int $chunkX, int $chunkZ, int $ox, int $baseY, int $oz, int $stemH, int $hatR, Random $r, array $cfg) : void{
		$stemId = is_int($cfg["stemStateId"] ?? null) ? $cfg["stemStateId"] : null;
		$hatId = is_int($cfg["hatStateId"] ?? null) ? $cfg["hatStateId"] : null;
		$decorId = is_int($cfg["decorStateId"] ?? null) ? $cfg["decorStateId"] : null;
		if($stemId === null || $hatId === null || $baseY + $stemH + 2 >= $this->maxY){
			return;
		}
		for($i = 0; $i < $stemH; ++$i){
			$this->setClipped($chunk, $chunkX, $chunkZ, $ox, $baseY + $i, $oz, $stemId, true);
		}
		$hatBottom = $baseY + $stemH - 2;
		$hatTop = $baseY + $stemH;
		for($y = $hatBottom; $y <= $hatTop; ++$y){
			$rad = $y === $hatTop ? max(1, $hatR - 1) : $hatR;
			for($dx = -$rad; $dx <= $rad; ++$dx){
				for($dz = -$rad; $dz <= $rad; ++$dz){
					if($dx === 0 && $dz === 0 && $y < $hatTop){
						continue;
					}
					if(abs($dx) === $rad && abs($dz) === $rad && $r->nextBoundedInt(2) === 0){
						continue;
					}
					$state = ($decorId !== null && $r->nextBoundedInt(16) === 0) ? $decorId : $hatId;
					$this->setClipped($chunk, $chunkX, $chunkZ, $ox + $dx, $y, $oz + $dz, $state, false);
				}
			}
		}
	}

	private function populateEnd(VegetationLibrary $library, WorldgenFeatureLibrary $wgLib, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		if($library->feature("chorus_plant") === null){
			return;
		}
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::CHORUS_MARGIN;
		$hiX = $bx + 15 + self::CHORUS_MARGIN;
		$loZ = $bz - self::CHORUS_MARGIN;
		$hiZ = $bz + 15 + self::CHORUS_MARGIN;

		for($tcx = $chunkX - 1; $tcx <= $chunkX + 1; ++$tcx){
			for($tcz = $chunkZ - 1; $tcz <= $chunkZ + 1; ++$tcz){
				$tbx = $tcx << 4;
				$tbz = $tcz << 4;
				$cBiome = $this->native->getJavaBiomeAt($tbx + 8, 64, $tbz + 8);
				foreach($wgLib->biomeVegetalFeatures($cBiome) as $pf){
					$feat = $library->feature($pf->feature);
					if($feat === null || $feat->type !== "chorus_plant"){
						continue;
					}
					$rng = self::rng($this->seed, "java_chorus_pf:{$pf->id}:$tcx:$tcz");
					$count = $pf->evaluateCount($rng, $tbx, $tbz);
					for($i = 0; $i < $count; ++$i){
						$wx = $tbx + $rng->nextBoundedInt(16);
						$wz = $tbz + $rng->nextBoundedInt(16);
						$cSeed = $rng->nextInt() & 0x7fffffff;
						if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
							continue;
						}
						if($pf->biomeFilter && !$wgLib->biomeHasPlacedFeature($this->native->getJavaBiomeAt($wx, 64, $wz), $pf->id)){
							continue;
						}
						$groundY = $this->native->getSurfaceHeight($wx, $wz);
						if($groundY < 50 || $groundY > 100){
							continue;
						}
						$this->growChorus($chunk, $chunkX, $chunkZ, $wx, $groundY + 1, $wz, $wx, $wz, new Random($cSeed), 0);
					}
				}
			}
		}
	}

	private function growChorus(Chunk $chunk, int $chunkX, int $chunkZ, int $x, int $y, int $z, int $ox, int $oz, Random $r, int $depth) : void{
		$stem = 1 + $r->nextBoundedInt(4);
		if($depth === 0){
			++$stem;
		}
		for($i = 0; $i < $stem; ++$i){
			if($y + $i >= $this->maxY - 2){
				return;
			}
			$this->setClipped($chunk, $chunkX, $chunkZ, $x, $y + $i, $z, $this->chorusPlantId, true);
		}
		$topY = $y + $stem - 1;
		$branched = false;
		if($depth < 4){
			$branches = $r->nextBoundedInt(4);
			if($depth === 0){
				++$branches;
			}
			$dirs = [[0, -1], [1, 0], [0, 1], [-1, 0]];
			for($b = 0; $b < $branches; ++$b){
				[$dx, $dz] = $dirs[$r->nextBoundedInt(4)];
				$nx = $x + $dx;
				$nz = $z + $dz;
				if(abs($nx - $ox) >= 5 || abs($nz - $oz) >= 5){
					continue;
				}
				$this->setClipped($chunk, $chunkX, $chunkZ, $nx, $topY, $nz, $this->chorusPlantId, true);
				$this->growChorus($chunk, $chunkX, $chunkZ, $nx, $topY + 1, $nz, $ox, $oz, $r, $depth + 1);
				$branched = true;
			}
		}
		if(!$branched && $topY + 1 < $this->maxY){
			$this->setClipped($chunk, $chunkX, $chunkZ, $x, $topY + 1, $z, $depth >= 4 ? $this->chorusDeadFlowerId : $this->chorusFlowerId, false);
		}
	}

	/**
	 * @param array<string, mixed> $provider
	 * @return array{stateId: int, topStateId: ?int}|null
	 */
	private function pickProviderEntry(array $provider, int $wx, int $wz, Random $rng) : ?array{
		$kind = $provider["kind"] ?? null;
		if($kind === "simple"){
			$entry = $provider["entry"] ?? null;
			if(is_array($entry) && is_int($entry["stateId"] ?? null)){
				return ["stateId" => $entry["stateId"], "topStateId" => is_int($entry["topStateId"] ?? null) ? $entry["topStateId"] : null];
			}
			return null;
		}
		if($kind === "weighted"){
			$entries = $provider["entries"] ?? [];
			if(!is_array($entries) || $entries === []){
				return null;
			}
			$total = 0;
			foreach($entries as $e){
				if(is_array($e)){
					$total += is_int($e["weight"] ?? null) ? max(1, $e["weight"]) : 1;
				}
			}
			$pick = $rng->nextBoundedInt(max(1, $total));
			foreach($entries as $e){
				if(is_array($e) && is_int($e["stateId"] ?? null)){
					$pick -= is_int($e["weight"] ?? null) ? max(1, $e["weight"]) : 1;
					if($pick < 0){
						return ["stateId" => $e["stateId"], "topStateId" => is_int($e["topStateId"] ?? null) ? $e["topStateId"] : null];
					}
				}
			}
			return null;
		}
		if($kind === "noise" || $kind === "dual_noise"){
			$entries = $provider["entries"] ?? [];
			if(!is_array($entries) || $entries === []){
				return null;
			}
			$seed = is_int($provider["seed"] ?? null) ? $provider["seed"] : 2345;
			$scale = is_float($provider["scale"] ?? null) ? $provider["scale"] : 0.020833334;
			$n = PlacedFeature::smoothNoise($wx * $scale, $wz * $scale, $seed);
			$idx = (int) floor(max(0.0, min(0.9999, ($n + 1.0) * 0.5)) * count($entries));
			$e = $entries[$idx] ?? $entries[0];
			if(is_array($e) && is_int($e["stateId"] ?? null)){
				return ["stateId" => $e["stateId"], "topStateId" => is_int($e["topStateId"] ?? null) ? $e["topStateId"] : null];
			}
			return null;
		}
		if($kind === "noise_threshold"){
			$seed = is_int($provider["seed"] ?? null) ? $provider["seed"] : 2345;
			$scale = is_float($provider["scale"] ?? null) ? $provider["scale"] : 0.005;
			$threshold = is_float($provider["threshold"] ?? null) ? $provider["threshold"] : -0.8;
			$highChance = is_float($provider["highChance"] ?? null) ? $provider["highChance"] : 0.33333334;
			$n = PlacedFeature::smoothNoise($wx * $scale, $wz * $scale, $seed);
			if($n < $threshold){
				$list = $provider["low"] ?? [];
				$picked = is_array($list) && $list !== [] ? $list[$rng->nextBoundedInt(count($list))] : null;
			}elseif($rng->nextFloat() < $highChance){
				$list = $provider["high"] ?? [];
				$picked = is_array($list) && $list !== [] ? $list[$rng->nextBoundedInt(count($list))] : null;
			}else{
				$picked = $provider["default"] ?? null;
			}
			if(is_array($picked) && is_int($picked["stateId"] ?? null)){
				return ["stateId" => $picked["stateId"], "topStateId" => is_int($picked["topStateId"] ?? null) ? $picked["topStateId"] : null];
			}
			return null;
		}
		return null;
	}

	/** @param array<int, int|false> $surfaceCache */
	private function findSurfaceY(Chunk $chunk, int $lx, int $lz, int $wx, int $wz, array &$surfaceCache) : ?int{
		$key = ($lx << 4) | $lz;
		if(!isset($surfaceCache[$key])){
			$h = $this->native->getSurfaceHeight($wx, $wz);
			$surfaceCache[$key] = ($h < Dimension::SEA_LEVEL || $h >= $this->maxY - 2) ? false : $h;
		}
		$h = $surfaceCache[$key];
		if($h === false){
			return null;
		}
		$top = min($this->maxY - 2, $h + 4);
		$bot = max($this->minY + 1, $h - 4);
		for($y = $top; $y >= $bot; --$y){
			if($chunk->getBlockStateId($lx, $y, $lz) !== Block::EMPTY_STATE_ID){
				return $y;
			}
		}
		return null;
	}

	private function hasAdjacentWater(Chunk $chunk, int $lx, int $y, int $lz, int $wx, int $wz) : bool{
		foreach([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dz]){
			$nx = $lx + $dx;
			$nz = $lz + $dz;
			if($nx >= 0 && $nx <= 15 && $nz >= 0 && $nz <= 15){
				if($this->isWater($chunk->getBlockStateId($nx, $y, $nz))){
					return true;
				}
			}elseif($this->native->getSurfaceHeight($wx + $dx, $wz + $dz) < Dimension::SEA_LEVEL){
				return true;
			}
		}
		return false;
	}

	private function setMushroomStem(Chunk $chunk, int $chunkX, int $chunkZ, int $wx, int $wy, int $wz, int $stateId) : void{
		if(($wx >> 4) !== $chunkX || ($wz >> 4) !== $chunkZ || $wy < $this->minY || $wy > $this->maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($this->canReplaceMushroomStem($chunk->getBlockStateId($lx, $wy, $lz))){
			$chunk->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function canReplaceMushroomStem(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return true;
		}
		if(!isset($this->mushroomStemReplaceableCache[$stateId])){
			$blk = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->mushroomStemReplaceableCache[$stateId] = $blk->canBeReplaced() || $blk instanceof Leaves;
		}
		return $this->mushroomStemReplaceableCache[$stateId];
	}

	private function setClipped(Chunk $chunk, int $chunkX, int $chunkZ, int $wx, int $wy, int $wz, int $stateId, bool $overwrite) : void{
		if(($wx >> 4) !== $chunkX || ($wz >> 4) !== $chunkZ || $wy < $this->minY || $wy > $this->maxY){
			return;
		}
		$lx = $wx & 15;
		$lz = $wz & 15;
		if($overwrite || $this->isReplaceable($chunk->getBlockStateId($lx, $wy, $lz))){
			$chunk->setBlockStateId($lx, $wy, $lz, $stateId);
		}
	}

	private function bambooState(bool $thick, int $leafSize) : int{
		$key = ($thick ? 4 : 0) | $leafSize;
		return $this->bambooStates[$key] ??= VanillaBlocks::BAMBOO()
			->setThick($thick)
			->setLeafSize($leafSize)
			->getStateId();
	}

	private function isSoil(int $stateId) : bool{
		return $this->soilCache[$stateId] ??= ($stateId === $this->grassId || $stateId === $this->dirtId || $stateId === $this->podzolId);
	}

	private function isSand(int $stateId) : bool{
		if(!isset($this->sandCache[$stateId])){
			$tid = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->getTypeId();
			$this->sandCache[$stateId] = $tid === BlockTypeIds::SAND || $tid === BlockTypeIds::RED_SAND;
		}
		return $this->sandCache[$stateId];
	}

	private function isDeadBushSoil(int $stateId) : bool{
		if(!isset($this->deadBushSoilCache[$stateId])){
			$tid = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->getTypeId();
			$this->deadBushSoilCache[$stateId] = $tid === BlockTypeIds::SAND
				|| $tid === BlockTypeIds::RED_SAND
				|| $tid === BlockTypeIds::HARDENED_CLAY
				|| $tid === BlockTypeIds::STAINED_CLAY
				|| $tid === BlockTypeIds::GRASS
				|| $tid === BlockTypeIds::DIRT
				|| $tid === BlockTypeIds::PODZOL
				|| $tid === BlockTypeIds::MUD;
		}
		return $this->deadBushSoilCache[$stateId];
	}

	private function isWater(int $stateId) : bool{
		if($stateId === $this->waterId){
			return true;
		}
		if(!isset($this->waterCache[$stateId])){
			$blk = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->waterCache[$stateId] = $blk instanceof Liquid && $blk->getTypeId() === BlockTypeIds::WATER;
		}
		return $this->waterCache[$stateId];
	}

	private function isMushroomSoil(int $stateId) : bool{
		if(!isset($this->mushroomSoilCache[$stateId])){
			$tid = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->getTypeId();
			$this->mushroomSoilCache[$stateId] = $tid === BlockTypeIds::GRASS || $tid === BlockTypeIds::DIRT
				|| $tid === BlockTypeIds::PODZOL || $tid === BlockTypeIds::MYCELIUM;
		}
		return $this->mushroomSoilCache[$stateId];
	}

	private function isNetherSolid(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return false;
		}
		return $this->netherSolidCache[$stateId] ??= RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->isSolid();
	}

	private function isReplaceable(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return true;
		}
		return $this->replaceableCache[$stateId] ??= RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->canBeReplaced();
	}

	private static function rng(int $seed, string $salt) : Random{
		return new Random((int) hexdec(substr(hash("xxh64", "$seed:$salt"), 0, 8)) & 0x7fffffff);
	}
}
