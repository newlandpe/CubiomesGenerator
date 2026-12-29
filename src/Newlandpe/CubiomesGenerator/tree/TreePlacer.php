<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\structure\StructurePlanner;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\worldgen\FeatureSelector;
use Newlandpe\CubiomesGenerator\worldgen\PlacedFeature;
use Newlandpe\CubiomesGenerator\worldgen\WorldgenFeatureLibrary;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function array_key_first;
use function count;
use function hash;
use function hexdec;
use function max;
use function min;
use function spl_object_id;
use function substr;

/**
 * Places vanilla Java Edition configured_feature trees across chunk borders
 * using exact counts, rarities, water-depth filters, and random_selector
 * chances loaded from worldgen/biome/, worldgen/placed_feature/, and
 * worldgen/configured_feature/.
 */
final class TreePlacer{

	/** Margin covering mega jungle/spruce canopies, cherry branches and mangrove roots. */
	private const MARGIN = 12;

	private const CACHE_SIZE = 64;

	/** Structure clearance radii used when no StructurePlanner is provided. */
	private const CLEARANCE = [
		"village" => 84,
		"pillager_outpost" => 36,
		"mansion" => 52,
		"igloo" => 10,
		"shipwreck" => 14,
		"ruined_portal" => 10,
		"desert_pyramid" => 16,
		"jungle_temple" => 16,
		"swamp_hut" => 12,
		"trail_ruins" => 16,
		"abandoned_camp" => 14,
	];

	/** Surface structures whose pieces may clear or overwrite trees. */
	private const SURFACE_STRUCTURES = [
		"village" => true,
		"pillager_outpost" => true,
		"mansion" => true,
		"igloo" => true,
		"shipwreck" => true,
		"ruined_portal" => true,
		"desert_pyramid" => true,
		"jungle_temple" => true,
		"swamp_hut" => true,
		"trail_ruins" => true,
		"abandoned_camp" => true,
		"desert_well" => true,
	];

	private readonly JavaTreeGenerator $generator;

	/** @var array<string, list<array{wx: int, groundY: int, wz: int, feature: string, seed: int}>> */
	private array $chunkCache = [];

	public function __construct(
		private readonly WorldGenerator $native,
		private readonly int $seed,
		private readonly int $minY,
		private readonly int $maxY
	){
		$this->generator = new JavaTreeGenerator();
	}

	public function populate(Chunk $chunk, int $chunkX, int $chunkZ, ?StructurePlanner $planner = null) : void{
		$library = TreeLibrary::get();
		$wgLib = WorldgenFeatureLibrary::get();
		if($library === null || $wgLib === null){
			return;
		}
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::MARGIN;
		$hiX = $bx + 15 + self::MARGIN;
		$loZ = $bz - self::MARGIN;
		$hiZ = $bz + 15 + self::MARGIN;

		for($tcx = $chunkX - 1; $tcx <= $chunkX + 1; ++$tcx){
			for($tcz = $chunkZ - 1; $tcz <= $chunkZ + 1; ++$tcz){
				$planned = $this->planChunkTrees($tcx, $tcz, $library, $wgLib, $planner);
				foreach($planned as $entry){
					if($entry["wx"] < $loX || $entry["wx"] > $hiX || $entry["wz"] < $loZ || $entry["wz"] > $hiZ){
						continue;
					}
					$feat = $library->feature($entry["feature"]);
					if($feat !== null){
						$this->generator->generate(
							$feat,
							new Random($entry["seed"]),
							$chunk,
							$chunkX,
							$chunkZ,
							$entry["wx"],
							$entry["groundY"],
							$entry["wz"],
							$this->minY,
							$this->maxY
						);
					}
				}
			}
		}
	}

