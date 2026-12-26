<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\tree;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function hash;
use function hexdec;
use function substr;

/**
 * Places Bedrock Dedicated Server minecraft:tree_feature trees across chunk
 * borders deterministically from (seed, world cell).
 */
final class TreePlacer{

	/** Margin covering mega spruce/jungle canopies, cherry branches and mangrove roots. */
	private const MARGIN = 10;

	/** Structure clearance radii (mirrors ext-cubiomes features.c). */
	private const CLEARANCE = [
		"village" => 64,
		"pillager_outpost" => 24,
		"igloo" => 10,
		"shipwreck" => 14,
		"ruined_portal" => 10,
	];

	private readonly BdsTreeGenerator $generator;

	public function __construct(
		private readonly WorldGenerator $native,
		private readonly int $seed,
		private readonly int $minY,
		private readonly int $maxY
	){
		$this->generator = new BdsTreeGenerator();
	}

	public function populate(Chunk $chunk, int $chunkX, int $chunkZ) : void{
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

		/** @var list<array{type: string, x: int, z: int}>|null $structures */
		$structures = null;

		for($cx = $loX >> 2; $cx <= $hiX >> 2; ++$cx){
			for($cz = $loZ >> 2; $cz <= $hiZ >> 2; ++$cz){
				$rng = new Random((int) hexdec(substr(hash("xxh64", "$this->seed:bds_tree:$cx:$cz"), 0, 8)) & 0x7fffffff);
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
				if($feature === null){
					continue;
				}
				$minGround = $feature->allowSubmerged ? Dimension::SEA_LEVEL - 2 : Dimension::SEA_LEVEL;
				if($groundY < $minGround || $groundY >= $this->maxY - 4){
					continue;
				}
				if($structures === null){
					$structures = $this->native->getStructuresForChunk($chunkX, $chunkZ);
				}
				if($this->isBlockedByStructure($structures, $wx, $wz)){
					continue;
				}
				$this->generator->generate($feature, $rng, $chunk, $chunkX, $chunkZ, $wx, $groundY, $wz, $this->minY, $this->maxY);
			}
		}
	}

	/**
	 * Maps a Java Edition biome ID + deterministic rolls to a BDS feature name.
	 */
	public static function chooseTree(int $biomeId, int $chance, int $roll) : ?string{
		return match($biomeId){
			// forest / wooded_hills
			4, 18 => $chance < 500
				? ($roll < 18 ? "birch_tree_feature" : ($roll < 28 ? "fancy_oak_tree_feature" : ($roll < 31 ? "fallen_oak_tree_feature" : "oak_tree_feature")))
				: null,
			// flower_forest
			132 => $chance < 300
				? ($roll < 35 ? "birch_tree_feature" : ($roll < 50 ? "fancy_oak_tree_feature" : "oak_tree_feature"))
				: null,
			// birch_forest / birch_forest_hills
			27, 28 => $chance < 500
				? ($roll < 3 ? "fallen_birch_tree_feature" : "birch_tree_feature")
				: null,
			// old_growth_birch_forest (tall_birch_forest / hills)
			155, 156 => $chance < 500
				? ($roll < 3 ? "fallen_super_birch_tree_feature" : "super_birch_tree_feature")
				: null,
			// dark_forest / dark_forest_hills
			29, 157 => $chance < 800
				? ($roll < 80 ? "roofed_tree_feature" : ($roll < 90 ? "birch_tree_feature" : "oak_tree_feature"))
				: null,
			// pale_garden
			186 => $chance < 800 ? "pale_oak_tree_feature" : null,
			// taiga / taiga_hills / taiga_mountains / snowy_taiga*
			5, 19, 30, 31, 133, 158 => $chance < 500
				? ($roll < 28 ? "pine_tree_feature" : ($roll < 31 ? "fallen_spruce_tree_feature" : "spruce_tree_feature"))
				: null,
			// giant_tree_taiga / giant_spruce_taiga*
			32, 33, 160, 161 => $chance < 550
				? ($roll < 25 ? "mega_pine_tree_feature" : ($roll < 45 ? "mega_spruce_tree_feature" : ($roll < 70 ? "pine_tree_feature" : "spruce_tree_feature")))
				: null,
			// grove
			178 => $chance < 400
				? ($roll < 35 ? "mountain_pine_tree_feature" : "mountain_spruce_tree_feature")
				: null,
			// jungle / jungle_hills / modified_jungle / bamboo_jungle*
			21, 22, 149, 168, 169 => $chance < 800
				? ($roll < 15 ? "mega_jungle_tree_feature" : ($roll < 50 ? "undecorated_jungle_tree_with_vines_feature" : ($roll < 88 ? "jungle_bush_feature" : ($roll < 91 ? "fallen_jungle_tree_feature" : "fancy_oak_tree_feature"))))
				: null,
			// sparse_jungle (jungle_edge)
			23, 151 => $chance < 150
				? ($roll < 55 ? "jungle_tree_feature" : ($roll < 75 ? "jungle_bush_feature" : "oak_tree_feature"))
				: null,
			// savanna / savanna_plateau / windswept_savanna*
			35, 36, 163, 164 => $chance < 70
				? ($roll < 80 ? "savanna_tree_feature" : "oak_tree_feature")
				: null,
			// swamp / swamp_hills
			6, 134 => $chance < 100 ? "swamp_tree_feature" : null,
			// mangrove_swamp
			184 => $chance < 450
				? ($roll < 15 ? "tall_mangrove_tree_feature" : "mangrove_tree_feature")
				: null,
			// cherry_grove
			185 => $chance < 150 ? "cherry_tree_feature" : null,
			// windswept_forest (wooded_mountains) / mountains
			3, 34 => $chance < 150
				? ($roll < 60 ? "mountain_spruce_tree_feature" : "oak_tree_feature")
				: null,
			// wooded_badlands_plateau
			38 => $chance < 80 ? "oak_tree_feature" : null,
			// meadow
			177 => $chance < 6
				? ($roll < 50 ? "birch_tree_feature" : "fancy_oak_tree_feature")
				: null,
			// plains / sunflower_plains / river
			1, 7, 129 => $chance < 5
				? ($roll < 20 ? "fancy_oak_tree_feature" : "oak_tree_feature")
				: null,
			// snowy_plains
			12 => $chance < 6 ? "spruce_tree_feature" : null,
			default => null,
		};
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
