<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function abs;
use function in_array;
use function max;
use function min;
use function str_starts_with;

/**
 * Procedural builders for cubiomes structures that have no .nbt/.mcstructure
 * templates in BDS or Java editions (or as fallback when templates are absent).
 */
final class ProceduralStructures{

	private const SEA_LEVEL = 62;
	private const OVERWORLD_MIN_Y = -63;
	private const OVERWORLD_MAX_Y = 318;
	private const NETHER_END_MIN_Y = 1;
	private const NETHER_END_MAX_Y = 126;

	/** @param array<string, string> $props */
	private static function block(string $javaName, Block $fallback, array $props = []) : Block{
		return JavaBlockTranslator::translate($javaName, $props) ?? clone $fallback;
	}

	/** @param array<string, string> $props */
	private static function state(string $javaName, Block $fallback, array $props = []) : int{
		return self::block($javaName, $fallback, $props)->getStateId();
	}

	private static function idx(int $x, int $y, int $z, int $sy, int $sz) : int{
		return ($x * $sy + $y) * $sz + $z;
	}

	/** @param array<int, int> $blocks */
	private static function fillBox(array &$blocks, int $sy, int $sz, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $stateId) : void{
		for($x = $x0; $x <= $x1; ++$x){
			for($y = $y0; $y <= $y1; ++$y){
				for($z = $z0; $z <= $z1; ++$z){
					$blocks[self::idx($x, $y, $z, $sy, $sz)] = $stateId;
				}
			}
		}
	}

	/**
	 * @param array<int, int>   $blocks
	 * @param array<int, Block> $tiles
	 */
	private static function setTile(array &$blocks, array &$tiles, int $sy, int $sz, int $x, int $y, int $z, Block $block) : void{
		$index = self::idx($x, $y, $z, $sy, $sz);
		$clone = clone $block;
		$blocks[$index] = $clone->getStateId();
		$tiles[$index] = $clone;
	}

	/** @param array<int, int> $blocks */
	private static function carveArchways(array &$blocks, int $sx, int $sy, int $sz, int $floorY, int $air) : void{
		$top = min($sy - 2, $floorY + 2);
		if($top < $floorY){
			return;
		}
		$midX = $sx >> 1;
		$midZ = $sz >> 1;
		if($sx >= 5){
			self::fillBox($blocks, $sy, $sz, $midX - 1, $floorY, 0, $midX + 1, $top, 0, $air);
			self::fillBox($blocks, $sy, $sz, $midX - 1, $floorY, $sz - 1, $midX + 1, $top, $sz - 1, $air);
		}
		if($sz >= 5){
			self::fillBox($blocks, $sy, $sz, 0, $floorY, $midZ - 1, 0, $top, $midZ + 1, $air);
			self::fillBox($blocks, $sy, $sz, $sx - 1, $floorY, $midZ - 1, $sx - 1, $top, $midZ + 1, $air);
		}
	}

	private static function withinReach(int $px, int $pz, int $sx, int $sz, int $ox, int $oz, int $reach) : bool{
		return abs($px - $ox) <= $reach && abs($px + $sx - $ox) <= $reach
			&& abs($pz - $oz) <= $reach && abs($pz + $sz - $oz) <= $reach;
	}

	/** @return list<PlacedPiece> */
	public static function buriedTreasure(WorldGenerator $native, int $x, int $z) : array{
		$pieces = $native->getStructurePieces("buried_treasure", $x, $z);
		$px = $pieces !== [] ? $pieces[0]["x"] : ($x + 9);
		$pz = $pieces !== [] ? $pieces[0]["z"] : ($z + 9);
		$chests = $pieces !== [] ? $pieces[0]["chests"] : [];
		$py = max(self::OVERWORLD_MIN_Y + 4, min(self::OVERWORLD_MAX_Y - 1, $native->getSurfaceHeight($px, $pz) - 3));
		$chest = VanillaBlocks::CHEST();
		$blocks = [0 => $chest->getStateId()];
		$tiles = [0 => clone $chest];
		return [new PlacedPiece(new StructureTemplate(1, 1, 1, $blocks, $tiles), $px, $py, $pz, 0, null, $chests)];
	}