	/**
	 * @return list<array{wx: int, groundY: int, wz: int, feature: string, seed: int}>
	 */
	private function planChunkTrees(
		int $tcx,
		int $tcz,
		TreeLibrary $library,
		WorldgenFeatureLibrary $wgLib,
		?StructurePlanner $planner
	) : array{
		$cacheKey = ($planner !== null ? spl_object_id($planner) : 0) . ":$tcx:$tcz";
		if(isset($this->chunkCache[$cacheKey])){
			return $this->chunkCache[$cacheKey];
		}

		$bx = $tcx << 4;
		$bz = $tcz << 4;
		$centerH = $this->native->getSurfaceHeight($bx + 8, $bz + 8);
		$chunkBiome = $this->native->getJavaBiomeAt($bx + 8, max($this->minY, min($this->maxY, $centerH)), $bz + 8);

		/** @var list<array{PlacedFeature, FeatureSelector}> $treeFeatures */
		$treeFeatures = [];
		foreach($wgLib->biomeVegetalFeatures($chunkBiome) as $pf){
			$selector = $wgLib->selector($pf->feature);
			if($selector === null){
				continue;
			}
			$hasTree = false;
			foreach($selector->referencedFeatures() as $ref){
				if($this->resolveTreeFeature($library, $ref) !== null){
					$hasTree = true;
					break;
				}
			}
			if($hasTree){
				$treeFeatures[] = [$pf, $selector];
			}
		}

		if($treeFeatures === []){
			return $this->storeCache($cacheKey, []);
		}

		$structs = $this->native->getStructuresForChunk($tcx, $tcz);
		$pieces = $planner !== null ? $this->surfacePieces($structs, $planner) : null;

		/** @var list<array{int, int, int}> $placedOrigins */
		$placedOrigins = [];
		/** @var list<array{wx: int, groundY: int, wz: int, feature: string, seed: int}> $result */
		$result = [];

		foreach($treeFeatures as [$pf, $selector]){
			$rng = self::rng($this->seed, "java_tree_pf:{$pf->id}:$tcx:$tcz");
			$count = $pf->evaluateCount($rng, $bx, $bz);
			for($i = 0; $i < $count; ++$i){
				$wx = $bx + $rng->nextBoundedInt(16);
				$wz = $bz + $rng->nextBoundedInt(16);
				$pickedName = $selector->pick($rng);
				$treeSeed = $rng->nextInt() & 0x7fffffff;

				$feat = $this->resolveTreeFeature($library, $pickedName);
				if($feat === null){
					continue;
				}
				$groundY = $this->native->getSurfaceHeight($wx, $wz);
				$maxDepth = $pf->maxWaterDepth ?? ($feat->allowSubmerged ? 2 : 0);
				$minGround = Dimension::SEA_LEVEL - $maxDepth;
				if($groundY < $minGround || $groundY >= $this->maxY - 4){
					continue;
				}
				if($pf->biomeFilter){
					$posBiome = $this->native->getJavaBiomeAt($wx, $groundY, $wz);
					if(!$wgLib->biomeHasPlacedFeature($posBiome, $pf->id)){
						continue;
					}
				}
				$isDouble = $feat->trunkType === "giant_trunk_placer"
					|| $feat->trunkType === "mega_jungle_trunk_placer"
					|| $feat->trunkType === "dark_oak_trunk_placer";
				$spacing = $isDouble ? 3 : ($feat->foliageType === "bush_foliage_placer" ? 1 : 2);
				$tooClose = false;
				foreach($placedOrigins as [$ox, $oz, $os]){
					$need = max($spacing, $os);
					if(abs($wx - $ox) < $need && abs($wz - $oz) < $need){
						$tooClose = true;
						break;
					}
				}
				if($tooClose){
					continue;
				}
				if($pieces !== null ? $this->isBlockedByPieces($pieces, $wx, $groundY, $wz) : $this->isBlockedByStructure($structs, $wx, $wz)){
					continue;
				}
				$placedOrigins[] = [$wx, $wz, $spacing];
				$result[] = [
					"wx" => $wx,
					"groundY" => $groundY,
					"wz" => $wz,
					"feature" => $feat->id,
					"seed" => $treeSeed,
				];
			}
		}

		return $this->storeCache($cacheKey, $result);
	}

	/**
	 * @param list<array{wx: int, groundY: int, wz: int, feature: string, seed: int}> $entries
	 * @return list<array{wx: int, groundY: int, wz: int, feature: string, seed: int}>
	 */
	private function storeCache(string $key, array $entries) : array{
		if(count($this->chunkCache) >= self::CACHE_SIZE){
			unset($this->chunkCache[array_key_first($this->chunkCache)]);
		}
		$this->chunkCache[$key] = $entries;
		return $entries;
	}

	private function resolveTreeFeature(TreeLibrary $library, string $name) : ?TreeFeature{
		$feat = $library->feature($name);
		if($feat === null && $name === "pale_oak"){
			return $library->feature("dark_oak");
		}
		return $feat;
	}

	/**
	 * @param list<array{type: string, x: int, z: int}> $structures
	 * @return list<PlacedPiece>
	 */
	private function surfacePieces(array $structures, StructurePlanner $planner) : array{
		$pieces = [];
		foreach($structures as $structure){
			if(!isset(self::SURFACE_STRUCTURES[$structure["type"]])){
				continue;
			}
			foreach($planner->plan($structure) as $piece){
				$pieces[] = $piece;
			}
		}
		return $pieces;
	}

	/** @param list<PlacedPiece> $pieces */
	private function isBlockedByPieces(array $pieces, int $wx, int $groundY, int $wz) : bool{
		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0){
				$pad = 2;
			}else{
				if($piece->y + $piece->template->sizeY + 2 < $groundY){
					continue;
				}
				$pad = (($piece->flags & PlacedPiece::BEARD_THIN) !== 0 ? PlacedPiece::BEARD_MARGIN : 0) + 4;
			}
			if($wx >= $piece->x - $pad
				&& $wx <= $piece->x + $piece->template->sizeX - 1 + $pad
				&& $wz >= $piece->z - $pad
				&& $wz <= $piece->z + $piece->template->sizeZ - 1 + $pad){
				return true;
			}
		}
		return false;
	}

	/** @param list<array{type: string, x: int, z: int}> $structures */
	private function isBlockedByStructure(array $structures, int $wx, int $wz) : bool{
		foreach($structures as $structure){
			$radius = self::CLEARANCE[$structure["type"]] ?? 0;
			if($radius > 0 && abs($wx - $structure["x"] - 8) <= $radius && abs($wz - $structure["z"] - 8) <= $radius){
				return true;
			}
		}
		return false;
	}

	private static function rng(int $seed, string $salt) : Random{
		return new Random((int) hexdec(substr(hash("xxh64", "$seed:$salt"), 0, 8)) & 0x7fffffff);
	}
}
