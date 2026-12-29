<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\vegetation;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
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
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;
use function sin;
use function substr;

/**
 * Deterministic multi-dimension vegetation placer backed by Java Edition
 * worldgen/configured_feature JSON definitions in datapack/.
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
	private array $waterCache = [];
	/** @var array<int, bool> */
	private array $mushroomSoilCache = [];
	/** @var array<int, bool> */
	private array $replaceableCache = [];
	/** @var array<int, bool> */
	private array $mushroomStemReplaceableCache = [];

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
		if($library === null){
			return;
		}
		match($this->dimension){
			\Cubiomes\DIM_OVERWORLD => $this->populateOverworld($library, $chunk, $chunkX, $chunkZ),
			\Cubiomes\DIM_NETHER => $this->populateNether($library, $chunk, $chunkX, $chunkZ),
			\Cubiomes\DIM_END => $this->populateEnd($library, $chunk, $chunkX, $chunkZ),
			default => null,
		};
	}

	private function populateOverworld(VegetationLibrary $library, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$this->populateHugeMushrooms($library, $chunk, $chunkX, $chunkZ);

		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$centerH = $this->native->getSurfaceHeight($bx + 8, $bz + 8);
		$biome = $this->native->getJavaBiomeAt($bx + 8, max($this->minY, min($this->maxY, $centerH)), $bz + 8);
		$rng = self::rng($this->seed, "java_veg:$chunkX:$chunkZ");

		$patches = match($biome){
			// plains
			1 => [
				["patch_grass", 3],
				["patch_tall_grass", 1],
				["flower_plain", 2],
				...($rng->nextBoundedInt(16) === 0 ? [["patch_pumpkin", 1]] : []),
			],
			// sunflower_plains
			129 => [
				["patch_grass", 3],
				["patch_sunflower", 3],
				["flower_plain", 2],
				...($rng->nextBoundedInt(16) === 0 ? [["patch_pumpkin", 1]] : []),
			],
			// forest / wooded_hills
			4, 18 => [
				["patch_grass", 2],
				["flower_default", 2],
				["forest_flowers", 1],
				...($rng->nextBoundedInt(4) === 0 ? [["patch_brown_mushroom", 1]] : []),
				...($rng->nextBoundedInt(4) === 0 ? [["patch_red_mushroom", 1]] : []),
				...($rng->nextBoundedInt(16) === 0 ? [["patch_pumpkin", 1]] : []),
			],
			// flower_forest
			132 => [
				["flower_flower_forest", 5],
				["forest_flowers", 2],
				["patch_grass", 2],
			],
			// birch_forest / old_growth_birch_forest
			27, 28, 155, 156 => [
				["patch_grass", 2],
				["flower_default", 2],
				["forest_flowers", 2],
			],
			// meadow
			177 => [
				["flower_meadow", 5],
			],
			// cherry_grove
			185 => [
				["flower_cherry", 5],
				["patch_grass", 2],
			],
			// dark_forest / dark_forest_hills
			29, 157 => [
				["patch_grass", 2],
				["flower_default", 1],
				["forest_flowers", 1],
				["patch_brown_mushroom", 1],
				["patch_red_mushroom", 1],
			],
			// taiga / old_growth_*_taiga / snowy_taiga / grove
			5, 19, 30, 31, 32, 33, 133, 158, 160, 161, 178 => [
				["patch_grass", 2],
				["patch_large_fern", 2],
				...($rng->nextBoundedInt(3) === 0 ? [["patch_berry_bush", 1]] : []),
				...($rng->nextBoundedInt(3) === 0 ? [["patch_brown_mushroom", 1]] : []),
				...($rng->nextBoundedInt(3) === 0 ? [["patch_red_mushroom", 1]] : []),
				...($rng->nextBoundedInt(2) === 0 ? [["flower_default", 1]] : []),
			],
			// jungle / jungle_hills / sparse_jungle / modified_jungle*
			21, 22, 23, 149, 151 => [
				["patch_grass_jungle", 4],
				...($rng->nextBoundedInt(4) === 0 ? [["patch_melon", 1]] : []),
				...($rng->nextBoundedInt(3) === 0 ? [["bamboo_some_podzol", 1]] : []),
				["flower_default", 1],
			],
			// bamboo_jungle / bamboo_jungle_hills
			168, 169 => [
				["bamboo_some_podzol", 6],
				["patch_grass_jungle", 3],
				...($rng->nextBoundedInt(4) === 0 ? [["patch_melon", 1]] : []),
			],
			// swamp / swamp_hills / mangrove_swamp
			6, 134, 184 => [
				["flower_swamp", 2],
				["patch_waterlily", 3],
				["patch_grass", 2],
				["patch_dead_bush", 1],
				["patch_brown_mushroom", 1],
				["patch_red_mushroom", 1],
			],
			// savanna / savanna_plateau / windswept_savanna*
			35, 36, 163, 164 => [
				["patch_grass", 3],
				["patch_tall_grass", 2],
				["flower_default", 1],
			],
			// desert / desert_hills / desert_lakes
			2, 17, 130 => [
				["patch_cactus", 2],
				["patch_dead_bush", 2],
			],
			// badlands / wooded_badlands / eroded_badlands
			37, 38, 39, 165, 166, 167 => [
				["patch_cactus", 1],
				["patch_dead_bush", 3],
			],
			// mushroom_fields / mushroom_field_shore
			14, 15 => [
				["patch_brown_mushroom", 2],
				["patch_red_mushroom", 2],
			],
			// snowy / frozen biomes: skip grass/flowers
			10, 11, 12, 13, 26, 46, 50, 140, 179, 180, 181, 182 => [],
			default => [
				["patch_grass", 1],
				...($rng->nextBoundedInt(2) === 0 ? [["flower_default", 1]] : []),
			],
		};

		foreach($patches as [$featureName, $repeats]){
			$feature = $library->feature($featureName);
			if($feature === null){
				continue;
			}
			for($i = 0; $i < $repeats; ++$i){
				$lx = $rng->nextBoundedInt(16);
				$lz = $rng->nextBoundedInt(16);
				if($feature->type === "bamboo"){
					$this->placeBamboo($chunk, $chunkX, $chunkZ, $lx, $lz, $rng, (float) ($feature->config["podzolChance"] ?? 0.2));
				}elseif($feature->type === "patch"){
					$this->placePatch($chunk, $chunkX, $chunkZ, $lx, $lz, $rng, $feature->config);
				}
			}
		}

		// Water-edge sugar cane in non-frozen biomes
		if(!in_array($biome, [10, 11, 12, 13, 26, 46, 50, 140, 179, 180, 181, 182], true)){
			$cane = $library->feature("patch_sugar_cane");
			if($cane !== null && $cane->type === "patch"){
				for($i = 0; $i < 2; ++$i){
					$this->placePatch($chunk, $chunkX, $chunkZ, $rng->nextBoundedInt(16), $rng->nextBoundedInt(16), $rng, $cane->config);
				}
			}
		}
	}

	private function populateHugeMushrooms(VegetationLibrary $library, Chunk $chunk, int $chunkX, int $chunkZ) : void{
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

		for($cx = $loX >> 2; $cx <= $hiX >> 2; ++$cx){
			for($cz = $loZ >> 2; $cz <= $hiZ >> 2; ++$cz){
				$rng = self::rng($this->seed, "java_huge_mush:$cx:$cz");
				$wx = ($cx << 2) + $rng->nextBoundedInt(3);
				$wz = ($cz << 2) + $rng->nextBoundedInt(3);
				$chance = $rng->nextBoundedInt(1000);
				$pickRed = $rng->nextBoundedInt(2) === 0;
				$height = 4 + $rng->nextBoundedInt(3);
				$tall = $rng->nextBoundedInt(12) === 0;
				if($tall){
					$height *= 2;
				}
				if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
					continue;
				}
				$groundY = $this->native->getSurfaceHeight($wx, $wz);
				if($groundY < Dimension::SEA_LEVEL || $groundY + $height + 2 >= $this->maxY){
					continue;
				}
				$biome = $this->native->getJavaBiomeAt($wx, $groundY, $wz);
				$threshold = match($biome){
					14, 15 => 120, // mushroom_fields
					29, 157 => 45, // dark_forest
					default => 0,
				};
				if($chance >= $threshold){
					continue;
				}
				$feat = $pickRed ? ($red ?? $brown) : ($brown ?? $red);
				$this->placeHugeMushroom($chunk, $chunkX, $chunkZ, $wx, $groundY + 1, $wz, $height, $feat->config);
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

	/** @param array<string, mixed> $cfg */
	private function placePatch(Chunk $chunk, int $chunkX, int $chunkZ, int $originX, int $originZ, Random $rng, array $cfg) : void{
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
				$this->placePatch($chunk, $chunkX, $chunkZ, $originX, $originZ, $rng, $chosen);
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

			$surfaceY = $this->findSurfaceY($chunk, $lx, $lz, $wx, $wz);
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

			if($placementKind === "grass_only"){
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

	private function placeBamboo(Chunk $chunk, int $chunkX, int $chunkZ, int $lx, int $lz, Random $rng, float $podzolChance) : void{
		$wx = ($chunkX << 4) + $lx;
		$wz = ($chunkZ << 4) + $lz;
		$surfaceY = $this->findSurfaceY($chunk, $lx, $lz, $wx, $wz);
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

	private function populateNether(VegetationLibrary $library, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		$crimsonVeg = $library->feature("crimson_forest_vegetation");
		$warpedVeg = $library->feature("warped_forest_vegetation");
		$sprouts = $library->feature("nether_sprouts");
		$crimsonFungus = $library->feature("crimson_fungus");
		$warpedFungus = $library->feature("warped_fungus");
		if($crimsonVeg === null && $warpedVeg === null && $crimsonFungus === null && $warpedFungus === null){
			return;
		}

		$rng = self::rng($this->seed, "java_nether_veg:$chunkX:$chunkZ");
		for($lx = 0; $lx < 16; ++$lx){
			for($lz = 0; $lz < 16; ++$lz){
				for($y = 32; $y < 118; ++$y){
					$id = $chunk->getBlockStateId($lx, $y, $lz);
					if($id !== $this->crimsonNyliumId && $id !== $this->warpedNyliumId){
						continue;
					}
					if($chunk->getBlockStateId($lx, $y + 1, $lz) !== Block::EMPTY_STATE_ID){
						continue;
					}
					$roll = $rng->nextBoundedInt(100);
					if($id === $this->crimsonNyliumId){
						if($roll < 42 && $crimsonVeg !== null){
							$prov = $crimsonVeg->config["provider"] ?? null;
							$entry = is_array($prov) ? $this->pickProviderEntry($prov, ($chunkX << 4) + $lx, ($chunkZ << 4) + $lz, $rng) : null;
							if($entry !== null){
								$chunk->setBlockStateId($lx, $y + 1, $lz, $entry["stateId"]);
							}
						}
					}else{
						if($roll < 36 && $warpedVeg !== null){
							$prov = $warpedVeg->config["provider"] ?? null;
							$entry = is_array($prov) ? $this->pickProviderEntry($prov, ($chunkX << 4) + $lx, ($chunkZ << 4) + $lz, $rng) : null;
							if($entry !== null){
								$chunk->setBlockStateId($lx, $y + 1, $lz, $entry["stateId"]);
							}
						}elseif($roll < 52 && $sprouts !== null){
							$prov = $sprouts->config["provider"] ?? null;
							$entry = is_array($prov) ? $this->pickProviderEntry($prov, ($chunkX << 4) + $lx, ($chunkZ << 4) + $lz, $rng) : null;
							if($entry !== null){
								$chunk->setBlockStateId($lx, $y + 1, $lz, $entry["stateId"]);
							}
						}
					}
				}
			}
		}

		// Cross-chunk huge Nether fungi
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::FUNGUS_MARGIN;
		$hiX = $bx + 15 + self::FUNGUS_MARGIN;
		$loZ = $bz - self::FUNGUS_MARGIN;
		$hiZ = $bz + 15 + self::FUNGUS_MARGIN;
		for($cx = $loX >> 3; $cx <= $hiX >> 3; ++$cx){
			for($cz = $loZ >> 3; $cz <= $hiZ >> 3; ++$cz){
				$frng = self::rng($this->seed, "java_huge_fungus:$cx:$cz");
				$wx = ($cx << 3) + $frng->nextBoundedInt(7);
				$wz = ($cz << 3) + $frng->nextBoundedInt(7);
				$stemH = 4 + $frng->nextBoundedInt(9);
				$hatR = $frng->nextBoundedInt(3) === 0 ? 2 : 1;
				$biome = $this->native->getJavaBiomeAt($wx, 64, $wz);
				$feat = match($biome){
					171 => $crimsonFungus, // crimson_forest
					172 => $warpedFungus,  // warped_forest
					default => null,
				};
				if($feat === null || $wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
					continue;
				}
				// Use deterministic floor height from noise sampling via column when inside chunk or nominal Y
				$baseY = 34 + $frng->nextBoundedInt(60);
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

	private function populateEnd(VegetationLibrary $library, Chunk $chunk, int $chunkX, int $chunkZ) : void{
		if($library->feature("chorus_plant") === null){
			return;
		}
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::CHORUS_MARGIN;
		$hiX = $bx + 15 + self::CHORUS_MARGIN;
		$loZ = $bz - self::CHORUS_MARGIN;
		$hiZ = $bz + 15 + self::CHORUS_MARGIN;

		for($cx = $loX >> 3; $cx <= $hiX >> 3; ++$cx){
			for($cz = $loZ >> 3; $cz <= $hiZ >> 3; ++$cz){
				$rng = self::rng($this->seed, "java_chorus:$cx:$cz");
				$wx = ($cx << 3) + $rng->nextBoundedInt(7);
				$wz = ($cz << 3) + $rng->nextBoundedInt(7);
				$chance = $rng->nextBoundedInt(100);
				if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ || $chance >= 38){
					continue;
				}
				if($this->native->getJavaBiomeAt($wx, 64, $wz) !== 42){ // end_highlands
					continue;
				}
				$groundY = $this->native->getSurfaceHeight($wx, $wz);
				if($groundY < 50 || $groundY > 100){
					continue;
				}
				$this->growChorus($chunk, $chunkX, $chunkZ, $wx, $groundY + 1, $wz, $wx, $wz, $rng, 0);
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
			$n = self::smoothNoise($wx * $scale, $wz * $scale, $seed);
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
			$n = self::smoothNoise($wx * $scale, $wz * $scale, $seed);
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

	private function findSurfaceY(Chunk $chunk, int $lx, int $lz, int $wx, int $wz) : ?int{
		$h = $this->native->getSurfaceHeight($wx, $wz);
		if($h < Dimension::SEA_LEVEL || $h >= $this->maxY - 2){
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

	private function isReplaceable(int $stateId) : bool{
		if($stateId === Block::EMPTY_STATE_ID){
			return true;
		}
		return $this->replaceableCache[$stateId] ??= RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId)->canBeReplaced();
	}

	private static function smoothNoise(float $x, float $z, int $seed) : float{
		$ix = (int) floor($x);
		$iz = (int) floor($z);
		$fx = $x - $ix;
		$fz = $z - $iz;
		$u = $fx * $fx * (3.0 - 2.0 * $fx);
		$v = $fz * $fz * (3.0 - 2.0 * $fz);

		$a = self::hashFloat($ix, $iz, $seed);
		$b = self::hashFloat($ix + 1, $iz, $seed);
		$c = self::hashFloat($ix, $iz + 1, $seed);
		$d = self::hashFloat($ix + 1, $iz + 1, $seed);

		$x1 = $a + ($b - $a) * $u;
		$x2 = $c + ($d - $c) * $u;
		return $x1 + ($x2 - $x1) * $v;
	}

	private static function hashFloat(int $x, int $z, int $seed) : float{
		$n = sin($x * 127.1 + $z * 311.7 + ($seed & 0xffff) * 0.13) * 43758.5453123;
		return ($n - floor($n)) * 2.0 - 1.0;
	}

	private static function rng(int $seed, string $salt) : Random{
		return new Random((int) hexdec(substr(hash("xxh64", "$seed:$salt"), 0, 8)) & 0x7fffffff);
	}
}