	/** @return list<PlacedPiece> */
	public static function desertWell(WorldGenerator $native, int $x, int $z) : array{
		$ground = $native->getSurfaceHeight($x + 2, $z + 2);
		if($ground < self::SEA_LEVEL){
			return [];
		}
		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE());
		$water = VanillaBlocks::WATER()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$blocks = [];
		$sy = 6;
		$sz = 5;
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 4, 0, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 0, 1, 0, 4, 1, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, 3, 1, 3, $water);
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 3, 2, 3, $air);
		foreach([[2, 0], [2, 4], [0, 2], [4, 2]] as [$sx, $szPos]){
			$blocks[self::idx($sx, 2, $szPos, $sy, $sz)] = $slab;
		}
		foreach([[1, 1], [1, 3], [3, 1], [3, 3]] as [$cx, $cz]){
			self::fillBox($blocks, $sy, $sz, $cx, 2, $cz, $cx, 4, $cz, $sandstone);
		}
		self::fillBox($blocks, $sy, $sz, 1, 5, 1, 3, 5, 3, $slab);
		$blocks[self::idx(2, 5, 2, $sy, $sz)] = $sandstone;
		return [new PlacedPiece(new StructureTemplate(5, $sy, $sz, $blocks), $x, $ground - 1, $z)];
	}

	/** @return list<PlacedPiece> */
	public static function geode(Random $random, int $x, int $z) : array{
		$radius = 5 + $random->nextBoundedInt(2);
		$size = $radius * 2 + 1;
		$basalt = self::state("minecraft:smooth_basalt", VanillaBlocks::BASALT());
		$calcite = VanillaBlocks::CALCITE()->getStateId();
		$amethyst = self::state("minecraft:amethyst_block", VanillaBlocks::CALCITE());
		$air = Block::EMPTY_STATE_ID;

		$blocks = [];
		$rOuter2 = $radius * $radius;
		$rMid2 = ($radius - 1) * ($radius - 1);
		$rInner2 = ($radius - 2) * ($radius - 2);
		$rCore2 = max(1, ($radius - 3) * ($radius - 3));
		for($lx = 0; $lx < $size; ++$lx){
			$dx = $lx - $radius;
			for($ly = 0; $ly < $size; ++$ly){
				$dy = $ly - $radius;
				for($lz = 0; $lz < $size; ++$lz){
					$dz = $lz - $radius;
					$d2 = $dx * $dx + $dy * $dy + $dz * $dz;
					if($d2 > $rOuter2){
						continue;
					}
					if($d2 > $rMid2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $basalt;
					}elseif($d2 > $rInner2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $calcite;
					}elseif($d2 > $rCore2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $amethyst;
					}else{
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $air;
					}
				}
			}
		}
		$py = -45 + $random->nextBoundedInt(60);
		return [new PlacedPiece(new StructureTemplate($size, $size, $size, $blocks), $x - $radius, $py, $z - $radius)];
	}

	/** @return list<PlacedPiece> */
	public static function desertPyramid(WorldGenerator $native, int $x, int $z) : array{
		$ground = $native->getSurfaceHeight($x + 10, $z + 10);
		if($ground < self::SEA_LEVEL - 4){
			return [];
		}
		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$cutSandstone = self::state("minecraft:cut_sandstone", VanillaBlocks::SANDSTONE());
		$chiseled = self::state("minecraft:chiseled_sandstone", VanillaBlocks::SANDSTONE());
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE());
		$orange = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::ORANGE)->getStateId();
		$blue = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::BLUE)->getStateId();
		$tnt = self::state("minecraft:tnt", VanillaBlocks::SANDSTONE());
		$plate = self::state("minecraft:stone_pressure_plate", VanillaBlocks::AIR());
		$air = Block::EMPTY_STATE_ID;

		$sx = 21;
		$sy = 25;
		$sz = 21;
		$floorY = 13;
		$blocks = [];
		$tiles = [];

		//underground treasure chamber + 3x3 TNT trap
		self::fillBox($blocks, $sy, $sz, 8, 0, 8, 12, $floorY, 12, $cutSandstone);
		self::fillBox($blocks, $sy, $sz, 9, 1, 9, 11, $floorY - 1, 11, $air);
		self::fillBox($blocks, $sy, $sz, 9, 0, 9, 11, 0, 11, $tnt);
		if($plate !== $air){
			$blocks[self::idx(10, 1, 10, $sy, $sz)] = $plate;
		}
		//main floor
		self::fillBox($blocks, $sy, $sz, 0, $floorY - 1, 0, 20, $floorY, 20, $sandstone);
		//stepped pyramid with cut sandstone trim
		for($step = 0; $step < 9; ++$step){
			$y = $floorY + 1 + $step;
			$min = $step;
			$max = 20 - $step;
			$mat = ($step % 3 === 0) ? $cutSandstone : $sandstone;
			self::fillBox($blocks, $sy, $sz, $min, $y, $min, $max, $y, $max, $mat);
			self::fillBox($blocks, $sy, $sz, $min + 1, $y, $min + 1, $max - 1, $y, $max - 1, $air);
		}
		//apex skylight opening
		self::fillBox($blocks, $sy, $sz, 9, $floorY + 9, 9, 11, $floorY + 9, 11, $air);
		//four interior columns with terracotta inlays
		foreach([[8, 8], [12, 8], [8, 12], [12, 12]] as [$cx, $cz]){
			self::fillBox($blocks, $sy, $sz, $cx, $floorY + 1, $cz, $cx, $floorY + 6, $cz, $cutSandstone);
			$blocks[self::idx($cx, $floorY + 3, $cz, $sy, $sz)] = $orange;
			$blocks[self::idx($cx, $floorY + 5, $cz, $sy, $sz)] = $chiseled;
		}
		//twin front towers with terracotta cross pattern and spiral staircases
		foreach([0, 16] as $tx){
			self::fillBox($blocks, $sy, $sz, $tx, $floorY, 0, $tx + 4, $floorY + 10, 4, $sandstone);
			self::fillBox($blocks, $sy, $sz, $tx, $floorY + 10, 0, $tx + 4, $floorY + 10, 4, $cutSandstone);
			self::fillBox($blocks, $sy, $sz, $tx + 1, $floorY + 1, 1, $tx + 3, $floorY + 9, 3, $air);
			//cross / ankh motif
			self::fillBox($blocks, $sy, $sz, $tx + 2, $floorY + 3, 0, $tx + 2, $floorY + 7, 0, $orange);
			self::fillBox($blocks, $sy, $sz, $tx + 1, $floorY + 5, 0, $tx + 3, $floorY + 5, 0, $orange);
			$blocks[self::idx($tx + 2, $floorY + 8, 0, $sy, $sz)] = $chiseled;
			//interior stair steps ascending inside tower
			$spiral = [[1, 1], [2, 1], [3, 1], [3, 2], [3, 3], [2, 3], [1, 3], [1, 2]];
			for($syOff = 1; $syOff <= 8; ++$syOff){
				[$sxOff, $szOff] = $spiral[($syOff - 1) % 8];
				$blocks[self::idx($tx + $sxOff, $floorY + $syOff, $szOff, $sy, $sz)] = $slab;
			}
			//ground doorway from main hall into each tower
			self::fillBox($blocks, $sy, $sz, $tx + 2, $floorY + 1, 4, $tx + 2, $floorY + 3, 4, $air);
		}
		//front entrance arch
		self::fillBox($blocks, $sy, $sz, 9, $floorY + 1, 0, 11, $floorY + 4, 2, $air);
		$blocks[self::idx(10, $floorY + 5, 0, $sy, $sz)] = $chiseled;
		//center floor emblem (drops into treasure chamber)
		$blocks[self::idx(10, $floorY, 10, $sy, $sz)] = $blue;
		foreach([[10, 9], [10, 11], [9, 10], [11, 10]] as [$ox, $oz]){
			$blocks[self::idx($ox, $floorY, $oz, $sy, $sz)] = $orange;
		}
		foreach([[9, 9], [11, 9], [9, 11], [11, 11]] as [$ox, $oz]){
			$blocks[self::idx($ox, $floorY, $oz, $sy, $sz)] = $cutSandstone;
		}

		//treasure chests matching exact cubiomes offsets
		$chest = VanillaBlocks::CHEST();
		foreach([[8, 10], [10, 8], [10, 12], [12, 10]] as [$cx, $cz]){
			self::setTile($blocks, $tiles, $sy, $sz, $cx, 1, $cz, $chest);
		}
		$nativePieces = $native->getStructurePieces("desert_pyramid", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - $floorY, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $sandstone, $chests)];
	}

	/** @return list<PlacedPiece> */
	public static function jungleTemple(WorldGenerator $native, int $x, int $z) : array{
		$ground = $native->getSurfaceHeight($x + 6, $z + 7);
		if($ground < self::SEA_LEVEL - 2){
			return [];
		}
		$cobble = VanillaBlocks::COBBLESTONE()->getStateId();
		$mossy = self::state("minecraft:mossy_cobblestone", VanillaBlocks::COBBLESTONE());
		$chiseled = self::state("minecraft:chiseled_stone_bricks", VanillaBlocks::COBBLESTONE());
		$stairsSouth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "south"]);
		$stairsNorth = self::state("minecraft:cobblestone_stairs", VanillaBlocks::COBBLESTONE(), ["facing" => "north"]);
		$wire = self::state("minecraft:redstone_wire", VanillaBlocks::AIR());
		$tripwire = self::state("minecraft:tripwire", VanillaBlocks::AIR());
		$hookEast = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "east"]);
		$hookWest = self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => "west"]);
		$lever = self::state("minecraft:lever", VanillaBlocks::AIR(), ["face" => "wall", "facing" => "north"]);
		$air = Block::EMPTY_STATE_ID;

		$sx = 12;
		$sy = 14;
		$sz = 15;
		$floorY = 4;
		$blocks = [];
		$tiles = [];

		//outer shell (basement 0..3, main hall 4..8, upper tier 9..13)
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, $floorY + 4, $sz - 1, $cobble);
		self::fillBox($blocks, $sy, $sz, 1, $floorY + 5, 1, $sx - 2, $floorY + 7, $sz - 2, $cobble);
		self::fillBox($blocks, $sy, $sz, 2, $floorY + 8, 2, $sx - 3, $sy - 1, $sz - 3, $cobble);
		//interior hollows
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, $sx - 2, 3, $sz - 2, $air);
		self::fillBox($blocks, $sy, $sz, 1, $floorY + 1, 1, $sx - 2, $floorY + 3, $sz - 2, $air);
		self::fillBox($blocks, $sy, $sz, 2, $floorY + 5, 2, $sx - 3, $floorY + 6, $sz - 3, $air);
		self::fillBox($blocks, $sy, $sz, 3, $floorY + 8, 3, $sx - 4, $sy - 2, $sz - 4, $air);

		//mossy exterior weathering
		for($lx = 0; $lx < $sx; ++$lx){
			for($lz = 0; $lz < $sz; ++$lz){
				if((($lx * 3 + $lz) & 3) === 0){
					$blocks[self::idx($lx, 0, $lz, $sy, $sz)] = $mossy;
					$blocks[self::idx($lx, $floorY, $lz, $sy, $sz)] = $mossy;
				}
			}
		}
		//entrance stairs & doorway
		self::fillBox($blocks, $sy, $sz, 5, $floorY + 1, 0, 6, $floorY + 3, 1, $air);
		$blocks[self::idx(5, $floorY, 0, $sy, $sz)] = $stairsSouth;
		$blocks[self::idx(6, $floorY, 0, $sy, $sz)] = $stairsSouth;
		//staircase descending to basement
		for($i = 0; $i < 4; ++$i){
			self::fillBox($blocks, $sy, $sz, 1 + $i, $floorY, 11, 1 + $i, $floorY + 2, 12, $air);
			$blocks[self::idx(1 + $i, $floorY - $i, 11, $sy, $sz)] = $stairsNorth;
		}
		//chiseled puzzle wall with 3 levers
		foreach([3, 5, 7] as $lx){
			$blocks[self::idx($lx, 2, 13, $sy, $sz)] = $chiseled;
			if($lever !== $air){
				$blocks[self::idx($lx, 2, 12, $sy, $sz)] = $lever;
			}
			if($wire !== $air){
				$blocks[self::idx($lx, 1, 14, $sy, $sz)] = $wire;
			}
		}
		//tripwire corridor in basement
		if($hookEast !== $air && $hookWest !== $air){
			$blocks[self::idx(1, 1, 2, $sy, $sz)] = $hookEast;
			$blocks[self::idx(3, 1, 2, $sy, $sz)] = $hookWest;
			$blocks[self::idx(1, 1, 4, $sy, $sz)] = $hookEast;
			$blocks[self::idx(9, 1, 4, $sy, $sz)] = $hookWest;
		}
		if($tripwire !== $air){
			$blocks[self::idx(2, 1, 2, $sy, $sz)] = $tripwire;
			self::fillBox($blocks, $sy, $sz, 2, 1, 4, 8, 1, 4, $tripwire);
		}

		//2 arrow dispensers matching cubiomes jungle_temple_dispenser offsets (4, 2) and (10, 4)
		$chest = VanillaBlocks::CHEST();
		$dispenser = self::block("minecraft:dispenser", self::block("minecraft:barrel", $chest));
		self::setTile($blocks, $tiles, $sy, $sz, 4, 1, 2, $dispenser);
		self::setTile($blocks, $tiles, $sy, $sz, 10, 1, 4, $dispenser);
		//2 treasure chests matching cubiomes jungle_temple offsets (9, 4) and (8, 11)
		self::setTile($blocks, $tiles, $sy, $sz, 9, 1, 4, $chest);
		self::setTile($blocks, $tiles, $sy, $sz, 8, 1, 11, $chest);

		$nativePieces = $native->getStructurePieces("jungle_temple", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - $floorY, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $cobble, $chests)];
	}

	/** @return list<PlacedPiece> */
	public static function swampHut(WorldGenerator $native, int $x, int $z) : array{
		$ground = max(self::SEA_LEVEL, $native->getSurfaceHeight($x + 3, $z + 4));
		$spruce = self::state("minecraft:spruce_planks", VanillaBlocks::OAK_PLANKS());
		$log = VanillaBlocks::OAK_LOG()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$sx = 7;
		$sy = 7;
		$sz = 9;
		$blocks = [];
		$tiles = [];

		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			self::fillBox($blocks, $sy, $sz, $lx, 0, $lz, $lx, 5, $lz, $log);
		}
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 5, 2, 7, $spruce);
		self::fillBox($blocks, $sy, $sz, 1, 3, 2, 5, 4, 7, $spruce);
		self::fillBox($blocks, $sy, $sz, 2, 3, 3, 4, 4, 6, $air);
		self::fillBox($blocks, $sy, $sz, 3, 3, 2, 3, 4, 2, $air);
		$blocks[self::idx(1, 4, 4, $sy, $sz)] = $fence;
		$blocks[self::idx(5, 4, 4, $sy, $sz)] = $fence;
		self::fillBox($blocks, $sy, $sz, 0, 5, 1, 6, 5, 8, $spruce);
		self::fillBox($blocks, $sy, $sz, 1, 6, 2, 5, 6, 7, $spruce);
		$blocks[self::idx(2, 3, 6, $sy, $sz)] = self::state("minecraft:cauldron", VanillaBlocks::COBBLESTONE());
		$blocks[self::idx(3, 3, 6, $sy, $sz)] = self::state("minecraft:crafting_table", VanillaBlocks::OAK_PLANKS());
		self::setTile($blocks, $tiles, $sy, $sz, 1, 4, 6, VanillaBlocks::FLOWER_POT());

		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - 1, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $log)];
	}

	/** @return list<PlacedPiece> */
	public static function monument(WorldGenerator $native, int $x, int $z) : array{
		$sx = 58;
		$sy = 23;
		$sz = 58;
		$px = $x + 8 - 29;
		$pz = $z + 8 - 29;
		if(!self::withinReach($px, $pz, $sx, $sz, $x + 8, $z + 8, 48)){
			return [];
		}
		$prismarine = self::state("minecraft:prismarine", VanillaBlocks::STONE());
		$bricks = self::state("minecraft:prismarine_bricks", VanillaBlocks::STONE());
		$dark = self::state("minecraft:dark_prismarine", VanillaBlocks::DEEPSLATE());
		$lantern = self::state("minecraft:sea_lantern", VanillaBlocks::SANDSTONE());
		$gold = self::state("minecraft:gold_block", VanillaBlocks::SANDSTONE());
		$water = VanillaBlocks::WATER()->getStateId();

		$blocks = [];
		//outer stepped base
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 57, 3, 57, $prismarine);
		self::fillBox($blocks, $sy, $sz, 2, 1, 2, 55, 2, 55, $water);
		//twin front wings
		foreach([0, 42] as $wx){
			self::fillBox($blocks, $sy, $sz, $wx, 3, 0, $wx + 15, 11, 20, $bricks);
			self::fillBox($blocks, $sy, $sz, $wx + 2, 4, 2, $wx + 13, 10, 18, $water);
			self::fillBox($blocks, $sy, $sz, $wx, 11, 0, $wx + 15, 11, 20, $dark);
			$blocks[self::idx($wx + 7, 11, 2, $sy, $sz)] = $lantern;
		}
		//main stepped hall
		self::fillBox($blocks, $sy, $sz, 8, 4, 8, 49, 13, 49, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 10, 47, 12, 47, $water);
		self::fillBox($blocks, $sy, $sz, 8, 13, 8, 49, 13, 49, $dark);
		//interior baffled cross-walls with connecting archways
		self::fillBox($blocks, $sy, $sz, 20, 5, 10, 20, 12, 47, $bricks);
		self::fillBox($blocks, $sy, $sz, 37, 5, 10, 37, 12, 47, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 20, 47, 12, 20, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 37, 47, 12, 37, $bricks);
		self::fillBox($blocks, $sy, $sz, 20, 5, 27, 20, 9, 30, $water);
		self::fillBox($blocks, $sy, $sz, 37, 5, 27, 37, 9, 30, $water);
		self::fillBox($blocks, $sy, $sz, 27, 5, 20, 30, 9, 20, $water);
		self::fillBox($blocks, $sy, $sz, 27, 5, 37, 30, 9, 37, $water);
		//upper crown & sea-lantern colonnade
		self::fillBox($blocks, $sy, $sz, 18, 14, 18, 39, 18, 39, $prismarine);
		self::fillBox($blocks, $sy, $sz, 20, 14, 20, 37, 17, 37, $water);
		for($p = 18; $p <= 39; $p += 7){
			$blocks[self::idx($p, 16, 18, $sy, $sz)] = $lantern;
			$blocks[self::idx($p, 16, 39, $sy, $sz)] = $lantern;
			$blocks[self::idx(18, 16, $p, $sy, $sz)] = $lantern;
			$blocks[self::idx(39, 16, $p, $sy, $sz)] = $lantern;
		}
		//penthouse chamber
		self::fillBox($blocks, $sy, $sz, 24, 18, 24, 33, 22, 33, $dark);
		self::fillBox($blocks, $sy, $sz, 26, 19, 26, 31, 21, 31, $water);
		$blocks[self::idx(28, 22, 28, $sy, $sz)] = $lantern;
		$blocks[self::idx(29, 22, 29, $sy, $sz)] = $lantern;
		//central vault holding 8 gold blocks (2x2x2)
		self::fillBox($blocks, $sy, $sz, 25, 6, 25, 32, 13, 32, $dark);
		self::fillBox($blocks, $sy, $sz, 27, 8, 27, 30, 11, 30, $water);
		self::fillBox($blocks, $sy, $sz, 28, 9, 28, 29, 10, 29, $gold);
		//front portico archway
		self::fillBox($blocks, $sy, $sz, 26, 5, 7, 31, 10, 10, $water);
		$blocks[self::idx(26, 10, 8, $sy, $sz)] = $lantern;
		$blocks[self::idx(31, 10, 8, $sy, $sz)] = $lantern;

		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks), $px, 39, $pz, PlacedPiece::FLOOD)];
	}

	/** @return list<PlacedPiece> */
	public static function mineshaft(WorldGenerator $native, Random $random, int $x, int $z) : array{
		$nativePieces = $native->getStructurePieces("mineshaft", $x, $z, 128);
		if($nativePieces === []){
			return [];
		}
		$biome = $native->getJavaBiomeAt($x + 8, max(self::SEA_LEVEL, $native->getSurfaceHeight($x + 8, $z + 8)), $z + 8);
		$isMesa = in_array($biome, [37, 38, 39, 165, 166, 167], true);
		$yOffset = $isMesa ? max(-25, $native->getSurfaceHeight($x + 8, $z + 8) - 52) : -25;

		$planks = $isMesa ? self::state("minecraft:dark_oak_planks", VanillaBlocks::OAK_PLANKS()) : VanillaBlocks::OAK_PLANKS()->getStateId();
		$fence = $isMesa ? self::state("minecraft:dark_oak_fence", VanillaBlocks::OAK_FENCE()) : VanillaBlocks::OAK_FENCE()->getStateId();
		$railNS = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "north_south"]);
		$railEW = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "east_west"]);
		$cobweb = self::state("minecraft:cobweb", VanillaBlocks::AIR());
		$torchNorth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "north"]);
		$torchSouth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "south"]);
		$torchWest = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "west"]);
		$torchEast = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "east"]);
		$dirt = VanillaBlocks::DIRT()->getStateId();
		$spawner = self::block("minecraft:spawner", VanillaBlocks::OAK_PLANKS());
		$air = Block::EMPTY_STATE_ID;
		$chest = VanillaBlocks::CHEST();

		$ox = $x + 8;
		$oz = $z + 8;
		$out = [];
		foreach($nativePieces as $p){
			$bx0 = min($p["bb0x"], $p["bb1x"]);
			$bx1 = max($p["bb0x"], $p["bb1x"]);
			$by0 = min($p["bb0y"], $p["bb1y"]) + $yOffset;
			$by1 = max($p["bb0y"], $p["bb1y"]) + $yOffset;
			$bz0 = min($p["bb0z"], $p["bb1z"]);
			$bz1 = max($p["bb0z"], $p["bb1z"]);

			$sx = $bx1 - $bx0 + 1;
			$sy = $by1 - $by0 + 1;
			$sz = $bz1 - $bz0 + 1;
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 40 || $sy > 20 || $sz > 40){
				continue;
			}
			if(!self::withinReach($bx0, $bz0, $sx, $sz, $ox, $oz, 96)){
				continue;
			}
			$isRoom = $p["type"] === 2;
			$py = $isRoom ? $by0 : ($by0 - 1);
			$ty = $isRoom ? $sy : ($sy + 1);
			if($py < self::OVERWORLD_MIN_Y || ($py + $ty - 1) > self::OVERWORLD_MAX_Y){
				continue;
			}

			$blocks = [];
			$tiles = [];

			if($isRoom){ //MS_ROOM
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, $ty - 1, $sz - 1, $air);
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, 0, $sz - 1, $dirt);
			}elseif($p["type"] === 1){ //MS_CROSSING
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, $ty - 1, $sz - 1, $air);
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, 0, $sz - 1, $planks);
				if($sy >= 7){
					self::fillBox($blocks, $ty, $sz, 0, 4, 0, $sx - 1, 4, $sz - 1, $planks);
				}
				foreach([[0, 0], [$sx - 1, 0], [0, $sz - 1], [$sx - 1, $sz - 1]] as [$px, $pz]){
					self::fillBox($blocks, $ty, $sz, $px, 1, $pz, $px, $ty - 1, $pz, $planks);
				}
			}elseif($p["type"] === 3){ //MS_STAIRS
				$rot = $p["rotation"] & 3;
				$alongX = $rot === 1 || $rot === 3;
				$len = $alongX ? $sx : $sz;
				$topFloor = max(0, $ty - 4);
				for($i = 0; $i < $len; ++$i){
					$drop = max(0, min($topFloor, $i - 1));
					$floorY = $topFloor - $drop;
					$ceilY = min($ty - 1, $floorY + (($i >= 2 && $i <= 6) ? 4 : 3));
					if($alongX){
						$lx = $rot === 1 ? $i : ($sx - 1 - $i);
						self::fillBox($blocks, $ty, $sz, $lx, $floorY, 0, $lx, $floorY, $sz - 1, $planks);
						self::fillBox($blocks, $ty, $sz, $lx, $floorY + 1, 0, $lx, $ceilY, $sz - 1, $air);
					}else{
						$lz = $rot === 2 ? $i : ($sz - 1 - $i);
						self::fillBox($blocks, $ty, $sz, 0, $floorY, $lz, $sx - 1, $floorY, $lz, $planks);
						self::fillBox($blocks, $ty, $sz, 0, $floorY + 1, $lz, $sx - 1, $ceilY, $lz, $air);
					}
				}
			}else{ //MS_CORRIDOR
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, $ty - 1, $sz - 1, $air);
				self::fillBox($blocks, $ty, $sz, 0, 0, 0, $sx - 1, 0, $sz - 1, $planks);
				$hasRails = ($p["additionalData"] & 1) !== 0;
				$isSpider = ($p["additionalData"] & 2) !== 0;
				if($sx >= 3 && $sy >= 3 && $sz >= 3){
					$beamY = $ty - 1;
					if($sx >= $sz){
						$midZ = $sz >> 1;
						for($lx = 2; $lx < $sx; $lx += 5){
							self::fillBox($blocks, $ty, $sz, $lx, 1, 0, $lx, $beamY - 1, 0, $fence);
							self::fillBox($blocks, $ty, $sz, $lx, 1, $sz - 1, $lx, $beamY - 1, $sz - 1, $fence);
							self::fillBox($blocks, $ty, $sz, $lx, $beamY, 0, $lx, $beamY, $sz - 1, $planks);
							if($random->nextBoundedInt(4) === 0){
								$blocks[self::idx($lx - 1, $beamY, $midZ, $ty, $sz)] = $torchWest;
							}
							if($lx + 1 < $sx && $random->nextBoundedInt(4) === 0){
								$blocks[self::idx($lx + 1, $beamY, $midZ, $ty, $sz)] = $torchEast;
							}
						}
						if($hasRails && $railEW !== $air){
							for($lx = 0; $lx < $sx; ++$lx){
								if($random->nextBoundedInt(3) !== 0){
									$blocks[self::idx($lx, 1, $midZ, $ty, $sz)] = $railEW;
								}
							}
						}
					}else{
						$midX = $sx >> 1;
						for($lz = 2; $lz < $sz; $lz += 5){
							self::fillBox($blocks, $ty, $sz, 0, 1, $lz, 0, $beamY - 1, $lz, $fence);
							self::fillBox($blocks, $ty, $sz, $sx - 1, 1, $lz, $sx - 1, $beamY - 1, $lz, $fence);
							self::fillBox($blocks, $ty, $sz, 0, $beamY, $lz, $sx - 1, $beamY, $lz, $planks);
							if($random->nextBoundedInt(4) === 0){
								$blocks[self::idx($midX, $beamY, $lz - 1, $ty, $sz)] = $torchNorth;
							}
							if($lz + 1 < $sz && $random->nextBoundedInt(4) === 0){
								$blocks[self::idx($midX, $beamY, $lz + 1, $ty, $sz)] = $torchSouth;
							}
						}
						if($hasRails && $railNS !== $air){
							for($lz = 0; $lz < $sz; ++$lz){
								if($random->nextBoundedInt(3) !== 0){
									$blocks[self::idx($midX, 1, $lz, $ty, $sz)] = $railNS;
								}
							}
						}
					}
					if($isSpider){
						$midX = $sx >> 1;
						$midZ = $sz >> 1;
						self::setTile($blocks, $tiles, $ty, $sz, $midX, 1, $midZ, $spawner);
						if($cobweb !== $air){
							$webOffsets = [[0, 2, 0], [-1, 1, 0], [1, 1, 0], [0, 1, -1], [0, 1, 1]];
							foreach($webOffsets as [$dx, $wy, $dz]){
								$wi = self::idx($midX + $dx, $wy, $midZ + $dz, $ty, $sz);
								if($blocks[$wi] === $air){
									$blocks[$wi] = $cobweb;
								}
							}
						}
					}elseif($cobweb !== $air && $random->nextBoundedInt(2) === 0){
						$rx = $random->nextBoundedInt($sx);
						$rz = $random->nextBoundedInt($sz);
						$wi = self::idx($rx, $beamY, $rz, $ty, $sz);
						if($blocks[$wi] === $air){
							$blocks[$wi] = $cobweb;
						}
					}
				}
			}

			foreach($p["chests"] as $c){
				$lx = max(0, min($sx - 1, $c["x"] - $bx0));
				$lz = max(0, min($sz - 1, $c["z"] - $bz0));
				self::setTile($blocks, $tiles, $ty, $sz, $lx, min(1, $ty - 1), $lz, $chest);
			}
			$out[] = new PlacedPiece(new StructureTemplate($sx, $ty, $sz, $blocks, $tiles), $bx0, $py, $bz0, 0, null, $p["chests"]);
		}
		return $out;
	}

	/** @return list<PlacedPiece> */
	public static function stronghold(WorldGenerator $native, Random $random, int $x, int $z) : array{
		$nativePieces = $native->getStructurePieces("stronghold", $x, $z, 160);
		if($nativePieces === []){
			return [];
		}
		$yOffset = -54;
		$stoneBricks = self::state("minecraft:stone_bricks", VanillaBlocks::STONE());
		$mossy = self::state("minecraft:mossy_stone_bricks", VanillaBlocks::COBBLESTONE());
		$cracked = self::state("minecraft:cracked_stone_bricks", VanillaBlocks::COBBLESTONE());
		$slab = self::state("minecraft:stone_brick_slab", VanillaBlocks::STONE());
		$stairs = self::state("minecraft:stone_brick_stairs", VanillaBlocks::STONE());
		$bookshelf = self::state("minecraft:bookshelf", VanillaBlocks::OAK_PLANKS());
		$planks = VanillaBlocks::OAK_PLANKS()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$ironBars = self::state("minecraft:iron_bars", VanillaBlocks::COBBLESTONE());
		$ironDoor = self::state("minecraft:iron_door", VanillaBlocks::AIR());
		$cobweb = self::state("minecraft:cobweb", VanillaBlocks::AIR());
		$torch = self::state("minecraft:torch", VanillaBlocks::TORCH());
		$spawner = self::block("minecraft:spawner", VanillaBlocks::STONE());
		$lava = VanillaBlocks::LAVA()->getStateId();
		$air = Block::EMPTY_STATE_ID;
		$chest = VanillaBlocks::CHEST();

		$ox = $x + 8;
		$oz = $z + 8;
		$out = [];
		foreach($nativePieces as $p){
			$bx0 = min($p["bb0x"], $p["bb1x"]);
			$bx1 = max($p["bb0x"], $p["bb1x"]);
			$by0 = min($p["bb0y"], $p["bb1y"]) + $yOffset;
			$by1 = max($p["bb0y"], $p["bb1y"]) + $yOffset;
			$bz0 = min($p["bb0z"], $p["bb1z"]);
			$bz1 = max($p["bb0z"], $p["bb1z"]);

			$sx = $bx1 - $bx0 + 1;
			$sy = $by1 - $by0 + 1;
			$sz = $bz1 - $bz0 + 1;
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 32 || $sy > 24 || $sz > 32){
				continue;
			}
			if(!self::withinReach($bx0, $bz0, $sx, $sz, $ox, $oz, 128)){
				continue;
			}
			if($by0 < self::OVERWORLD_MIN_Y || $by1 > self::OVERWORLD_MAX_Y){
				continue;
			}

			$blocks = [];
			$tiles = [];
			for($lx = 0; $lx < $sx; ++$lx){
				for($ly = 0; $ly < $sy; ++$ly){
					for($lz = 0; $lz < $sz; ++$lz){
						$edge = $lx === 0 || $lx === $sx - 1 || $ly === 0 || $ly === $sy - 1 || $lz === 0 || $lz === $sz - 1;
						if($edge){
							$roll = $random->nextBoundedInt(10);
							$blocks[self::idx($lx, $ly, $lz, $sy, $sz)] = $roll < 2 ? $mossy : ($roll < 4 ? $cracked : $stoneBricks);
						}else{
							$blocks[self::idx($lx, $ly, $lz, $sy, $sz)] = $air;
						}
					}
				}
			}

			//connecting archways on non-filler rooms
			if($p["type"] !== 11 && $sy >= 4){
				self::carveArchways($blocks, $sx, $sy, $sz, 1, $air);
				$blocks[self::idx($sx >> 1, min(2, $sy - 2), $sz >> 1, $sy, $sz)] = $torch;
			}

			switch($p["type"]){
				case 1: //SH_PRISON_HALL
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, 2, 1, 1, 2, min(3, $sy - 2), $sz - 2, $ironBars);
						if($ironDoor !== $air){
							$blocks[self::idx(2, 1, $sz >> 1, $sy, $sz)] = $ironDoor;
						}
					}
					break;
				case 4: //SH_ROOM_CROSSING
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, $sx >> 1, 1, $sz >> 1, $sx >> 1, $sy - 2, $sz >> 1, $stoneBricks);
						$blocks[self::idx(max(1, ($sx >> 1) - 1), 2, $sz >> 1, $sy, $sz)] = $torch;
					}
					break;
				case 5: //SH_STRAIGHT_STAIRS_DOWN
				case 6: //SH_STAIRS_DOWN
					if($sx >= 3 && $sz >= 3 && $sy >= 4){
						$steps = min($sy - 2, max($sx, $sz) - 2);
						for($i = 0; $i < $steps; ++$i){
							$y = 1 + $i;
							if($sx >= $sz){
								self::fillBox($blocks, $sy, $sz, 1 + $i, $y, 1, 1 + $i, $y, $sz - 2, $stairs);
							}else{
								self::fillBox($blocks, $sy, $sz, 1, $y, 1 + $i, $sx - 2, $y, 1 + $i, $stairs);
							}
						}
					}
					break;
				case 8: //SH_CHEST_CORRIDOR
					if($sx >= 3 && $sz >= 3 && $sy >= 3){
						$blocks[self::idx($sx >> 1, 1, $sz >> 1, $sy, $sz)] = $slab;
					}
					break;
				case 9: //SH_LIBRARY
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, 1, 1, 1, 1, $sy - 2, $sz - 2, $bookshelf);
						self::fillBox($blocks, $sy, $sz, $sx - 2, 1, 1, $sx - 2, $sy - 2, $sz - 2, $bookshelf);
						if($sy >= 7){
							$mezzY = min(4, $sy - 3);
							self::fillBox($blocks, $sy, $sz, 2, $mezzY, 1, 3, $mezzY, $sz - 2, $planks);
							self::fillBox($blocks, $sy, $sz, $sx - 4, $mezzY, 1, $sx - 3, $mezzY, $sz - 2, $planks);
							self::fillBox($blocks, $sy, $sz, 3, $mezzY + 1, 1, 3, $mezzY + 1, $sz - 2, $fence);
							self::fillBox($blocks, $sy, $sz, $sx - 4, $mezzY + 1, 1, $sx - 4, $mezzY + 1, $sz - 2, $fence);
						}
						if($cobweb !== $air){
							$blocks[self::idx($sx >> 1, $sy - 2, $sz >> 1, $sy, $sz)] = $cobweb;
						}
					}
					break;
				case 10: //SH_PORTAL_ROOM
					if($sx >= 7 && $sz >= 7 && $sy >= 5){
						$cx = $sx >> 1;
						$cz = $sz >> 1;
						$py = min(2, $sy - 2);
						//dais and central lava basin
						self::fillBox($blocks, $sy, $sz, $cx - 2, $py - 1, $cz - 2, $cx + 2, $py - 1, $cz + 2, $stoneBricks);
						self::fillBox($blocks, $sy, $sz, $cx - 1, $py - 1, $cz - 1, $cx + 1, $py - 1, $cz + 1, $lava);
						//side lava troughs
						self::fillBox($blocks, $sy, $sz, 1, 0, $cz - 1, 1, 0, $cz + 1, $lava);
						self::fillBox($blocks, $sy, $sz, $sx - 2, 0, $cz - 1, $sx - 2, 0, $cz + 1, $lava);
						//silverfish spawner on steps
						if($cz - 3 >= 1){
							self::setTile($blocks, $tiles, $sy, $sz, $cx, 1, $cz - 3, $spawner);
						}
						$mask = $p["additionalData"] & 0xfff;
						$frames = [
							[$cx - 1, $cz - 2, "south"], [$cx, $cz - 2, "south"], [$cx + 1, $cz - 2, "south"],
							[$cx + 2, $cz - 1, "west"], [$cx + 2, $cz, "west"], [$cx + 2, $cz + 1, "west"],
							[$cx + 1, $cz + 2, "north"], [$cx, $cz + 2, "north"], [$cx - 1, $cz + 2, "north"],
							[$cx - 2, $cz + 1, "east"], [$cx - 2, $cz, "east"], [$cx - 2, $cz - 1, "east"],
						];
						foreach($frames as $bit => [$fx, $fz, $facing]){
							if($fx < $sx && $fz < $sz){
								$blocks[self::idx($fx, $py, $fz, $sy, $sz)] = self::state(
									"minecraft:end_portal_frame",
									VanillaBlocks::STONE(),
									["facing" => $facing, "eye" => (($mask & (1 << $bit)) !== 0) ? "true" : "false"]
								);
							}
						}
					}
					break;
			}

			foreach($p["chests"] as $c){
				$lx = max(1, min($sx - 2, $c["x"] - $bx0));
				$lz = max(1, min($sz - 2, $c["z"] - $bz0));
				$cy = $p["type"] === 8 && $sy >= 4 ? 2 : min(1, $sy - 1);
				self::setTile($blocks, $tiles, $sy, $sz, $lx, $cy, $lz, $chest);
			}
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $bx0, $by0, $bz0, 0, null, $p["chests"]);
		}
		return $out;
	}

	/** @return list<PlacedPiece> */
	public static function abandonedCamp(WorldGenerator $native, int $x, int $z) : array{
		$ground = $native->getSurfaceHeight($x + 8, $z + 8);
		if($ground < self::SEA_LEVEL){
			return [];
		}
		$nativePieces = $native->getStructurePieces("abandoned_camp", $x, $z);
		$chests = [];
		foreach($nativePieces as $p){
			foreach($p["chests"] as $c){
				$chests[] = $c;
			}
		}

		$sx = 7;
		$sy = 4;
		$sz = 7;
		$log = VanillaBlocks::OAK_LOG()->getStateId();
		$wool = VanillaBlocks::WOOL()->setColor(DyeColor::BROWN)->getStateId();
		$campfire = self::state("minecraft:campfire", VanillaBlocks::COBBLESTONE(), ["lit" => "false"]);
		$blocks = [];
		$tiles = [];

		$blocks[self::idx(3, 0, 3, $sy, $sz)] = $campfire;
		$blocks[self::idx(1, 0, 3, $sy, $sz)] = $log;
		$blocks[self::idx(5, 0, 3, $sy, $sz)] = $log;
		self::fillBox($blocks, $sy, $sz, 1, 0, 0, 5, 2, 0, $wool);
		self::fillBox($blocks, $sy, $sz, 2, 2, 1, 4, 2, 1, $wool);

		$chestBlock = VanillaBlocks::CHEST();
		$barrelBlock = self::block("minecraft:barrel", $chestBlock);
		foreach($chests as $i => $c){
			$isBarrel = str_starts_with($c["lootTable"], "barrels/");
			$lx = ($i * 2) % $sx;
			$lz = $i < 3 ? 5 : 6;
			self::setTile($blocks, $tiles, $sy, $sz, $lx, 0, $lz, $isBarrel ? $barrelBlock : $chestBlock);
		}
		if($chests === []){
			self::setTile($blocks, $tiles, $sy, $sz, 2, 0, 5, $chestBlock);
		}
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x + 5, $ground + 1, $z + 5, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, VanillaBlocks::DIRT()->getStateId(), $chests)];
	}

	/** @return list<PlacedPiece> */
	public static function fortress(WorldGenerator $native, int $x, int $z) : array{
		$nativePieces = $native->getStructurePieces("fortress", $x, $z, 160);
		if($nativePieces === []){
			return [];
		}
		$brick = self::state("minecraft:nether_bricks", VanillaBlocks::NETHERRACK());
		$fence = self::state("minecraft:nether_brick_fence", VanillaBlocks::NETHERRACK());
		$stairs = self::state("minecraft:nether_brick_stairs", VanillaBlocks::NETHERRACK());
		$soulSand = VanillaBlocks::SOUL_SAND()->getStateId();
		$wart = self::state("minecraft:nether_wart", VanillaBlocks::AIR());
		$lava = VanillaBlocks::LAVA()->getStateId();
		$spawner = self::block("minecraft:spawner", VanillaBlocks::NETHERRACK());
		$air = Block::EMPTY_STATE_ID;
		$chest = VanillaBlocks::CHEST();

		$ox = $x + 8;
		$oz = $z + 8;
		$out = [];
		foreach($nativePieces as $p){
			$bx0 = min($p["bb0x"], $p["bb1x"]);
			$bx1 = max($p["bb0x"], $p["bb1x"]);
			$by0 = min($p["bb0y"], $p["bb1y"]);
			$by1 = max($p["bb0y"], $p["bb1y"]);
			$bz0 = min($p["bb0z"], $p["bb1z"]);
			$bz1 = max($p["bb0z"], $p["bb1z"]);

			$sx = $bx1 - $bx0 + 1;
			$sy = $by1 - $by0 + 1;
			$sz = $bz1 - $bz0 + 1;
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 32 || $sy > 24 || $sz > 32){
				continue;
			}
			if(!self::withinReach($bx0, $bz0, $sx, $sz, $ox, $oz, 96)){
				continue;
			}
			if($by0 < self::NETHER_END_MIN_Y || $by1 > self::NETHER_END_MAX_Y){
				continue;
			}

			$blocks = [];
			$tiles = [];
			$isBridge = $p["type"] >= 1 && $p["type"] <= 6;
			self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, $sy - 1, $sz - 1, $air);
			self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, 0, $sz - 1, $brick);

			if($sy >= 3){
				if($isBridge){
					for($lx = 0; $lx < $sx; ++$lx){
						if(($lx & 1) === 0 || $p["type"] !== 5){
							$blocks[self::idx($lx, 1, 0, $sy, $sz)] = $fence;
							$blocks[self::idx($lx, 1, $sz - 1, $sy, $sz)] = $fence;
						}
					}
					for($lz = 0; $lz < $sz; ++$lz){
						if(($lz & 1) === 0 || $p["type"] !== 5){
							$blocks[self::idx(0, 1, $lz, $sy, $sz)] = $fence;
							$blocks[self::idx($sx - 1, 1, $lz, $sy, $sz)] = $fence;
						}
					}
					if($p["type"] === 4){ //BRIDGE_STAIRS
						$steps = min($sy - 2, max($sx, $sz));
						for($i = 0; $i < $steps; ++$i){
							if($sx >= $sz){
								self::fillBox($blocks, $sy, $sz, $i, 1 + $i, 1, $i, 1 + $i, max(1, $sz - 2), $stairs);
							}else{
								self::fillBox($blocks, $sy, $sz, 1, 1 + $i, $i, max(1, $sx - 2), 1 + $i, $i, $stairs);
							}
						}
					}elseif($p["type"] === 6 && $sx >= 5 && $sz >= 5){ //BRIDGE_CORRIDOR_ENTRANCE
						self::fillBox($blocks, $sy, $sz, ($sx >> 1) - 1, 0, ($sz >> 1) - 1, ($sx >> 1) + 1, 0, ($sz >> 1) + 1, $lava);
						self::fillBox($blocks, $sy, $sz, 0, $sy - 1, 0, $sx - 1, $sy - 1, $sz - 1, $brick);
					}
				}else{
					//enclosed corridor walls and roof with nether brick fence windows
					self::fillBox($blocks, $sy, $sz, 0, $sy - 1, 0, $sx - 1, $sy - 1, $sz - 1, $brick);
					for($ly = 1; $ly < $sy - 1; ++$ly){
						for($lx = 0; $lx < $sx; ++$lx){
							$isWindow = $ly === 2 && ($lx & 1) === 1;
							$blocks[self::idx($lx, $ly, 0, $sy, $sz)] = $isWindow ? $fence : $brick;
							$blocks[self::idx($lx, $ly, $sz - 1, $sy, $sz)] = $isWindow ? $fence : $brick;
						}
						for($lz = 0; $lz < $sz; ++$lz){
							$isWindow = $ly === 2 && ($lz & 1) === 1;
							$blocks[self::idx(0, $ly, $lz, $sy, $sz)] = $isWindow ? $fence : $brick;
							$blocks[self::idx($sx - 1, $ly, $lz, $sy, $sz)] = $isWindow ? $fence : $brick;
						}
					}
					self::carveArchways($blocks, $sx, $sy, $sz, 1, $air);
					if($p["type"] === 11){ //CORRIDOR_STAIRS
						$steps = min($sy - 2, max($sx, $sz) - 2);
						for($i = 0; $i < $steps; ++$i){
							if($sx >= $sz){
								self::fillBox($blocks, $sy, $sz, 1 + $i, 1 + $i, 1, 1 + $i, 1 + $i, max(1, $sz - 2), $stairs);
							}else{
								self::fillBox($blocks, $sy, $sz, 1, 1 + $i, 1 + $i, max(1, $sx - 2), 1 + $i, 1 + $i, $stairs);
							}
						}
					}
				}
			}

			if($p["type"] === 5 && $sx >= 3 && $sy >= 3 && $sz >= 3){ //BRIDGE_SPAWNER
				$cx = $sx >> 1;
				$cz = $sz >> 1;
				self::fillBox($blocks, $sy, $sz, max(0, $cx - 1), 1, max(0, $cz - 1), min($sx - 1, $cx + 1), 1, min($sz - 1, $cz + 1), $brick);
				self::setTile($blocks, $tiles, $sy, $sz, $cx, 2, $cz, $spawner);
			}elseif($p["type"] === 13 && $sx >= 5 && $sy >= 3 && $sz >= 5){ //CORRIDOR_NETHER_WART
				self::fillBox($blocks, $sy, $sz, 1, 0, 2, max(1, ($sx >> 1) - 1), 0, $sz - 3, $soulSand);
				self::fillBox($blocks, $sy, $sz, min($sx - 2, ($sx >> 1) + 1), 0, 2, $sx - 2, 0, $sz - 3, $soulSand);
				if($wart !== $air){
					self::fillBox($blocks, $sy, $sz, 1, 1, 2, max(1, ($sx >> 1) - 1), 1, $sz - 3, $wart);
					self::fillBox($blocks, $sy, $sz, min($sx - 2, ($sx >> 1) + 1), 1, 2, $sx - 2, 1, $sz - 3, $wart);
				}
			}

			foreach($p["chests"] as $c){
				$lx = max(0, min($sx - 1, $c["x"] - $bx0));
				$lz = max(0, min($sz - 1, $c["z"] - $bz0));
				self::setTile($blocks, $tiles, $sy, $sz, $lx, min(1, $sy - 1), $lz, $chest);
			}
			$flags = $isBridge ? PlacedPiece::FOUNDATION : 0;
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $bx0, $by0, $bz0, $flags, $isBridge ? $brick : null, $p["chests"]);
		}
		return $out;
	}

	/** @return list<PlacedPiece> */
	public static function endGateway(WorldGenerator $native, int $x, int $z, bool $fixed = false) : array{
		if(!$fixed){
			$ground = $native->getSurfaceHeight($x + 8, $z + 8);
			if($ground < 50){
				return [];
			}
			$px = $x + 7;
			$pz = $z + 7;
			$py = min(self::NETHER_END_MAX_Y - 5, $ground + 10);
		}else{
			$px = $x - 1;
			$pz = $z - 1;
			$py = 75;
		}
		$bedrock = VanillaBlocks::BEDROCK()->getStateId();
		$blocks = [];
		$sy = 5;
		$sz = 3;
		$blocks[self::idx(1, 0, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 4, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(0, 1, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(2, 1, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 1, 0, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 1, 2, $sy, $sz)] = $bedrock;
		$blocks[self::idx(0, 3, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(2, 3, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 3, 0, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 3, 2, $sy, $sz)] = $bedrock;
		return [new PlacedPiece(new StructureTemplate(3, $sy, $sz, $blocks), $px, $py, $pz)];
	}

	/** @return list<PlacedPiece> */
	public static function endIsland(Random $random, WorldGenerator $native, int $x, int $z) : array{
		if($native->getSurfaceHeight($x + 8, $z + 8) >= 20){
			return [];
		}
		$endStone = VanillaBlocks::END_STONE()->getStateId();
		$maxR = 4 + $random->nextBoundedInt(3);
		$height = $maxR + 1;
		$size = $maxR * 2 + 1;
		$blocks = [];
		for($ly = 0; $ly < $height; ++$ly){
			$r = max(1, (int) ($maxR * ($ly + 1) / $height));
			$r2 = $r * $r;
			for($lx = 0; $lx < $size; ++$lx){
				$dx = $lx - $maxR;
				for($lz = 0; $lz < $size; ++$lz){
					$dz = $lz - $maxR;
					if($dx * $dx + $dz * $dz <= $r2){
						$blocks[self::idx($lx, $ly, $lz, $height, $size)] = $endStone;
					}
				}
			}
		}
		$py = 52 + $random->nextBoundedInt(16);
		return [new PlacedPiece(new StructureTemplate($size, $height, $size, $blocks), $x + 8 - $maxR, $py, $z + 8 - $maxR)];
	}
}
