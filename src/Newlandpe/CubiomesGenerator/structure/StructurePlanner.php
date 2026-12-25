<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use Cubiomes\WorldGenerator;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\utils\CoralType;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function abs;
use function array_key_first;
use function count;
use function hash;
use function hexdec;
use function max;
use function min;
use function preg_match;
use function substr;

/**
 * Decides which pieces make up a structure and where they go. The result is a
 * pure function of (seed, type, position), so every chunk which a structure
 * touches arrives at the same plan on its own.
 */
final class StructurePlanner{

	private const SEA_LEVEL = 62;
	private const PORTAL_MIN_Y = (Chunk::MIN_SUBCHUNK_INDEX << 4) + 15;
	private const CACHE_SIZE = 64;

	/** @var list<array{placement: string, weight: float}> */
	private const PORTAL_STANDARD_SETUPS = [
		["placement" => "underground", "weight" => 0.5],
		["placement" => "on_land_surface", "weight" => 0.5],
	];
	/** @var list<array{placement: string, weight: float}> */
	private const PORTAL_MOUNTAIN_SETUPS = [
		["placement" => "in_mountain", "weight" => 0.5],
		["placement" => "on_land_surface", "weight" => 0.5],
	];

	/** @var array<string, list<PlacedPiece>> */
	private array $cache = [];

	public function __construct(
		private readonly ?StructureLibrary $library,
		private readonly WorldGenerator $native,
		private readonly int $seed
	){}

	private function template(string $name) : ?StructureTemplate{
		return $this->library?->template($name);
	}

	/** @return list<string> */
	private function pool(string $pool) : array{
		return $this->library?->pool($pool) ?? [];
	}

	/**
	 * @param array{type: string, x: int, z: int, y?: int, rotation?: int, fossilIndex?: int, sx?: int, sy?: int, sz?: int, numOreBlocks?: int} $structure an entry of getStructuresForChunk() or Features::near()
	 * @return list<PlacedPiece> empty for structures without templates
	 */
	public function plan(array $structure) : array{
		["type" => $type, "x" => $x, "z" => $z] = $structure;
		$key = "$type:$x:$z";
		if(!isset($this->cache[$key])){
			if(count($this->cache) >= self::CACHE_SIZE){
				unset($this->cache[array_key_first($this->cache)]);
			}
			$random = new Random((int) hexdec(substr(hash("xxh64", "$this->seed:$key"), 0, 8)) & 0x7fffffff);
			$this->cache[$key] = match($type){
				"village" => $this->village($random, $x, $z),
				"pillager_outpost" => $this->outpost($random, $x, $z),
				"trail_ruins" => $this->trailRuins($random, $x, $z),
				"ancient_city" => $this->ancientCity($random, $x, $z),
				"trial_chambers" => $this->trialChambers($random, $x, $z),
				"igloo" => $this->igloo($random, $x, $z),
				"shipwreck" => $this->shipwreck($random, $x, $z),
				"ocean_ruin" => $this->oceanRuin($random, $x, $z),
				"ruined_portal" => $this->ruinedPortal($random, $x, $z),
				"ruined_portal_n" => $this->ruinedPortalNether($random, $x, $z),
				"mansion" => $this->mansion($random, $x, $z),
				"bastion" => $this->bastion($random, $x, $z),
				"nether_fossil" => $this->netherFossil($random, $x, $z),
				"end_city" => $this->endCity($x, $z),
				"fossil" => $this->fossil($random, $structure, false),
				"deep_fossil" => $this->fossil($random, $structure, true),
				"coral" => $this->coral($random, $x, $z),
				"buried_treasure" => ProceduralStructures::buriedTreasure($this->native, $x, $z),
				"desert_well" => ProceduralStructures::desertWell($this->native, $x, $z),
				"geode" => ProceduralStructures::geode($random, $x, $z),
				"desert_pyramid" => ProceduralStructures::desertPyramid($this->native, $x, $z),
				"jungle_temple" => ProceduralStructures::jungleTemple($this->native, $x, $z),
				"swamp_hut" => ProceduralStructures::swampHut($this->native, $x, $z),
				"monument" => ProceduralStructures::monument($this->native, $x, $z),
				"mineshaft" => ProceduralStructures::mineshaft($this->native, $random, $x, $z),
				"stronghold" => ProceduralStructures::stronghold($this->native, $random, $x, $z),
				"abandoned_camp" => ProceduralStructures::abandonedCamp($this->native, $x, $z),
				"fortress" => ProceduralStructures::fortress($this->native, $x, $z),
				"end_gateway" => ProceduralStructures::endGateway($this->native, $x, $z),
				"end_island" => ProceduralStructures::endIsland($random, $this->native, $x, $z),
				default => [],
			};
		}
		return $this->cache[$key];
	}

	private function surface(int $x, int $z) : int{
		return $this->native->getSurfaceHeight($x, $z);
	}

