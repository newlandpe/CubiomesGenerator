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
		//base platform
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 4, 0, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 0, 1, 0, 4, 1, 4, $sandstone);
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, 3, 1, 3, $water);
		//open space and rim slabs
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 3, 2, 3, $air);
		foreach([[2, 0], [2, 4], [0, 2], [4, 2]] as [$sx, $szPos]){
			$blocks[self::idx($sx, 2, $szPos, $sy, $sz)] = $slab;
		}
		//four corner pillars
		foreach([[1, 1], [1, 3], [3, 1], [3, 3]] as [$cx, $cz]){
			self::fillBox($blocks, $sy, $sz, $cx, 2, $cz, $cx, 4, $cz, $sandstone);
		}
		//roof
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
		$orange = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::ORANGE)->getStateId();
		$blue = VanillaBlocks::STAINED_CLAY()->setColor(DyeColor::BLUE)->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$sx = 21;
		$sy = 25;
		$sz = 21;
		$floorY = 13;
		$blocks = [];
		$tiles = [];

		//underground treasure chamber
		self::fillBox($blocks, $sy, $sz, 8, 0, 8, 12, $floorY, 12, $sandstone);
		self::fillBox($blocks, $sy, $sz, 9, 1, 9, 11, $floorY - 1, 11, $air);
		//main floor
		self::fillBox($blocks, $sy, $sz, 0, $floorY - 1, 0, 20, $floorY, 20, $sandstone);
		//stepped pyramid
		for($step = 0; $step < 9; ++$step){
			$y = $floorY + 1 + $step;
			$min = $step;
			$max = 20 - $step;
			self::fillBox($blocks, $sy, $sz, $min, $y, $min, $max, $y, $max, $sandstone);
			if($max - $min >= 2){
				self::fillBox($blocks, $sy, $sz, $min + 1, $y, $min + 1, $max - 1, $y, $max - 1, $air);
			}
		}
		//twin front towers
		foreach([0, 16] as $tx){
			self::fillBox($blocks, $sy, $sz, $tx, $floorY, 0, $tx + 4, $floorY + 10, 4, $sandstone);
			self::fillBox($blocks, $sy, $sz, $tx + 1, $floorY + 1, 1, $tx + 3, $floorY + 9, 3, $air);
			$blocks[self::idx($tx + 2, $floorY + 5, 0, $sy, $sz)] = $orange;
			$blocks[self::idx($tx + 2, $floorY + 6, 0, $sy, $sz)] = $orange;
		}
		//front entrance
		self::fillBox($blocks, $sy, $sz, 9, $floorY + 1, 0, 11, $floorY + 4, 2, $air);
		//center floor emblem (drops into chamber)
		$blocks[self::idx(10, $floorY, 10, $sy, $sz)] = $blue;
		foreach([[10, 9], [10, 11], [9, 10], [11, 10]] as [$ox, $oz]){
			$blocks[self::idx($ox, $floorY, $oz, $sy, $sz)] = $orange;
		}

		//treasure chests matching cubiomes offsets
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
		$air = Block::EMPTY_STATE_ID;

		$sx = 12;
		$sy = 10;
		$sz = 15;
		$blocks = [];
		$tiles = [];

		self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, $sy - 1, $sz - 1, $cobble);
		self::fillBox($blocks, $sy, $sz, 1, 1, 1, $sx - 2, 4, $sz - 2, $air);
		self::fillBox($blocks, $sy, $sz, 2, 5, 2, $sx - 3, 8, $sz - 3, $air);
		//mossy facade accents
		for($lx = 0; $lx < $sx; ++$lx){
			for($lz = 0; $lz < $sz; ++$lz){
				if((($lx + $lz) & 3) === 0){
					$blocks[self::idx($lx, 0, $lz, $sy, $sz)] = $mossy;
					$blocks[self::idx($lx, $sy - 1, $lz, $sy, $sz)] = $mossy;
				}
			}
		}
		//entrance doorway
		self::fillBox($blocks, $sy, $sz, 5, 1, 0, 6, 3, 1, $air);

		$chest = VanillaBlocks::CHEST();
		self::setTile($blocks, $tiles, $sy, $sz, 9, 1, 4, $chest);
		self::setTile($blocks, $tiles, $sy, $sz, 8, 1, 11, $chest);

		$nativePieces = $native->getStructurePieces("jungle_temple", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - 1, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $cobble, $chests)];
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

		//stilts
		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			self::fillBox($blocks, $sy, $sz, $lx, 0, $lz, $lx, 5, $lz, $log);
		}
		//floor deck
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 5, 2, 7, $spruce);
		//walls
		self::fillBox($blocks, $sy, $sz, 1, 3, 2, 5, 4, 7, $spruce);
		self::fillBox($blocks, $sy, $sz, 2, 3, 3, 4, 4, 6, $air);
		//doorway & windows
		self::fillBox($blocks, $sy, $sz, 3, 3, 2, 3, 4, 2, $air);
		$blocks[self::idx(1, 4, 4, $sy, $sz)] = $fence;
		$blocks[self::idx(5, 4, 4, $sy, $sz)] = $fence;
		//roof
		self::fillBox($blocks, $sy, $sz, 0, 5, 1, 6, 5, 8, $spruce);
		self::fillBox($blocks, $sy, $sz, 1, 6, 2, 5, 6, 7, $spruce);

		//interior props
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
		self::fillBox($blocks, $sy, $sz, 0, 0, 0, 57, 4, 57, $prismarine);
		self::fillBox($blocks, $sy, $sz, 2, 1, 2, 55, 3, 55, $water);
		//main hall
		self::fillBox($blocks, $sy, $sz, 8, 4, 8, 49, 13, 49, $bricks);
		self::fillBox($blocks, $sy, $sz, 10, 5, 10, 47, 12, 47, $water);
		//upper crown
		self::fillBox($blocks, $sy, $sz, 18, 13, 18, 39, 18, 39, $prismarine);
		self::fillBox($blocks, $sy, $sz, 20, 14, 20, 37, 17, 37, $water);
		self::fillBox($blocks, $sy, $sz, 24, 18, 24, 33, 22, 33, $dark);
		//gold core chamber
		self::fillBox($blocks, $sy, $sz, 26, 7, 26, 31, 12, 31, $dark);
		self::fillBox($blocks, $sy, $sz, 28, 9, 28, 29, 10, 29, $gold);
		//corner sea lanterns
		foreach([[8, 8], [49, 8], [8, 49], [49, 49]] as [$lx, $lz]){
			$blocks[self::idx($lx, 13, $lz, $sy, $sz)] = $lantern;
		}
		//entrance arch
		self::fillBox($blocks, $sy, $sz, 27, 5, 8, 30, 9, 10, $water);
		$blocks[self::idx(27, 10, 8, $sy, $sz)] = $lantern;
		$blocks[self::idx(30, 10, 8, $sy, $sz)] = $lantern;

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

		$planks = ($isMesa ? self::state("minecraft:dark_oak_planks", VanillaBlocks::OAK_PLANKS()) : VanillaBlocks::OAK_PLANKS()->getStateId());
		$fence = $isMesa ? self::state("minecraft:dark_oak_fence", VanillaBlocks::OAK_FENCE()) : VanillaBlocks::OAK_FENCE()->getStateId();
		$rail = self::state("minecraft:rail", VanillaBlocks::AIR());
		$cobweb = self::state("minecraft:cobweb", VanillaBlocks::AIR());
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
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 40 || $sy > 20 || $sz > 40 || $sx * $sy * $sz > 65536){
				continue;
			}
			if(!self::withinReach($bx0, $bz0, $sx, $sz, $ox, $oz, 96)){
				continue;
			}
			if($by0 < self::OVERWORLD_MIN_Y || $by1 > self::OVERWORLD_MAX_Y){
				continue;
			}

			$blocks = [];
			$tiles = [];
			self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, $sy - 1, $sz - 1, $air);
			self::fillBox($blocks, $sy, $sz, 0, 0, 0, $sx - 1, 0, $sz - 1, $planks);

			//support beams and rails along the longer axis
			if($sx >= 3 && $sy >= 3 && $sz >= 3){
				if($sx >= $sz){
					$midZ = $sz >> 1;
					for($lx = 1; $lx < $sx - 1; $lx += 4){
						self::fillBox($blocks, $sy, $sz, $lx, 1, 0, $lx, $sy - 2, 0, $fence);
						self::fillBox($blocks, $sy, $sz, $lx, 1, $sz - 1, $lx, $sy - 2, $sz - 1, $fence);
						self::fillBox($blocks, $sy, $sz, $lx, $sy - 1, 0, $lx, $sy - 1, $sz - 1, $planks);
					}
					if($rail !== $air){
						for($lx = 0; $lx < $sx; ++$lx){
							if($random->nextBoundedInt(3) !== 0){
								$blocks[self::idx($lx, 1, $midZ, $sy, $sz)] = $rail;
							}
						}
					}
				}else{
					$midX = $sx >> 1;
					for($lz = 1; $lz < $sz - 1; $lz += 4){
						self::fillBox($blocks, $sy, $sz, 0, 1, $lz, 0, $sy - 2, $lz, $fence);
						self::fillBox($blocks, $sy, $sz, $sx - 1, 1, $lz, $sx - 1, $sy - 2, $lz, $fence);
						self::fillBox($blocks, $sy, $sz, 0, $sy - 1, $lz, $sx - 1, $sy - 1, $lz, $planks);
					}
					if($rail !== $air){
						for($lz = 0; $lz < $sz; ++$lz){
							if($random->nextBoundedInt(3) !== 0){
								$blocks[self::idx($midX, 1, $lz, $sy, $sz)] = $rail;
							}
						}
					}
				}
				if($cobweb !== $air && $random->nextBoundedInt(2) === 0){
					$blocks[self::idx($random->nextBoundedInt($sx), $sy - 1, $random->nextBoundedInt($sz), $sy, $sz)] = $cobweb;
				}
			}

			foreach($p["chests"] as $c){
				$lx = max(0, min($sx - 1, $c["x"] - $bx0));
				$lz = max(0, min($sz - 1, $c["z"] - $bz0));
				self::setTile($blocks, $tiles, $sy, $sz, $lx, min(1, $sy - 1), $lz, $chest);
			}
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $bx0, $by0, $bz0, 0, null, $p["chests"]);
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
		$bookshelf = self::state("minecraft:bookshelf", VanillaBlocks::OAK_PLANKS());
		$ironBars = self::state("minecraft:iron_bars", VanillaBlocks::COBBLESTONE());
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
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 32 || $sy > 24 || $sz > 32 || $sx * $sy * $sz > 65536){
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
			//stone brick shell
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

			//room-specific details
			if($p["type"] === 1 && $sx >= 5 && $sz >= 5 && $sy >= 4){ //SH_PRISON_HALL
				self::fillBox($blocks, $sy, $sz, 2, 1, 1, 2, min(3, $sy - 2), $sz - 2, $ironBars);
			}elseif($p["type"] === 9 && $sx >= 5 && $sz >= 5 && $sy >= 4){ //SH_LIBRARY
				self::fillBox($blocks, $sy, $sz, 1, 1, 1, 1, $sy - 2, $sz - 2, $bookshelf);
				self::fillBox($blocks, $sy, $sz, $sx - 2, 1, 1, $sx - 2, $sy - 2, $sz - 2, $bookshelf);
			}elseif($p["type"] === 10 && $sx >= 7 && $sz >= 7 && $sy >= 5){ //SH_PORTAL_ROOM
				$cx = $sx >> 1;
				$cz = $sz >> 1;
				$py = min(2, $sy - 2);
				self::fillBox($blocks, $sy, $sz, $cx - 1, $py - 1, $cz - 1, $cx + 1, $py - 1, $cz + 1, $lava);
				$mask = $p["additionalData"] & 0xfff;
				$frames = [
					[$cx - 1, $cz - 2, "south"], [$cx, $cz - 2, "south"], [$cx + 1, $cz - 2, "south"],
					[$cx + 2, $cz - 1, "west"], [$cx + 2, $cz, "west"], [$cx + 2, $cz + 1, "west"],
					[$cx + 1, $cz + 2, "north"], [$cx, $cz + 2, "north"], [$cx - 1, $cz + 2, "north"],
					[$cx - 2, $cz + 1, "east"], [$cx - 2, $cz, "east"], [$cx - 2, $cz - 1, "east"],
				];
				foreach($frames as $bit => [$fx, $fz, $facing]){
					if($fx >= 0 && $fx < $sx && $fz >= 0 && $fz < $sz){
						$blocks[self::idx($fx, $py, $fz, $sy, $sz)] = self::state(
							"minecraft:end_portal_frame",
							VanillaBlocks::STONE(),
							["facing" => $facing, "eye" => (($mask & (1 << $bit)) !== 0) ? "true" : "false"]
						);
					}
				}
			}

			foreach($p["chests"] as $c){
				$lx = max(1, min($sx - 2, $c["x"] - $bx0));
				$lz = max(1, min($sz - 2, $c["z"] - $bz0));
				self::setTile($blocks, $tiles, $sy, $sz, $lx, min(1, $sy - 1), $lz, $chest);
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

		//log seating and unlit campfire
		$blocks[self::idx(3, 0, 3, $sy, $sz)] = $campfire;
		$blocks[self::idx(1, 0, 3, $sy, $sz)] = $log;
		$blocks[self::idx(5, 0, 3, $sy, $sz)] = $log;
		//small tent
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
		$soulSand = VanillaBlocks::SOUL_SAND()->getStateId();
		$wart = self::state("minecraft:nether_wart", VanillaBlocks::AIR());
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
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 32 || $sy > 24 || $sz > 32 || $sx * $sy * $sz > 65536){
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
					//parapet fences along bridge edges
					for($lx = 0; $lx < $sx; ++$lx){
						$blocks[self::idx($lx, 1, 0, $sy, $sz)] = $fence;
						$blocks[self::idx($lx, 1, $sz - 1, $sy, $sz)] = $fence;
					}
					for($lz = 0; $lz < $sz; ++$lz){
						$blocks[self::idx(0, 1, $lz, $sy, $sz)] = $fence;
						$blocks[self::idx($sx - 1, 1, $lz, $sy, $sz)] = $fence;
					}
				}else{
					//enclosed corridor walls and roof
					self::fillBox($blocks, $sy, $sz, 0, $sy - 1, 0, $sx - 1, $sy - 1, $sz - 1, $brick);
					for($ly = 1; $ly < $sy - 1; ++$ly){
						for($lx = 0; $lx < $sx; ++$lx){
							$blocks[self::idx($lx, $ly, 0, $sy, $sz)] = $brick;
							$blocks[self::idx($lx, $ly, $sz - 1, $sy, $sz)] = $brick;
						}
						for($lz = 0; $lz < $sz; ++$lz){
							$blocks[self::idx(0, $ly, $lz, $sy, $sz)] = $brick;
							$blocks[self::idx($sx - 1, $ly, $lz, $sy, $sz)] = $brick;
						}
					}
				}
			}

			if($p["type"] === 5 && $sx >= 3 && $sy >= 3 && $sz >= 3){ //BRIDGE_SPAWNER
				self::setTile($blocks, $tiles, $sy, $sz, $sx >> 1, 1, $sz >> 1, $spawner);
			}elseif($p["type"] === 13 && $sx >= 5 && $sy >= 3 && $sz >= 5){ //CORRIDOR_NETHER_WART
				self::fillBox($blocks, $sy, $sz, 2, 0, 2, $sx - 3, 0, $sz - 3, $soulSand);
				if($wart !== $air){
					self::fillBox($blocks, $sy, $sz, 2, 1, 2, $sx - 3, 1, $sz - 3, $wart);
				}
			}

			foreach($p["chests"] as $c){
				$lx = max(0, min($sx - 1, $c["x"] - $bx0));
				$lz = max(0, min($sz - 1, $c["z"] - $bz0));
				self::setTile($blocks, $tiles, $sy, $sz, $lx, min(1, $sy - 1), $lz, $chest);
			}
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $bx0, $by0, $bz0, 0, null, $p["chests"]);
		}
		return $out;
	}

	/** @return list<PlacedPiece> */
	public static function endGateway(WorldGenerator $native, int $x, int $z) : array{
		$ground = $native->getSurfaceHeight($x + 8, $z + 8);
		if($ground < 50){
			return [];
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
		$py = min(self::NETHER_END_MAX_Y - $sy, $ground + 10);
		return [new PlacedPiece(new StructureTemplate(3, $sy, $sz, $blocks), $x + 7, $py, $z + 7)];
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
