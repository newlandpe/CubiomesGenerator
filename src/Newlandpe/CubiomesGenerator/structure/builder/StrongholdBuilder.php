<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use function max;
use function min;

/**
 * Vanilla StrongholdPieces layouts oriented to match cubiomes rotPos():
 * includes randomized stone-brick weathering, SmallDoorType entrances,
 * prison halls with iron doors, storeroom/fountain/pillar crossings, straight
 * and spiral staircases, five-crossing multi-level hubs, chest corridors,
 * two-story libraries with chandeliers and ladders, and the End portal room
 * with 12 inward-facing portal frames matching cubiomes eye bits.
 */
final class StrongholdBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$nativePieces = $this->native->getStructurePieces("stronghold", $x, $z, 160);
		if($nativePieces === []){
			return [];
		}

		$yOffset = -54;
		$stoneBricks = VanillaBlocks::STONE_BRICKS()->getStateId();
		$mossy = VanillaBlocks::MOSSY_STONE_BRICKS()->getStateId();
		$cracked = VanillaBlocks::CRACKED_STONE_BRICKS()->getStateId();
		$cobble = VanillaBlocks::COBBLESTONE()->getStateId();
		$smoothSlab = VanillaBlocks::SMOOTH_STONE_SLAB()->getStateId();
		$brickSlab = VanillaBlocks::STONE_BRICK_SLAB()->getStateId();
		$stoneStairsSouth = VanillaBlocks::STONE_BRICK_STAIRS()->setFacing(Facing::SOUTH)->getStateId();
		$stoneStairsNorth = VanillaBlocks::STONE_BRICK_STAIRS()->setFacing(Facing::NORTH)->getStateId();
		$cobbleStairsNorth = VanillaBlocks::COBBLESTONE_STAIRS()->setFacing(Facing::NORTH)->getStateId();
		$bookshelf = VanillaBlocks::BOOKSHELF()->getStateId();
		$planks = VanillaBlocks::OAK_PLANKS()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$ironBars = VanillaBlocks::IRON_BARS()->getStateId();
		$cobweb = VanillaBlocks::COBWEB()->getStateId();
		$torch = VanillaBlocks::TORCH()->getStateId();
		$torchNorth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "north"]);
		$torchSouth = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "south"]);
		$torchEast = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "east"]);
		$torchWest = self::state("minecraft:wall_torch", VanillaBlocks::TORCH(), ["facing" => "west"]);
		$ladderNorth = VanillaBlocks::LADDER()->setFacing(Facing::NORTH)->getStateId();
		$ladderSouth = VanillaBlocks::LADDER()->setFacing(Facing::SOUTH)->getStateId();
		$buttonSouth = VanillaBlocks::STONE_BUTTON()->setFacing(Facing::SOUTH)->getStateId();
		$water = VanillaBlocks::WATER()->getStateId();
		$lava = VanillaBlocks::LAVA()->getStateId();
		$spawner = self::block("minecraft:spawner", VanillaBlocks::STONE_BRICKS());
		$chest = VanillaBlocks::CHEST();
		$air = Block::EMPTY_STATE_ID;

		$stoneSelector = static function() use ($random, $stoneBricks, $mossy, $cracked) : int{
			$roll = $random->nextBoundedInt(4);
			return match($roll){
				2 => $mossy,
				3 => $cracked,
				default => $stoneBricks,
			};
		};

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

			$type = $p["type"];
			$rot = $p["rotation"] & 3;
			$w = ($rot & 1) === 1 ? $sz : $sx;
			$h = $sy;
			$d = ($rot & 1) === 1 ? $sx : $sz;
			$c = new PieceCanvas($w, $h, $d);

			// Hollow weathered stone-brick shell
			$c->fillHollow(0, 0, 0, $w - 1, $h - 1, $d - 1, $stoneBricks, $air);
			$c->fillRandom(0, 0, 0, $w - 1, $h - 1, $d - 1, $stoneSelector, true);

			// Side mapping matching stronghold.c left/right conventions
			$turnLeftX = ($rot === 0 || $rot === 1) ? 0 : ($w - 1);
			$turnRightX = ($rot === 0 || $rot === 1) ? ($w - 1) : 0;

			switch($type){
				case 0: // SH_STRAIGHT (5x5x7)
					$this->placeEntrance($c, 1, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(1, 1, $d - 1, 3, 3, $d - 1, $air);
					$hasLeft = ($p["additionalData"] & 1) !== 0;
					$hasRight = ($p["additionalData"] & 2) !== 0;
					if($hasLeft){
						$c->fill($turnLeftX, 1, 2, $turnLeftX, 3, 4, $air);
					}else{
						$c->set($turnLeftX === 0 ? 1 : $w - 2, 2, 3, $turnLeftX === 0 ? $torchEast : $torchWest);
					}
					if($hasRight){
						$c->fill($turnRightX, 1, 2, $turnRightX, 3, 4, $air);
					}else{
						$c->set($turnRightX === 0 ? 1 : $w - 2, 2, 3, $turnRightX === 0 ? $torchEast : $torchWest);
					}
					break;

				case 1: // SH_PRISON_HALL (9x5x11)
					$this->placeEntrance($c, 1, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(1, 1, $d - 1, 3, 3, $d - 1, $air);
					// Iron-bars cell wall along x = 4 with stone-brick jambs and cell divider
					$c->fill(4, 1, 1, 4, 3, $d - 2, $ironBars);
					$c->fill(4, 1, 1, 4, 3, 1, $stoneBricks);
					$c->fill(4, 1, $d - 2, 4, 3, $d - 2, $stoneBricks);
					$c->fill(4, 1, 5, $w - 2, 3, 5, $stoneBricks);
					// Two cell iron doors (lower + upper halves)
					$this->placeDoor($c, 4, 1, 3, Facing::EAST, true);
					$this->placeDoor($c, 4, 1, 7, Facing::EAST, true);
					// Hallway wall torches
					$c->set(1, 2, 3, $torchEast);
					$c->set(1, 2, 7, $torchEast);
					break;

				case 2: // SH_LEFT_TURN (5x5x5)
				case 3: // SH_RIGHT_TURN (5x5x5)
					$exitX = $type === 2 ? $turnLeftX : $turnRightX;
					$this->placeEntrance($c, 1, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill($exitX, 1, 1, $exitX, 3, 3, $air);
					break;

				case 4: // SH_ROOM_CROSSING (11x7x11)
					$this->placeEntrance($c, 4, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(4, 1, $d - 1, 6, 3, $d - 1, $air);
					$c->fill(0, 1, 4, 0, 3, 6, $air);
					$c->fill($w - 1, 1, 4, $w - 1, 3, 6, $air);
					if(($p["additionalData"] & 1) !== 0){
						// Storeroom loft with central shaft, oak fence railing, and ladder
						$c->fill(1, 4, 1, $w - 2, 4, $d - 2, $planks);
						$c->fill(4, 4, 4, 6, 4, 6, $air);
						$c->fill(3, 5, 3, 7, 5, 3, $fence);
						$c->fill(3, 5, 7, 7, 5, 7, $fence);
						$c->fill(3, 5, 4, 3, 5, 6, $fence);
						$c->fill(7, 5, 4, 7, 5, 6, $fence);
						$c->fill(4, 1, 3, 4, 4, 3, $ladderSouth);
						$c->set(2, 2, 2, $torchEast);
						$c->set(8, 5, 2, $torchWest);
					}elseif($random->nextBoundedInt(2) === 0){
						// Central pillar + 4 wall torches
						$c->fill(4, 1, 4, 6, 1, 6, $brickSlab);
						$c->fill(5, 1, 5, 5, $h - 2, 5, $stoneBricks);
						$c->set(4, 3, 5, $torchWest);
						$c->set(6, 3, 5, $torchEast);
						$c->set(5, 3, 4, $torchNorth);
						$c->set(5, 3, 6, $torchSouth);
					}else{
						// Water fountain
						$c->fill(3, 1, 3, 7, 1, 7, $cobble);
						$c->fill(4, 1, 4, 6, 1, 6, $water);
						$c->fill(5, 1, 5, 5, 3, 5, $stoneBricks);
						$c->set(5, 4, 5, $water);
						$c->set(3, 2, 5, $torchWest);
						$c->set(7, 2, 5, $torchEast);
					}
					break;

				case 5: // SH_STRAIGHT_STAIRS_DOWN (5x11x8)
					$c->fill(1, 7, 0, 3, 9, 0, $air);
					$c->fill(1, 1, $d - 1, 3, 3, $d - 1, $air);
					for($s = 0; $s < 6; ++$s){
						$lz = 1 + $s;
						$stepY = 6 - $s;
						if($lz >= $d - 1){
							break;
						}
						if($stepY > 1){
							$c->fill(1, 1, $lz, 3, $stepY - 1, $lz, $stoneBricks);
						}
						$c->fill(1, $stepY, $lz, 3, $stepY, $lz, $cobbleStairsNorth);
					}
					$c->set(1, 8, 2, $torchEast);
					$c->set(3, 3, 5, $torchWest);
					break;

				case 6: // SH_STAIRS_DOWN (5x11x5) - spiral staircase
					$c->fill(1, 7, 0, 3, 9, 0, $air);
					$c->fill(1, 1, $d - 1, 3, 3, $d - 1, $air);
					// Central stone-brick column
					$c->fill(2, 1, 2, 2, $h - 2, 2, $stoneBricks);
					// Descending spiral steps around (2, *, 2)
					$c->fill(1, 6, 1, 3, 6, 1, $stoneBricks);
					$c->set(1, 5, 2, $stoneBricks);
					$c->set(1, 5, 1, $smoothSlab);
					$c->set(1, 4, 3, $stoneBricks);
					$c->set(1, 4, 2, $smoothSlab);
					$c->set(2, 3, 3, $stoneBricks);
					$c->set(1, 3, 3, $smoothSlab);
					$c->set(3, 2, 3, $stoneBricks);
					$c->set(2, 2, 3, $smoothSlab);
					$c->set(3, 1, 2, $stoneBricks);
					$c->set(3, 1, 3, $smoothSlab);
					$c->set(1, 8, 1, $torchEast);
					$c->set(3, 3, 3, $torchWest);
					break;

				case 7: // SH_FIVE_CROSSING (10x9x11)
					// Entrance z = 0 (y = 3..5) and forward exit z = 10 (y = 1..3)
					$this->placeEntrance($c, 4, 3, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(5, 1, $d - 1, 7, 3, $d - 1, $air);
					// Upper landing and descending stairs to lower floor
					$c->fill(1, 1, 1, $w - 2, 2, 3, $stoneBricks);
					$c->fill(4, 2, 4, 6, 2, 4, $stoneStairsNorth);
					$c->fill(4, 1, 5, 6, 1, 5, $stoneStairsNorth);
					// Upper oak-plank side galleries
					$c->fill(1, 4, 4, 3, 4, 8, $planks);
					$c->fill($w - 4, 4, 4, $w - 2, 4, 8, $planks);
					$c->fill(3, 5, 4, 3, 5, 8, $fence);
					$c->fill($w - 4, 5, 4, $w - 4, 5, 8, $fence);
					// Stairs up from entrance landing to side galleries
					$c->set(3, 3, 2, $stoneStairsSouth);
					$c->set(3, 4, 3, $stoneStairsSouth);
					$c->set($w - 4, 3, 2, $stoneStairsSouth);
					$c->set($w - 4, 4, 3, $stoneStairsSouth);
					// Side exits from cubiomes additionalData bits 0..3
					$data = $p["additionalData"];
					if(($data & (1 << 0)) !== 0){
						$c->fill($turnLeftX, 1, 3, $turnLeftX, 3, 5, $air);
					}
					if(($data & (1 << 1)) !== 0){
						$c->fill($turnLeftX, 5, 5, $turnLeftX, 7, 7, $air);
					}
					if(($data & (1 << 2)) !== 0){
						$c->fill($turnRightX, 1, 3, $turnRightX, 3, 5, $air);
					}
					if(($data & (1 << 3)) !== 0){
						$c->fill($turnRightX, 5, 5, $turnRightX, 7, 7, $air);
					}
					// Central support pillar + torches
					$c->fill(5, 1, 6, 5, $h - 2, 6, $stoneBricks);
					$c->set(4, 3, 6, $torchWest);
					$c->set(6, 3, 6, $torchEast);
					break;

				case 8: // SH_CHEST_CORRIDOR (5x5x7)
					$this->placeEntrance($c, 1, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(1, 1, $d - 1, 3, 3, $d - 1, $air);
					// Raised stone slab altar along right wall (chest placed below from cubiomes)
					$c->fill(3, 1, 2, 3, 1, 4, $brickSlab);
					$c->set(1, 2, 3, $torchEast);
					break;

				case 9: // SH_LIBRARY (14x11x15 tall or 14x6x15 short)
					$this->placeEntrance($c, 4, 1, 0, $random, $air, $planks, $ironBars, $stoneBricks, $buttonSouth);
					$c->fill(2, 0, 1, $w - 3, 0, $d - 2, $planks);
					// Perimeter lower bookshelves
					$c->fill(1, 1, 1, 1, min(4, $h - 2), $d - 2, $bookshelf);
					$c->fill($w - 2, 1, 1, $w - 2, min(4, $h - 2), $d - 2, $bookshelf);
					$c->fill(1, 1, $d - 2, $w - 2, min(4, $h - 2), $d - 2, $bookshelf);
					// 4 freestanding bookshelf aisles
					foreach([[3, 3], [9, 3], [3, 8], [9, 8]] as [$ax, $az]){
						$c->fill($ax, 1, $az, $ax + 1, 3, $az + 2, $bookshelf);
						$c->fill($ax, 4, $az, $ax + 1, 4, $az + 2, $planks);
					}
					// Hanging fence + torch chandeliers
					foreach([[6, 5], [6, 10]] as [$cx, $cz]){
						$topY = $h - 2;
						$c->fill($cx, max(4, $topY - 1), $cz, $cx + 1, $topY, $cz, $fence);
						$c->set($cx, max(4, $topY - 1), $cz + 1, $torchSouth);
						$c->set($cx + 1, max(4, $topY - 1), $cz - 1, $torchNorth);
					}
					// Cobwebs in upper corners and along aisles
					foreach([[2, $h - 2, 2], [$w - 3, $h - 2, 2], [2, $h - 2, $d - 3], [$w - 3, $h - 2, $d - 3], [5, 4, 4], [8, 4, 9]] as [$wx, $wy, $wz]){
						if($c->get($wx, $wy, $wz) === $air){
							$c->set($wx, $wy, $wz, $cobweb);
						}
					}
					// Upper mezzanine gallery for tall (2-story) libraries
					if($h >= 11){
						$c->fill(1, 5, 1, 4, 5, $d - 2, $planks);
						$c->fill($w - 5, 5, 1, $w - 2, 5, $d - 2, $planks);
						$c->fill(1, 5, 1, $w - 2, 5, 3, $planks);
						$c->fill(1, 5, $d - 4, $w - 2, 5, $d - 2, $planks);
						// Oak fence railing around open center
						$c->fill(4, 6, 3, 4, 6, $d - 4, $fence);
						$c->fill($w - 5, 6, 3, $w - 5, 6, $d - 4, $fence);
						$c->fill(4, 6, 3, $w - 5, 6, 3, $fence);
						$c->fill(4, 6, $d - 4, $w - 5, 6, $d - 4, $fence);
						// Upper bookshelves along perimeter walls
						$c->fill(1, 6, 1, 1, 9, $d - 2, $bookshelf);
						$c->fill($w - 2, 6, 1, $w - 2, 9, $d - 2, $bookshelf);
						$c->fill(1, 6, $d - 2, $w - 2, 9, $d - 2, $bookshelf);
						$c->fill(1, 6, 1, 3, 9, 1, $bookshelf);
						$c->fill($w - 4, 6, 1, $w - 2, 9, 1, $bookshelf);
						// Ladder climbing back wall up to gallery
						$c->fill(10, 1, $d - 3, 10, 5, $d - 3, $ladderNorth);
					}
					break;

				case 10: // SH_PORTAL_ROOM (11x8x16)
					// Iron-bars entrance doorway at z = 0
					$c->fill(4, 1, 0, 6, 3, 0, $ironBars);
					$c->fill(5, 1, 0, 5, 2, 0, $air);
					// Side iron-bars windows and recessed lava troughs
					foreach([4, 9] as $tz){
						$c->fill(0, 2, $tz, 0, 4, $tz + 2, $ironBars);
						$c->fill($w - 1, 2, $tz, $w - 1, 4, $tz + 2, $ironBars);
						$c->fill(1, 1, $tz, 1, 1, $tz + 2, $lava);
						$c->fill($w - 2, 1, $tz, $w - 2, 1, $tz + 2, $lava);
						$c->fill(2, 1, $tz, 2, 1, $tz + 2, $stoneBricks);
						$c->fill($w - 3, 1, $tz, $w - 3, 1, $tz + 2, $stoneBricks);
					}
					// 3-step staircase leading up to dais
					$c->fill(4, 1, 5, 6, 1, 5, $stoneStairsSouth);
					$c->fill(4, 1, 6, 6, 1, 7, $stoneBricks);
					$c->fill(4, 2, 6, 6, 2, 6, $stoneStairsSouth);
					$c->fill(4, 2, 7, 6, 2, 7, $stoneBricks);
					$c->fill(4, 3, 7, 6, 3, 7, $stoneStairsSouth);
					// Silverfish spawner on the middle step
					$c->setTile(5, 3, 6, $spawner);
					// Raised dais and central 3x3 lava pool
					$c->fill(3, 1, 8, 7, 2, 12, $stoneBricks);
					$c->fill(4, 2, 9, 6, 2, 11, $lava);
					$c->fill(4, 3, 9, 6, 3, 11, $air);
					// 12 inward-facing End Portal Frames matching cubiomes eye bits
					$mask = $p["additionalData"] & 0xfff;
					$frames = [
						[4, 8, Facing::SOUTH], [5, 8, Facing::SOUTH], [6, 8, Facing::SOUTH],
						[7, 9, Facing::WEST], [7, 10, Facing::WEST], [7, 11, Facing::WEST],
						[6, 12, Facing::NORTH], [5, 12, Facing::NORTH], [4, 12, Facing::NORTH],
						[3, 11, Facing::EAST], [3, 10, Facing::EAST], [3, 9, Facing::EAST],
					];
					foreach($frames as $bit => [$fx, $fz, $facing]){
						$frame = VanillaBlocks::END_PORTAL_FRAME()
							->setFacing($facing)
							->setEye(($mask & (1 << $bit)) !== 0);
						$c->set($fx, 3, $fz, $frame->getStateId());
					}
					// Wall torches flanking the dais
					$c->set(2, 4, 8, $torchEast);
					$c->set($w - 3, 4, 8, $torchWest);
					$c->set(5, 5, 14, $torchNorth);
					$c->set(5, 4, 1, $torch);
					break;

				case 11: // SH_FILLER_CORRIDOR (5x5xD)
					$c->fill(1, 1, 0, 3, 3, $d - 1, $air);
					break;

				default:
					$c->fill(1, 1, 0, max(1, $w - 2), min(3, $h - 2), $d - 1, $air);
					break;
			}

			// Exact cubiomes chest placement
			foreach($p["chests"] as $ch){
				[$lx, $lz] = PieceCanvas::worldOffsetToLocal($ch["x"] - $bx0, $ch["z"] - $bz0, $w, $d, $rot);
				$lx = $w >= 3 ? max(1, min($w - 2, $lx)) : max(0, min($w - 1, $lx));
				$lz = $d >= 3 ? max(1, min($d - 2, $lz)) : max(0, min($d - 1, $lz));
				$cy = match($type){
					8 => 2, // SH_CHEST_CORRIDOR: on top of slab at y = 1
					4 => 5, // SH_ROOM_CROSSING: on top of storeroom loft floor at y = 4
					9 => ($h >= 11 && $lz <= 2) ? 6 : 1, // SH_LIBRARY: upper gallery or ground floor
					default => 1,
				};
				$cy = min(max(1, $h - 2), $cy);
				if($cy + 1 < $h){
					$c->set($lx, $cy + 1, $lz, $air);
				}
				$c->setTile($lx, $cy, $lz, $chest);
			}

			$out[] = new PlacedPiece($c->toOrientedTemplate($rot), $bx0, $by0, $bz0, 0, null, $p["chests"]);
		}

		return $out;
	}

	private function placeEntrance(
		PieceCanvas $c,
		int $x,
		int $y,
		int $z,
		Random $random,
		int $air,
		int $planks,
		int $ironBars,
		int $stoneBricks,
		int $buttonSouth
	) : void{
		$doorType = $random->nextBoundedInt(4);
		switch($doorType){
			case 0: // Open 3x3 archway
				$c->fill($x, $y, $z, $x + 2, $y + 2, $z, $air);
				break;
			case 1: // Oak planks frame with wooden door
				$c->fill($x, $y, $z, $x + 2, $y + 2, $z, $planks);
				$this->placeDoor($c, $x + 1, $y, $z, Facing::SOUTH, false);
				break;
			case 2: // Iron-bars grate with 1x2 walkthrough
				$c->fill($x, $y, $z, $x + 2, $y + 2, $z, $ironBars);
				$c->fill($x + 1, $y, $z, $x + 1, $y + 1, $z, $air);
				break;
			default: // Stone-brick frame with iron door and button
				$c->fill($x, $y, $z, $x + 2, $y + 2, $z, $stoneBricks);
				$this->placeDoor($c, $x + 1, $y, $z, Facing::SOUTH, true);
				$c->set($x + 2, $y + 1, $z + 1, $buttonSouth);
				break;
		}
	}

	private function placeDoor(PieceCanvas $c, int $x, int $y, int $z, int $facing, bool $iron) : void{
		$lower = ($iron ? VanillaBlocks::IRON_DOOR() : VanillaBlocks::OAK_DOOR())->setFacing($facing)->setTop(false);
		$upper = ($iron ? VanillaBlocks::IRON_DOOR() : VanillaBlocks::OAK_DOOR())->setFacing($facing)->setTop(true);
		$c->set($x, $y, $z, $lower->getStateId());
		$c->set($x, $y + 1, $z, $upper->getStateId());
	}
}
