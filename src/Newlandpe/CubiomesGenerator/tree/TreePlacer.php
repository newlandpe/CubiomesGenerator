<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\structure\StructurePlanner;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function hash;
use function hexdec;
use function substr;

/**
 * Places vanilla Java Edition configured_feature trees across chunk borders
 * deterministically from (seed, world cell).
 */
final class TreePlacer{

	/** Margin covering mega jungle/spruce canopies, cherry branches and mangrove roots. */
	private const MARGIN = 12;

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
		if($library === null){
			return;
		}
		$bx = $chunkX << 4;
		$bz = $chunkZ << 4;
		$loX = $bx - self::MARGIN;
		$hiX = $bx + 15 + self::MARGIN;
		$loZ = $bz - self::MARGIN;
		$hiZ = $bz + 15 + self::MARGIN;

		/** @var array<string, list<array{type: string, x: int, z: int}>> $structCache */
		$structCache = [];
		/** @var array<string, list<PlacedPiece>> $pieceCache */
		$pieceCache = [];

		for($cx = $loX >> 2; $cx <= $hiX >> 2; ++$cx){
			for($cz = $loZ >> 2; $cz <= $hiZ >> 2; ++$cz){
				$rng = new Random((int) hexdec(substr(hash("xxh64", "$this->seed:java_tree:$cx:$cz"), 0, 8)) & 0x7fffffff);
				$wx = ($cx << 2) + $rng->nextBoundedInt(3);
				$wz = ($cz << 2) + $rng->nextBoundedInt(3);
				if($wx < $loX || $wx > $hiX || $wz < $loZ || $wz > $hiZ){
					continue;
				}
				$chance = $rng->nextBoundedInt(1000);
				$roll = $rng->nextBoundedInt(100);
				$groundY = $this->native->getSurfaceHeight($wx, $wz);
				$biome = $this->native->getJavaBiomeAt($wx, $groundY, $wz);
				$choice = self::chooseTree($biome, $chance, $roll);
				if($choice === null){
					continue;
				}
				$feature = $library->feature($choice);
				if($feature === null && $choice === "pale_oak"){
					$feature = $library->feature("dark_oak");
				}
				if($feature === null){
					continue;
				}
				$minGround = $feature->allowSubmerged ? Dimension::SEA_LEVEL - 2 : Dimension::SEA_LEVEL;
				if($groundY < $minGround || $groundY >= $this->maxY - 4){
					continue;
				}
				// Query by the tree's owning chunk so every neighboring chunk agrees on allow/block.
				$tcx = $wx >> 4;
				$tcz = $wz >> 4;
				$ckey = "$tcx:$tcz";
				$structs = $structCache[$ckey] ??= $this->native->getStructuresForChunk($tcx, $tcz);
				if($planner !== null){
					$pieces = $pieceCache[$ckey] ??= $this->surfacePieces($structs, $planner);
					if($this->isBlockedByPieces($pieces, $wx, $groundY, $wz)){
						continue;
					}
				}elseif($this->isBlockedByStructure($structs, $wx, $wz)){
					continue;
				}
				$this->generator->generate($feature, $rng, $chunk, $chunkX, $chunkZ, $wx, $groundY, $wz, $this->minY, $this->maxY);
			}
		}
	}

	/**
	 * Maps a Java Edition biome ID + deterministic rolls to a configured_feature name.
	 */
	public static function chooseTree(int $biomeId, int $chance, int $roll) : ?string{
		return match($biomeId){
			// forest / wooded_hills
			4, 18 => $chance < 500
				? ($roll < 18 ? "birch" : ($roll < 28 ? "fancy_oak" : "oak"))
				: null,
			// flower_forest
			132 => $chance < 300
				? ($roll < 35 ? "birch" : ($roll < 50 ? "fancy_oak" : "oak"))
				: null,
			// birch_forest / birch_forest_hills
			27, 28 => $chance < 500 ? "birch" : null,
			// old_growth_birch_forest (tall_birch_forest / hills)
			155, 156 => $chance < 500
				? ($roll < 50 ? "super_birch_bees_0002" : "birch")
				: null,
			// dark_forest / dark_forest_hills
			29, 157 => $chance < 800
				? ($roll < 80 ? "dark_oak" : ($roll < 90 ? "birch" : "oak"))
				: null,
			// pale_garden
			186 => $chance < 800 ? "pale_oak" : null,
			// taiga / taiga_hills / taiga_mountains / snowy_taiga*
			5, 19, 30, 31, 133, 158 => $chance < 500
				? ($roll < 33 ? "pine" : "spruce")
				: null,
			// old_growth_pine_taiga / old_growth_spruce_taiga*
			32, 33, 160, 161 => $chance < 550
				? ($roll < 25 ? "mega_pine" : ($roll < 45 ? "mega_spruce" : ($roll < 70 ? "pine" : "spruce")))
				: null,
			// grove
			178 => $chance < 400
				? ($roll < 35 ? "pine" : "spruce")
				: null,
			// jungle / jungle_hills / modified_jungle / bamboo_jungle*
			21, 22, 149, 168, 169 => $chance < 800
				? ($roll < 18 ? "mega_jungle_tree" : ($roll < 52 ? "jungle_tree" : ($roll < 90 ? "jungle_bush" : "fancy_oak")))
				: null,
			// sparse_jungle (jungle_edge)
			23, 151 => $chance < 150
				? ($roll < 55 ? "jungle_tree_no_vine" : ($roll < 75 ? "jungle_bush" : "oak"))
				: null,
			// savanna / savanna_plateau / windswept_savanna*
			35, 36, 163, 164 => $chance < 70
				? ($roll < 80 ? "acacia" : "oak")
				: null,
			// swamp / swamp_hills
			6, 134 => $chance < 100 ? "swamp_oak" : null,
			// mangrove_swamp
			184 => $chance < 450
				? ($roll < 15 ? "tall_mangrove" : "mangrove")
				: null,
			// cherry_grove
			185 => $chance < 150 ? "cherry" : null,
			// windswept_forest (wooded_mountains) / windswept_hills
			3, 34 => $chance < 150
				? ($roll < 60 ? "spruce" : "oak")
				: null,
			// wooded_badlands
			38 => $chance < 80 ? "oak" : null,
			// meadow
			177 => $chance < 6
				? ($roll < 50 ? "birch" : "fancy_oak")
				: null,
			// plains / sunflower_plains / river
			1, 7, 129 => $chance < 5
				? ($roll < 20 ? "fancy_oak" : "oak")
				: null,
			// snowy_plains
			12 => $chance < 6 ? "spruce" : null,
			default => null,
		};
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
}