	private function biome(int $x, int $z) : int{
		return $this->native->getJavaBiomeAt($x, max(self::SEA_LEVEL, $this->surface($x, $z)), $z);
	}

	/** @param list<string> $names */
	private function pick(Random $random, array $names) : ?StructureTemplate{
		return $names === [] ? null : $this->template($names[$random->nextBoundedInt(count($names))]);
	}

	/**
	 * @return list<array{x: int, z: int, lootTable: string, lootSeed: int}>
	 */
	private function collectChests(string $type, int $x, int $z) : array{
		$chests = [];
		foreach($this->native->getStructurePieces($type, $x, $z) as $piece){
			foreach($piece["chests"] as $chest){
				$chests[] = $chest;
			}
		}
		return $chests;
	}

	/**
	 * A single rotated template centred on the start chunk.
	 *
	 * @param list<array{x: int, z: int, lootTable: string, lootSeed: int}> $chestLoot
	 * @return list<PlacedPiece>
	 */
	private function single(Random $random, ?StructureTemplate $template, int $x, int $z, int $sink, int $flags, bool $onSea = false, ?int $rotation = null, array $chestLoot = []) : array{
		if($template === null){
			return [];
		}
		$template = $template->rotated(($rotation ?? $random->nextBoundedInt(4)) & 3);
		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$ground = $this->surface($x + 8, $z + 8);
		if($onSea){
			$ground = max($ground, self::SEA_LEVEL);
		}
		if($ground < self::SEA_LEVEL){
			$flags = ($flags & ~(PlacedPiece::CLEAR | PlacedPiece::FOUNDATION)) | PlacedPiece::FLOOD;
		}
		return [new PlacedPiece($template, $px, $ground - $sink, $pz, $flags, VanillaBlocks::DIRT()->getStateId(), $chestLoot)];
	}

	private function village(Random $random, int $x, int $z) : array{
		if($this->library === null){
			return [];
		}
		$style = match($this->biome($x + 8, $z + 8)){
			2, 17, 130 => "desert",
			35, 36, 163, 164 => "savanna",
			12, 13, 26, 30, 31, 140 => "snowy",
			5, 19, 133 => "taiga",
			default => "plains",
		};
		$variant = $this->native->getStructureVariant("village", $x, $z);
		$start = null;
		if($variant !== null){
			$centerName = match($style){
				"plains" => $variant["start"] === 0 ? "plains_fountain_01" : "plains_meeting_point_{$variant["start"]}",
				default => "{$style}_meeting_point_{$variant["start"]}",
			};
			if($variant["abandoned"]){
				$start = $this->template("village/$style/zombie/town_centers/$centerName");
			}
			$start ??= $this->template("village/$style/town_centers/$centerName");
		}
		if($start === null){
			$pool = [];
			if($variant !== null && $variant["abandoned"]){
				$pool = $this->pool("village/$style/zombie/town_centers");
			}
			if($pool === []){
				$pool = $this->pool("village/$style/town_centers");
			}
			$start = $this->pick($random, $pool);
		}
		if($start === null){
			return [];
		}
		$rotation = $variant !== null ? ($variant["rotation"] & 3) : $random->nextBoundedInt(4);
		$start = $start->rotated($rotation);
		$px = $x + 8 - ($start->sizeX >> 1);
		$pz = $z + 8 - ($start->sizeZ >> 1);
		$y = max(self::SEA_LEVEL, $this->surface($x + 8, $z + 8));
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 88, 6, true);
		$foundation = ($style === "desert" ? VanillaBlocks::SANDSTONE() : VanillaBlocks::DIRT())->getStateId();

		$pieces = [];
		foreach($assembler->assemble($start, $px, $y, $pz) as $p){
			$flags = $p["terrain"] ? PlacedPiece::TERRAIN : PlacedPiece::CLEAR | PlacedPiece::FOUNDATION;
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $flags, $foundation);
		}
		return $pieces;
	}

	private function outpost(Random $random, int $x, int $z) : array{
		$tower = $this->template("pillageroutpost/watchtower");
		$flags = PlacedPiece::CLEAR | PlacedPiece::FOUNDATION;
		$variant = $this->native->getStructureVariant("pillager_outpost", $x, $z);
		$pieces = $this->single(
			$random,
			$tower,
			$x,
			$z,
			0,
			$flags,
			true,
			$variant !== null ? ($variant["rotation"] & 3) : null,
			$this->collectChests("pillager_outpost", $x, $z)
		);
		if($pieces === []){
			return [];
		}
		$features = ["feature_cage1", "feature_cage2", "feature_logs", "feature_targets", "feature_tent1", "feature_tent2"];
		//one feature in up to three of the four directions around the tower
		foreach([[-18, -4], [14, -4], [-4, -18], [-4, 14]] as $i => [$dx, $dz]){
			if($i === 3 || $random->nextBoundedInt(2) === 0){
				continue;
			}
			$feature = $this->template("pillageroutpost/" . $features[$random->nextBoundedInt(count($features))]);
			if($feature !== null){
				$fx = $x + 8 + $dx;
				$fz = $z + 8 + $dz;
				$pieces[] = new PlacedPiece($feature, $fx, max(self::SEA_LEVEL, $this->surface($fx + 4, $fz + 4)), $fz,
					$flags, VanillaBlocks::DIRT()->getStateId());
			}
		}
		return $pieces;
	}

	/** @return list<PlacedPiece> */
	private function buried(Random $random, ?StructureTemplate $start, int $x, int $y, int $z, int $radius, int $depth) : array{
		if($this->library === null || $start === null){
			return [];
		}
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, $radius, $depth, false);
		$pieces = [];
		foreach($assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), $y, $z + 8 - ($start->sizeZ >> 1)) as $p){
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"]);
		}
		return $pieces;
	}

	private function trailRuins(Random $random, int $x, int $z) : array{
		$start = $this->pick($random, ["trail_ruins/tower/tower_1", "trail_ruins/tower/tower_2",
			"trail_ruins/tower/tower_3", "trail_ruins/tower/tower_4", "trail_ruins/tower/tower_5"]);
		return $this->buried($random, $start?->rotated($random->nextBoundedInt(4)), $x, $this->surface($x + 8, $z + 8) - 15, $z, 72, 7);
	}

	private function ancientCity(Random $random, int $x, int $z) : array{
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("ancient_city", $x, $z);
		if($variant !== null){
			$idx = max(1, min(3, $variant["start"]));
			$start = $this->template("ancient_city/city_center/city_center_$idx")
				?? $this->pick($random, $this->pool("ancient_city/city_center"));
			$rot = $variant["rotation"] & 3;
			//finders.c puts the city anchor (24 blocks above the floor) at y = -27
			$y = $variant["y"] - 24;
		}else{
			$start = $this->pick($random, $this->pool("ancient_city/city_center"));
			$rot = $random->nextBoundedInt(4);
			$y = -51;
		}
		return $this->buried($random, $start?->rotated($rot), $x, $y, $z, 116, 7);
	}

	/** @return list<PlacedPiece> */
	private function trialChambers(Random $random, int $x, int $z) : array{
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("trial_chambers", $x, $z);
		if($variant !== null){
			$startIdx = 1 + ($variant["start"] & 1);
			$start = $this->template("trial_chambers/corridor/end_$startIdx")
				?? $this->pick($random, $this->pool("trial_chambers/corridor"));
			$rot = $variant["rotation"] & 3;
			$y = max(-45, min(-15, $variant["y"]));
		}else{
			$start = $this->template("trial_chambers/corridor/end_1")
				?? $this->pick($random, $this->pool("trial_chambers/corridor"));
			$rot = $random->nextBoundedInt(4);
			$y = -20;
		}
		if($start === null){
			return [];
		}
		$start = $start->rotated($rot);
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 88, 6, false);
		$pieces = [];
		foreach($assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), $y, $z + 8 - ($start->sizeZ >> 1)) as $p){
			$chestLoot = [];
			foreach($p["template"]->tileBlocks as $index => $block){
				if(!$block instanceof \pocketmine\block\Chest && !$block instanceof \pocketmine\block\Barrel){
					continue;
				}
				[$lx, $ly, $lz] = $p["template"]->position($index);
				$wx = $p["x"] + $lx;
				$wy = $p["y"] + $ly;
				$wz = $p["z"] + $lz;
				$seedHash = hash("xxh64", "$this->seed:trial_chambers:$wx:$wy:$wz");
				$roll = (int) hexdec(substr($seedHash, 0, 8)) % 100;
				$lootTable = match(true){
					$roll < 50 => "chests/trial_chambers/reward_common",
					$roll < 75 => "chests/trial_chambers/reward_rare",
					$roll < 90 => "chests/trial_chambers/reward",
					default => "chests/trial_chambers/reward_unique",
				};
				$lootSeed = (int) hexdec(substr($seedHash, 0, 15));
				$chestLoot[] = ["x" => $wx, "z" => $wz, "lootTable" => $lootTable, "lootSeed" => $lootSeed];
			}
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], 0, null, $chestLoot);
		}
		return $pieces;
	}

	/** @return list<PlacedPiece> */
	private function bastion(Random $random, int $x, int $z) : array{
		if($this->library === null){
			return [];
		}
		$variant = $this->native->getStructureVariant("bastion", $x, $z);
		$startIdx = $variant !== null ? $variant["start"] : $random->nextBoundedInt(4);
		$startName = match($startIdx){
			0 => "bastion/units/air_base",
			1 => "bastion/hoglin_stable/air_base",
			2 => "bastion/treasure/big_air_full",
			default => "bastion/bridge/starting_pieces/entrance_base",
		};
		$start = $this->template($startName);
		if($start === null){
			return [];
		}
		$rot = $variant !== null ? ($variant["rotation"] & 3) : $random->nextBoundedInt(4);
		$start = $start->rotated($rot);
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, 64, 6, false);
		$raw = $assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), 33, $z + 8 - ($start->sizeZ >> 1));
		if($raw === []){
			return [];
		}

		$allChests = $this->collectChests("bastion", $x, $z);
		$assigned = [];
		$perPiece = [];
		foreach($raw as $i => $p){
			$perPiece[$i] = [];
			foreach($allChests as $ci => $chest){
				if($chest["x"] >= $p["x"] && $chest["x"] < $p["x"] + $p["template"]->sizeX
					&& $chest["z"] >= $p["z"] && $chest["z"] < $p["z"] + $p["template"]->sizeZ){
					$perPiece[$i][] = $chest;
					$assigned[$ci] = true;
				}
			}
		}
		$unmatched = [];
		foreach($allChests as $ci => $chest){
			if(!isset($assigned[$ci])){
				$unmatched[] = $chest;
			}
		}
		if($unmatched !== []){
			foreach($raw as $i => $p){
				$hasChest = false;
				foreach($p["template"]->tileBlocks as $block){
					if($block instanceof \pocketmine\block\Chest){
						$hasChest = true;
						break;
					}
				}
				if($hasChest){
					foreach($unmatched as $chest){
						$perPiece[$i][] = $chest;
					}
					break;
				}
			}
		}

		$pieces = [];
		foreach($raw as $i => $p){
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], 0, null, $perPiece[$i]);
		}
		return $pieces;
	}

	/** @return list<PlacedPiece> */
	private function netherFossil(Random $random, int $x, int $z) : array{
		$variant = $this->native->getStructureVariant("nether_fossil", $x, $z);
		$idx = 1 + ($variant !== null ? ($variant["start"] % 14) : $random->nextBoundedInt(14));
		$template = $this->template("nether_fossils/fossil_$idx");
		if($template === null){
			return [];
		}
		$rot = $variant !== null ? ($variant["rotation"] & 3) : $random->nextBoundedInt(4);
		$px = $x + ($variant !== null ? $variant["x"] : $random->nextBoundedInt(16));
		$pz = $z + ($variant !== null ? $variant["z"] : $random->nextBoundedInt(16));
		$py = max(32, min(108, $variant !== null ? $variant["y"] : (34 + $random->nextBoundedInt(60))));
		return [new PlacedPiece($template->rotated($rot), $px, $py, $pz)];
	}

	/** @return list<PlacedPiece> */
	private function ruinedPortalNether(Random $random, int $x, int $z) : array{
		$variant = $this->native->getStructureVariant("ruined_portal_n", $x, $z);
		if($variant !== null){
			$giant = $variant["giant"];
			$idx = $giant ? max(1, min(3, $variant["start"])) : max(1, min(10, $variant["start"]));
			$rotation = $variant["rotation"] & 3;
			$mirror = $variant["mirror"];
		}else{
			$giant = $random->nextFloat() < 0.05;
			$idx = $giant ? (1 + $random->nextBoundedInt(3)) : (1 + $random->nextBoundedInt(10));
			$rotation = $random->nextBoundedInt(4);
			$mirror = $random->nextFloat() >= 0.5;
		}
		$template = $this->template("ruined_portal/" . ($giant ? "giant_portal_$idx" : "portal_$idx"));
		if($template === null){
			return [];
		}
		if($mirror){
			$template = $template->mirrored(false);
		}
		$template = $template->rotated($rotation);
		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$py = max(32, min(100, $this->surface($x + 8, $z + 8)));
		return [new PlacedPiece($template, $px, $py, $pz, PlacedPiece::CLEAR, VanillaBlocks::NETHERRACK()->getStateId(), $this->collectChests("ruined_portal_n", $x, $z))];
	}

	/** @return list<PlacedPiece> */
	private function endCity(int $x, int $z) : array{
		$ground = $this->surface($x + 8, $z + 8);
		if($ground < 50){
			return [];
		}
		$nativePieces = $this->native->getStructurePieces("end_city", $x, $z, 256);
		if($nativePieces === []){
			return [];
		}
		$ox = $x + 8;
		$oz = $z + 8;
		$pieces = [];
		foreach($nativePieces as $p){
			$template = $this->template("endcity/{$p["name"]}");
			if($template === null){
				continue;
			}
			$rot = $p["rotation"] & 3;
			$template = $template->rotated($rot);
			$px = ($rot === 1 || $rot === 2) ? $p["x"] - $template->sizeX + 1 : $p["x"];
			$pz = ($rot === 2 || $rot === 3) ? $p["z"] - $template->sizeZ + 1 : $p["z"];
			$py = $ground + $p["y"];
			if(abs($px - $ox) > 96 || abs($px + $template->sizeX - $ox) > 96
				|| abs($pz - $oz) > 96 || abs($pz + $template->sizeZ - $oz) > 96){
				continue;
			}
			if($py < 1 || $py + $template->sizeY > 127){
				continue;
			}
			$pieces[] = new PlacedPiece($template, $px, $py, $pz, 0, null, $p["chests"]);
		}
		return $pieces;
	}

	private function igloo(Random $random, int $x, int $z) : array{
		$variant = $this->native->getStructureVariant("igloo", $x, $z);
		$basement = $variant !== null ? $variant["basement"] : ($random->nextBoundedInt(2) === 0);
		$segments = $variant !== null ? max(1, $variant["size"]) : (4 + $random->nextBoundedInt(8));
		$rotation = $variant !== null ? (($variant["mirror"] ? 2 : 0) | ($variant["rotation"] & 1)) : null;
		$template = $this->template($basement ? "igloo/igloo_top_trapdoor" : "igloo/igloo_top_no_trapdoor");
		if($basement && $template !== null){
			$template = $this->iglooWithBasement($template, $segments);
		}
		if($template === null){
			return [];
		}
		//no flooded huts where the biome edge dips below the water line
		if($this->surface($x + 8, $z + 8) < self::SEA_LEVEL){
			return [];
		}
		$sink = 0;
		if($basement){
			//keep the lab above bedrock
			$ground = $this->surface($x + 8, $z + 8);
			$top = $this->template("igloo/igloo_top_trapdoor");
			$sink = $template->sizeY - ($top->sizeY ?? 0);
			if($ground - $sink < -50){
				return [];
			}
		}
		$chestLoot = $basement ? $this->collectChests("igloo", $x, $z) : [];
		return $this->single($random, $template, $x, $z, $sink, PlacedPiece::CLEAR, false, $rotation, $chestLoot);
	}

	/** Stacks laboratory, ladder shaft and hut so that ladders meet the trapdoor. */
	private function iglooWithBasement(StructureTemplate $top, int $segments) : StructureTemplate{
		$middle = $this->template("igloo/igloo_middle");
		$bottom = $this->template("igloo/igloo_bottom");
		$trapdoor = self::find($top, static fn(int $id) => self::isA($id, "Trapdoor"));
		$shaft = $middle === null ? null : self::find($middle, static fn(int $id) => self::isA($id, "Ladder"));
		$exit = $bottom === null ? null : self::find($bottom, static fn(int $id) => self::isA($id, "Ladder"));
		if($trapdoor === null || $shaft === null || $exit === null){
			return $top;
		}
		[$x, , $z] = $trapdoor;
		$parts = [[$bottom, $x - $exit[0], -$segments * $middle->sizeY - $bottom->sizeY, $z - $exit[2]]];
		for($i = 1; $i <= $segments; ++$i){
			$parts[] = [$middle, $x - $shaft[0], -$i * $middle->sizeY, $z - $shaft[2]];
		}
		$parts[] = [$top, 0, 0, 0];
		return StructureTemplate::merge($parts);
	}

	private static function isA(int $stateId, string $class) : bool{
		$block = \pocketmine\block\RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
		return $block instanceof ("pocketmine\\block\\$class");
	}

	/**
	 * @param \Closure(int) : bool $matches
	 * @return array{int, int, int}|null
	 */
	private static function find(StructureTemplate $t, \Closure $matches) : ?array{
		foreach($t->blocks as $index => $id){
			if($matches($id)){
				return $t->position($index);
			}
		}
		return null;
	}

	private function shipwreck(Random $random, int $x, int $z) : array{
		$beached = $this->surface($x + 8, $z + 8) >= self::SEA_LEVEL - 2;
		$variant = $this->native->getStructureVariant("shipwreck", $x, $z);
		$rotation = $variant !== null ? ($variant["rotation"] & 3) : null;
		$nativePieces = $this->native->getStructurePieces("shipwreck", $x, $z);
		$template = null;
		$chests = [];
		if($nativePieces !== []){
			$pieceName = $nativePieces[0]["name"];
			$chests = $nativePieces[0]["chests"];
			if(str_starts_with($pieceName, "shipwreck/")){
				$short = substr($pieceName, 10);
				$template = $this->template("shipwreck/$short")
					?? $this->template("shipwreck/" . str_replace("_", "", $short));
			}
		}
		if($template === null){
			$ships = $this->pool("shipwreck");
			if($beached){
				$ships = array_values(array_filter($ships, static fn(string $n) => !str_contains($n, "upsidedown")));
			}
			$template = $this->pick($random, $ships);
		}
		return $this->single($random, $template, $x, $z, $beached ? 3 : 1, PlacedPiece::FLOOD, false, $rotation, $chests);
	}

	private function oceanRuin(Random $random, int $x, int $z) : array{
		$nativePieces = $this->native->getStructurePieces("ocean_ruin", $x, $z);
		if($nativePieces !== []){
			$unique = [];
			foreach($nativePieces as $p){
				$key = "{$p["x"]}:{$p["z"]}";
				if(!isset($unique[$key])){
					$unique[$key] = $p;
				}elseif($p["chests"] !== []){
					$unique[$key]["chests"] = $p["chests"];
				}
			}
			$pieces = [];
			$ox = $x + 8;
			$oz = $z + 8;
			$foundation = VanillaBlocks::DIRT()->getStateId();
			foreach($unique as $entry){
				$templateName = self::oceanRuinTemplateName($entry["name"]);
				$template = $templateName !== null ? $this->template($templateName) : null;
				if($template === null){
					$warm = str_contains($entry["name"], "warm");
					$big = str_contains($entry["name"], "big");
					$ruins = array_values(array_filter($this->pool("ruin"), static function(string $n) use ($warm, $big) : bool{
						return str_contains($n, "warm") === $warm && str_contains($n, "big") === $big
							&& ($warm || str_ends_with($n, "_brick"));
					}));
					$template = $this->pick($random, $ruins);
				}
				if($template === null){
					continue;
				}
				$rot = $entry["rotation"] & 3;
				$template = $template->rotated($rot);
				$px = ($rot === 1 || $rot === 2) ? $entry["x"] - $template->sizeX + 1 : $entry["x"];
				$pz = ($rot === 2 || $rot === 3) ? $entry["z"] - $template->sizeZ + 1 : $entry["z"];
				if(abs($px - $ox) > 48 || abs($px + $template->sizeX - $ox) > 48
					|| abs($pz - $oz) > 48 || abs($pz + $template->sizeZ - $oz) > 48){
					continue;
				}
				$y = $this->surface($px + ($template->sizeX >> 1), $pz + ($template->sizeZ >> 1)) - 1;
				$pieces[] = new PlacedPiece($template, $px, $y, $pz, PlacedPiece::FLOOD, $foundation, $entry["chests"]);
			}
			if($pieces !== []){
				return $pieces;
			}
		}

		//warm_ocean, lukewarm_ocean, deep_lukewarm_ocean, deep_warm_ocean
		$warm = in_array($this->biome($x + 8, $z + 8), [44, 45, 47, 48], true);
		$big = $random->nextBoundedInt(10) < 3;
		$ruins = array_values(array_filter($this->pool("ruin"), static function(string $n) use ($warm, $big) : bool{
			return str_contains($n, "warm") === $warm && str_contains($n, "big") === $big
				&& ($warm || str_ends_with($n, "_brick"));
		}));
		return $this->single($random, $this->pick($random, $ruins), $x, $z, 1, PlacedPiece::FLOOD);
	}

	private static function oceanRuinTemplateName(string $javaName) : ?string{
		if(preg_match('~^underwater_ruin/(big_)?warm_(\d+)$~D', $javaName, $m) === 1){
			return "ruin/{$m[1]}ruin_warm{$m[2]}";
		}
		if(preg_match('~^underwater_ruin/(big_)?(brick|cracked|mossy)_(\d+)$~D', $javaName, $m) === 1){
			return "ruin/{$m[1]}ruin{$m[3]}_{$m[2]}";
		}
		return null;
	}

	private function ruinedPortal(Random $random, int $x, int $z) : array{
		$biome = $this->biome($x + 8, $z + 8);
		$setupGroups = [];
		if($biome === 2){
			$setupGroups[] = [["placement" => "partly_buried", "weight" => 1.0]];
		}
		if(in_array($biome, [21, 23, 168], true)){
			$setupGroups[] = [["placement" => "on_land_surface", "weight" => 1.0]];
		}
		if(in_array($biome, [6, 184], true)){
			$setupGroups[] = [["placement" => "on_ocean_floor", "weight" => 1.0]];
		}
		if(in_array($biome, [0, 10, 24, 44, 45, 46, 47, 48, 49, 50], true)){
			$setupGroups[] = [["placement" => "on_ocean_floor", "weight" => 1.0]];
		}
		if(in_array($biome, [
			3, 25, 34, 36, 37, 38, 39, 131, 163, 164, 165, 166, 167, 177, 179, 180, 181, 182, 185,
		], true)){
			$setupGroups[] = self::PORTAL_MOUNTAIN_SETUPS;
		}
		if(in_array($biome, [
			1, 4, 5, 7, 11, 12, 14, 16, 26, 27, 29, 30, 32, 35, 129, 132, 133, 140, 155, 158, 159, 160, 174, 175, 178,
		], true)){
			$setupGroups[] = self::PORTAL_STANDARD_SETUPS;
		}
		if($setupGroups === []){
			$setupGroups[] = self::PORTAL_STANDARD_SETUPS;
		}
		//Each matching vanilla portal configuration has structure-set weight 1.
		$setups = $setupGroups[$random->nextBoundedInt(count($setupGroups))];
		$placement = $setups[0]["placement"];
		if(count($setups) > 1){
			$totalWeight = array_sum(array_column($setups, "weight"));
			$roll = $random->nextFloat() * $totalWeight;
			foreach($setups as $setup){
				$roll -= $setup["weight"];
				if($roll < 0.0){
					$placement = $setup["placement"];
					break;
				}
			}
		}

		$variant = $this->native->getStructureVariant("ruined_portal", $x, $z);
		if($variant !== null){
			$giant = $variant["giant"];
			$idx = $giant ? max(1, min(3, $variant["start"])) : max(1, min(10, $variant["start"]));
			$rotation = $variant["rotation"] & 3;
			$mirror = $variant["mirror"];
			if($variant["underground"]){
				$placement = $variant["biome"] === 3 ? "in_mountain" : "underground";
			}
		}else{
			$giant = $random->nextFloat() < 0.05;
			$idx = $giant ? (1 + $random->nextBoundedInt(3)) : (1 + $random->nextBoundedInt(10));
			$rotation = $random->nextBoundedInt(4);
			$mirror = $random->nextFloat() >= 0.5;
		}
		$name = "ruined_portal/" . ($giant ? "giant_portal_$idx" : "portal_$idx");
		$template = $this->template($name);
		if($template === null){
			return [];
		}
		if($mirror){
			$template = $template->mirrored(false);
		}
		$template = $template->rotated($rotation);

		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$minX = $px;
		$maxX = $px + $template->sizeX - 1;
		$minZ = $pz;
		$maxZ = $pz + $template->sizeZ - 1;
		$height = $this->surface(intdiv($minX + $maxX, 2), intdiv($minZ + $maxZ, 2));
		$topCandidate = match($placement){
			"in_mountain" => self::choosePortalHeight(70, $height - $template->sizeY, $random),
			"underground" => self::choosePortalHeight(self::PORTAL_MIN_Y, $height - $template->sizeY, $random),
			"partly_buried" => $height - $template->sizeY + 2 + $random->nextBoundedInt(7),
			default => $height,
		};

		//Descend until three footprint corners have a solid surface at this height.
		for($floorY = $topCandidate; $floorY > self::PORTAL_MIN_Y; --$floorY){
			$supported = 0;
			foreach([[$minX, $minZ], [$maxX, $minZ], [$minX, $maxZ], [$maxX, $maxZ]] as [$cornerX, $cornerZ]){
				if($this->surface($cornerX, $cornerZ) >= $floorY && ++$supported === 3){
					break;
				}
			}
			if($supported >= 3){
				break;
			}
		}
		return [new PlacedPiece($template, $px, $floorY, $pz, PlacedPiece::CLEAR, VanillaBlocks::DIRT()->getStateId(), $this->collectChests("ruined_portal", $x, $z))];
	}

	private static function choosePortalHeight(int $min, int $max, Random $random) : int{
		return $min < $max ? $min + $random->nextBoundedInt($max - $min + 1) : $max;
	}

	private function mansion(Random $random, int $x, int $z) : array{
		$rotation = $random->nextBoundedInt(4);
		$ox = $x + 7;
		$oz = $z + 7;
		//as in vanilla: stand on the lowest of four points, and not in water
		[$dx, $dz] = [[5, 5], [-5, 5], [-5, -5], [5, -5]][$rotation];
		$ground = min($this->surface($ox, $oz), $this->surface($ox + $dx, $oz),
			$this->surface($ox, $oz + $dz), $this->surface($ox + $dx, $oz + $dz));
		if($ground < 60){
			return [];
		}
		$foundation = VanillaBlocks::COBBLESTONE()->getStateId();
		$pieces = [];
		foreach(MansionLayout::generate($random, $rotation) as [$name, $px, $py, $pz, $turns, $mirror]){
			$template = $this->template("mansion/$name");
			if($template === null){
				return []; //half a mansion is worse than none
			}
			//the far corner, mirrored and turned about the origin like every block
			[$fx, $fz] = [$template->sizeX - 1, $template->sizeZ - 1];
			if($mirror !== null){
				$template = $template->mirrored($mirror);
				$mirror ? $fx = -$fx : $fz = -$fz;
			}
			[$fx, $fz] = match($turns){
				0 => [$fx, $fz],
				1 => [-$fz, $fx],
				2 => [-$fx, -$fz],
				default => [$fz, -$fx],
			};
			$flags = PlacedPiece::CLEAR | ($py === 0 ? PlacedPiece::FOUNDATION : 0);
			$pieces[] = new PlacedPiece($template->rotated($turns), $ox + $px + min(0, $fx), $ground + 1 + $py,
				$oz + $pz + min(0, $fz), $flags, $foundation);
		}
		return $pieces;
	}

	/**
	 * Buried bones with a few ores in them: coal near the surface, diamonds deep down.
	 *
	 * @param array{type: string, x: int, z: int, y?: int, rotation?: int, fossilIndex?: int, sx?: int, sy?: int, sz?: int, numOreBlocks?: int} $structure
	 * @return list<PlacedPiece>
	 */
	private function fossil(Random $random, array $structure, bool $deep) : array{
		$x = $structure["x"];
		$z = $structure["z"];
		$ore = ($deep ? VanillaBlocks::DEEPSLATE_DIAMOND_ORE() : VanillaBlocks::COAL_ORE())->getStateId();

		if(isset($structure["fossilIndex"], $structure["y"], $structure["rotation"], $structure["sx"], $structure["sz"])){
			$idx = $structure["fossilIndex"];
			$name = $idx < 4 ? "fossil_spine_0" . ($idx + 1) : "fossil_skull_0" . ($idx - 3);
			$template = $this->template("fossils/$name");
			if($template === null){
				return [];
			}
			$blocks = [];
			$numOreBlocks = $structure["numOreBlocks"] ?? -1;
			if($numOreBlocks >= 0){
				$orePlaced = 0;
				foreach($template->blocks as $index => $id){
					if($random->nextBoundedInt(10) === 0){
						continue;
					}
					if($orePlaced < $numOreBlocks && $random->nextBoundedInt(10) === 0){
						$blocks[$index] = $ore;
						++$orePlaced;
					}else{
						$blocks[$index] = $id;
					}
				}
			}else{
				foreach($template->blocks as $index => $id){
					$roll = $random->nextBoundedInt(20);
					if($roll >= 2){
						$blocks[$index] = $roll < 4 ? $ore : $id;
					}
				}
			}
			$rot = $structure["rotation"] & 3;
			$bones = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))->rotated($rot);
			$px = ($rot === 1 || $rot === 2) ? $x - $structure["sx"] + 1 : $x;
			$pz = ($rot === 2 || $rot === 3) ? $z - $structure["sz"] + 1 : $z;
			return [new PlacedPiece($bones, $px, $structure["y"], $pz)];
		}

		$name = $random->nextBoundedInt(2) === 0 ? "fossil_skull_0" : "fossil_spine_0";
		$template = $this->template("fossils/$name" . (1 + $random->nextBoundedInt(4)));
		if($template === null){
			return [];
		}
		//BDS has the bones only: add the ores and let a few blocks go missing
		$blocks = [];
		foreach($template->blocks as $index => $id){
			$roll = $random->nextBoundedInt(20);
			if($roll >= 2){
				$blocks[$index] = $roll < 4 ? $ore : $id;
			}
		}
		$bones = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))
			->rotated($random->nextBoundedInt(4));
		$y = $deep ? -55 + $random->nextBoundedInt(40) : $this->surface($x + 8, $z + 8) - 15 - $random->nextBoundedInt(10);
		return [new PlacedPiece($bones, $x + $random->nextBoundedInt(8), $y, $z + $random->nextBoundedInt(8))];
	}

	/**
	 * A coral crust: the template gives its shape in dead coral and marks where
	 * plants may grow; it gets one colour and random decorations.
	 */
	private function coral(Random $random, int $x, int $z) : array{
		$name = $random->nextBoundedInt(2) === 0 ? "crust" . (1 + $random->nextBoundedInt(5))
			: "outcropping" . (1 + $random->nextBoundedInt(6));
		$template = $this->template("coralcrust/$name");
		if($template === null){
			return [];
		}
		$px = $x + $random->nextBoundedInt(8);
		$pz = $z + $random->nextBoundedInt(8);
		$y = $this->surface($px + ($template->sizeX >> 1), $pz + ($template->sizeZ >> 1)) - 1;
		if($y + $template->sizeY >= self::SEA_LEVEL){
			return []; //must stay under water
		}
		$types = CoralType::cases();
		$type = $types[$random->nextBoundedInt(count($types))];
		$dead = VanillaBlocks::CORAL_BLOCK()->getTypeId();
		$live = VanillaBlocks::CORAL_BLOCK()->setCoralType($type)->setDead(false)->getStateId();
		$registry = RuntimeBlockStateRegistry::getInstance();

		$blocks = [];
		foreach($template->blocks as $index => $id){
			$blocks[$index] = $registry->fromStateId($id)->getTypeId() === $dead ? $live : $id;
		}
		foreach($template->markers as $index){
			[, $my] = $template->position($index);
			//index() grows by sizeZ with every step up
			$below = $my > 0 ? ($blocks[$index - $template->sizeZ] ?? null) : null;
			if($below !== $live){
				continue;
			}
			$roll = $random->nextBoundedInt(20);
			$plant = match(true){
				$roll < 8 => VanillaBlocks::CORAL()->setCoralType($types[$random->nextBoundedInt(count($types))])->setDead(false),
				$roll < 12 => VanillaBlocks::CORAL_FAN()->setCoralType($types[$random->nextBoundedInt(count($types))])->setDead(false),
				$roll < 14 => VanillaBlocks::SEA_PICKLE()->setCount(1 + $random->nextBoundedInt(4))->setUnderwater(true),
				default => null,
			};
			if($plant !== null){
				$blocks[$index] = $plant->getStateId();
			}
		}
		$reef = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))
			->rotated($random->nextBoundedInt(4));
		return [new PlacedPiece($reef, $px, $y, $pz, PlacedPiece::FLOOD)];
	}
}
