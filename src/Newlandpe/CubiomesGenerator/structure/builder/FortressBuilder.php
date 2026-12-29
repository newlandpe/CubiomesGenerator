<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;
use function min;

/**
 * Vanilla NetherBridgePieces layouts oriented to match cubiomes rotPos():
 * supports bridges on arched foundation piers, fortified crossings, winding
 * bridge stairs, blaze spawner thrones, lava-well castle entrances, enclosed
 * corridors with fence windows, stairways, nether wart stalk rooms, and
 * jagged bridge ends.
 */
final class FortressBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$nativePieces = $this->native->getStructurePieces("fortress", $x, $z, 160);
		if($nativePieces === []){
			return [];
		}

		$brick = VanillaBlocks::NETHER_BRICKS()->getStateId();
		$fence = VanillaBlocks::NETHER_BRICK_FENCE()->getStateId();
		$stairsNorth = self::state("minecraft:nether_brick_stairs", VanillaBlocks::NETHER_BRICKS(), ["facing" => "north"]);
		$stairsSouth = self::state("minecraft:nether_brick_stairs", VanillaBlocks::NETHER_BRICKS(), ["facing" => "south"]);
		$stairsEast = self::state("minecraft:nether_brick_stairs", VanillaBlocks::NETHER_BRICKS(), ["facing" => "east"]);
		$stairsWest = self::state("minecraft:nether_brick_stairs", VanillaBlocks::NETHER_BRICKS(), ["facing" => "west"]);
		$soulSand = VanillaBlocks::SOUL_SAND()->getStateId();
		$wart = self::state("minecraft:nether_wart", VanillaBlocks::AIR());
		$lava = VanillaBlocks::LAVA()->getStateId();
		$spawner = self::block("minecraft:spawner", VanillaBlocks::NETHER_BRICKS());
		$chest = VanillaBlocks::CHEST();
		$air = Block::EMPTY_STATE_ID;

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

			$type = $p["type"];
			$rot = $p["rotation"] & 3;
			$w = ($rot & 1) === 1 ? $sz : $sx;
			$h = $sy;
			$d = ($rot & 1) === 1 ? $sx : $sz;
			$c = new PieceCanvas($w, $h, $d);

			// Side mapping matching fortress.c turn = +1 (right) / -1 (left)
			$rightX = ($rot === 0 || $rot === 1) ? ($w - 1) : 0;
			$leftX = ($rot === 0 || $rot === 1) ? 0 : ($w - 1);

			switch($type){
				case 0: // FORTRESS_START (19x10x19)
				case 2: // BRIDGE_CROSSING (19x10x19)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Cross-shaped deck at y = 3..4
					$c->fill(7, 3, 0, 11, 4, $d - 1, $brick);
					$c->fill(0, 3, 7, $w - 1, 4, 11, $brick);
					// Parapets and battlements along bridge edges (leaving 3-wide paths open)
					foreach([0, 12] as $start){
						$end = min($d - 1, $start + 6);
						for($lz = $start; $lz <= $end; ++$lz){
							if($lz === 7 || $lz === 11){
								continue;
							}
							$c->set(7, 5, $lz, $brick);
							$c->set(11, 5, $lz, $brick);
							$top = ($lz & 1) === 0 ? $brick : $fence;
							$c->set(7, 6, $lz, $top);
							$c->set(11, 6, $lz, $top);
						}
					}
					foreach([0, 12] as $start){
						$end = min($w - 1, $start + 6);
						for($lx = $start; $lx <= $end; ++$lx){
							if($lx === 7 || $lx === 11){
								continue;
							}
							$c->set($lx, 5, 7, $brick);
							$c->set($lx, 5, 11, $brick);
							$top = ($lx & 1) === 0 ? $brick : $fence;
							$c->set($lx, 6, 7, $top);
							$c->set($lx, 6, 11, $top);
						}
					}
					// 4 central junction corner pillars
					foreach([[7, 7], [11, 7], [7, 11], [11, 11]] as [$px, $pz]){
						$c->fill($px, 5, $pz, $px, 6, $pz, $brick);
					}
					// Support piers ONLY at y = 0..2 (gaps at y = 0 remain unset for clean foundation legs)
					$c->fill(7, 0, 0, 11, 2, 1, $brick);
					$c->fill(7, 0, $d - 2, 11, 2, $d - 1, $brick);
					$c->fill(0, 0, 7, 1, 2, 11, $brick);
					$c->fill($w - 2, 0, 7, $w - 1, 2, 11, $brick);
					$c->fill(7, 0, 7, 8, 2, 8, $brick);
					$c->fill(10, 0, 7, 11, 2, 8, $brick);
					$c->fill(7, 0, 10, 8, 2, 11, $brick);
					$c->fill(10, 0, 10, 11, 2, 11, $brick);
					// Arched corbels beneath deck at y = 2
					foreach([2, 6, 12, 16] as $pos){
						if($pos < $d){
							$c->fill(7, 2, $pos, 11, 2, $pos, $brick);
						}
						if($pos < $w){
							$c->fill($pos, 2, 7, $pos, 2, 11, $brick);
						}
					}
					break;

				case 1: // BRIDGE_STRAIGHT (5x10x19)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 3, 0, $w - 1, 4, $d - 1, $brick);
					$c->fill(0, 5, 0, 0, 5, $d - 1, $brick);
					$c->fill($w - 1, 5, 0, $w - 1, 5, $d - 1, $brick);
					for($lz = 0; $lz < $d; ++$lz){
						$top = ($lz & 1) === 0 ? $brick : $fence;
						$c->set(0, 6, $lz, $top);
						$c->set($w - 1, 6, $lz, $top);
					}
					// 3 arched support piers at y = 0..2
					$c->fill(0, 0, 0, $w - 1, 2, 1, $brick);
					$c->fill(0, 0, 8, $w - 1, 2, min($d - 1, 10), $brick);
					$c->fill(0, 0, max(0, $d - 2), $w - 1, 2, $d - 1, $brick);
					foreach([2, 7, 11, 16] as $az){
						if($az < $d){
							$c->fill(0, 2, $az, $w - 1, 2, $az, $brick);
						}
					}
					break;

				case 3: // BRIDGE_FORTIFIED_CROSSING (7x9x7)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Corner 2x2 legs at y = 0, solid floor at y = 1
					foreach([[0, 0], [$w - 2, 0], [0, $d - 2], [$w - 2, $d - 2]] as [$lx, $lz]){
						$c->fill($lx, 0, $lz, $lx + 1, 0, $lz + 1, $brick);
					}
					$c->fill(0, 1, 0, $w - 1, 1, $d - 1, $brick);
					$c->fillHollow(0, 1, 0, $w - 1, 6, $d - 1, $brick, $air);
					// 3-wide open arches on all 4 sides
					$c->fill(2, 2, 0, 4, 4, 0, $air);
					$c->fill(2, 2, $d - 1, 4, 4, $d - 1, $air);
					$c->fill(0, 2, 2, 0, 4, 4, $air);
					$c->fill($w - 1, 2, 2, $w - 1, 4, 4, $air);
					// Battlements with fence windows at y = 7..8
					for($lx = 0; $lx < $w; ++$lx){
						$c->set($lx, 7, 0, ($lx & 1) === 0 ? $brick : $fence);
						$c->set($lx, 7, $d - 1, ($lx & 1) === 0 ? $brick : $fence);
						if(($lx & 1) === 0){
							$c->set($lx, 8, 0, $brick);
							$c->set($lx, 8, $d - 1, $brick);
						}
					}
					for($lz = 0; $lz < $d; ++$lz){
						$c->set(0, 7, $lz, ($lz & 1) === 0 ? $brick : $fence);
						$c->set($w - 1, 7, $lz, ($lz & 1) === 0 ? $brick : $fence);
						if(($lz & 1) === 0){
							$c->set(0, 8, $lz, $brick);
							$c->set($w - 1, 8, $lz, $brick);
						}
					}
					break;

				case 4: // BRIDGE_STAIRS (7x11x7)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					$c->fillHollow(0, 1, 0, $w - 1, 9, $d - 1, $brick, $air);
					// Open lower entrance at z = 0
					$c->fill(2, 2, 0, 4, 4, 0, $air);
					// Open upper exit at $rightX (y = 8..10)
					$c->fill($rightX, 8, 2, $rightX, min($h - 1, 10), 4, $air);
					// Winding 6-step interior staircase climbing from y = 2 (z = 1) to landing y = 7 ($rightX)
					$goRight = $rightX > 0;
					$c->fill(2, 2, 2, 4, 2, 4, $brick);
					$c->fill(2, 2, 1, 4, 2, 1, $stairsSouth);
					$c->fill(2, 3, 2, 4, 3, 2, $stairsSouth);
					$c->fill(2, 4, 3, 4, 4, 3, $stairsSouth);
					$c->fill(1, 5, 4, 5, 5, 5, $brick);
					$turnStair = $goRight ? $stairsEast : $stairsWest;
					$landX = $goRight ? 4 : 2;
					$stepX = $goRight ? 3 : 3;
					$c->fill($stepX, 6, 2, $stepX, 6, 4, $turnStair);
					$c->fill($goRight ? 4 : 1, 7, 2, $goRight ? 5 : 2, 7, 4, $brick);
					$c->set($landX, 6, 4, $brick);
					// Rooftop battlements on non-exit sides
					for($lx = 0; $lx < $w; ++$lx){
						if(($lx & 1) === 0){
							$c->set($lx, 10, 0, $brick);
							$c->set($lx, 10, $d - 1, $brick);
						}
					}
					$oppX = $rightX === 0 ? ($w - 1) : 0;
					for($lz = 0; $lz < $d; ++$lz){
						if(($lz & 1) === 0){
							$c->set($oppX, 10, $lz, $brick);
						}
					}
					break;

				case 5: // BRIDGE_SPAWNER (7x8x9)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Open-air fenced balcony floor
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					// Side and back balcony fence railings
					$c->fill(0, 2, 0, 0, 2, $d - 1, $fence);
					$c->fill($w - 1, 2, 0, $w - 1, 2, $d - 1, $fence);
					$c->fill(0, 2, $d - 1, $w - 1, 2, $d - 1, $fence);
					// Entrance frame at z = 0
					$c->fill(0, 2, 0, 1, 5, 0, $brick);
					$c->fill(5, 2, 0, 6, 5, 0, $brick);
					$c->fill(1, 5, 0, 5, 5, 0, $brick);
					// Stairs ascending toward elevated spawner platform (z = 2..4)
					$c->fill(2, 2, 2, 4, 2, 2, $stairsSouth);
					$c->fill(2, 2, 3, 4, 2, 4, $brick);
					$c->fill(2, 3, 3, 4, 3, 3, $stairsSouth);
					$c->fill(2, 3, 4, 4, 3, 4, $brick);
					$c->fill(2, 4, 4, 4, 4, 4, $stairsSouth);
					// Elevated spawner platform (x=1..5, y=1..4, z=5..7)
					$c->fill(1, 1, 5, 5, 4, 7, $brick);
					$c->fill(1, 5, 5, 5, 5, 5, $fence);
					$c->fill(1, 5, 7, 5, 5, 7, $fence);
					$c->set(1, 5, 6, $fence);
					$c->set(5, 5, 6, $fence);
					$c->fill(2, 5, 5, 4, 5, 5, $air);
					// Blaze spawner on throne
					$c->setTile(3, 5, 6, $spawner);
					break;

				case 6: // BRIDGE_CORRIDOR_ENTRANCE (13x14x13)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Corner legs at y = 0..2, solid deck at y = 3..4
					foreach([[0, 0], [$w - 2, 0], [0, $d - 2], [$w - 2, $d - 2]] as [$lx, $lz]){
						$c->fill($lx, 0, $lz, $lx + 1, 2, $lz + 1, $brick);
					}
					$c->fill(0, 3, 0, $w - 1, 4, $d - 1, $brick);
					// Outer fortified walls y = 5..12
					$c->fillHollow(0, 4, 0, $w - 1, 12, $d - 1, $brick, $air);
					// Fence windows along walls
					for($i = 2; $i < $w - 2; $i += 2){
						$c->fill($i, 6, 0, $i, 7, 0, $fence);
						$c->fill($i, 6, $d - 1, $i, 7, $d - 1, $fence);
						$c->fill(0, 6, $i, 0, 7, $i, $fence);
						$c->fill($w - 1, 6, $i, $w - 1, 7, $i, $fence);
					}
					// Entrance arch (z=0) and forward corridor arch (z=12)
					$c->fill(5, 5, 0, 7, 8, 0, $air);
					$c->fill(5, 5, $d - 1, 7, 7, $d - 1, $air);
					// Crenellated roof rim at y = 13
					for($i = 0; $i < $w; $i += 2){
						$c->set($i, 13, 0, $brick);
						$c->set($i, 13, $d - 1, $brick);
					}
					for($i = 0; $i < $d; $i += 2){
						$c->set(0, 13, $i, $brick);
						$c->set($w - 1, 13, $i, $brick);
					}
					// Open-center skylight roof at y = 11..12
					$c->fill(4, 11, 4, 8, 12, 8, $air);
					// Central 3x3 lava well with brick rim and 4 interior columns
					$c->fill(4, 5, 4, 8, 5, 8, $brick);
					$c->fill(5, 4, 5, 7, 4, 7, $lava);
					$c->fill(5, 5, 5, 7, 5, 7, $air);
					foreach([[4, 4], [8, 4], [4, 8], [8, 8]] as [$cx, $cz]){
						$c->fill($cx, 5, $cz, $cx, 11, $cz, $brick);
					}
					break;

				case 7: // CORRIDOR_STRAIGHT (5x7x5)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fillHollow(0, 1, 0, $w - 1, 5, $d - 1, $brick, $air);
					$c->fill(0, 0, 0, $w - 1, 0, $d - 1, $brick);
					$c->fill(0, 6, 0, $w - 1, 6, $d - 1, $brick);
					$c->fill(1, 2, 0, 3, 4, 0, $air);
					$c->fill(1, 2, $d - 1, 3, 4, $d - 1, $air);
					$c->set(0, 3, 2, $fence);
					$c->set($w - 1, 3, 2, $fence);
					break;

				case 8: // CORRIDOR_CROSSING (5x7x5)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					$c->fill(0, 5, 0, $w - 1, 6, $d - 1, $brick);
					foreach([[0, 0], [$w - 1, 0], [0, $d - 1], [$w - 1, $d - 1]] as [$cx, $cz]){
						$c->fill($cx, 2, $cz, $cx, 4, $cz, $brick);
					}
					break;

				case 9: // CORRIDOR_TURN_RIGHT (5x7x5)
				case 10: // CORRIDOR_TURN_LEFT (5x7x5)
					$exitX = $type === 9 ? $rightX : $leftX;
					$oppX = $exitX === 0 ? ($w - 1) : 0;
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					$c->fillHollow(0, 1, 0, $w - 1, 5, $d - 1, $brick, $air);
					$c->fill(0, 6, 0, $w - 1, 6, $d - 1, $brick);
					// Entrance z = 0 and turn exit at $exitX
					$c->fill(1, 2, 0, 3, 4, 0, $air);
					$c->fill($exitX, 2, 1, $exitX, 4, 3, $air);
					// Fence windows on solid walls
					$c->set($oppX, 3, 2, $fence);
					$c->set(2, 3, $d - 1, $fence);
					break;

				case 11: // CORRIDOR_STAIRS (5x14x10)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Upper entrance z = 0
					$c->fill(0, 0, 0, $w - 1, 8, 0, $brick);
					$c->fill(1, 9, 0, 3, 11, 0, $air);
					$c->fill(0, 9, 0, 0, 11, 0, $brick);
					$c->fill($w - 1, 9, 0, $w - 1, 11, 0, $brick);
					$c->fill(0, 12, 0, $w - 1, min($h - 1, 13), 0, $brick);
					// 7 descending steps across z = 1..7
					for($s = 0; $s < 7; ++$s){
						$lz = 1 + $s;
						if($lz >= $d){
							break;
						}
						$fy = 7 - $s;
						$c->fill(0, 0, $lz, $w - 1, $fy, $lz, $brick);
						$c->fill(1, $fy + 1, $lz, 3, $fy + 1, $lz, $stairsNorth);
						$c->fill(0, $fy + 1, $lz, 0, $fy + 4, $lz, $brick);
						$c->fill($w - 1, $fy + 1, $lz, $w - 1, $fy + 4, $lz, $brick);
						if(($s & 1) === 1){
							$c->set(0, $fy + 3, $lz, $fence);
							$c->set($w - 1, $fy + 3, $lz, $fence);
						}
						$c->fill(0, $fy + 5, $lz, $w - 1, min($h - 1, $fy + 6), $lz, $brick);
					}
					// Lower landing z = 8..9
					if($d > 8){
						$c->fill(0, 0, 8, $w - 1, 1, $d - 1, $brick);
						$c->fill(0, 2, 8, 0, 4, $d - 1, $brick);
						$c->fill($w - 1, 2, 8, $w - 1, 4, $d - 1, $brick);
						$c->fill(0, 5, 8, $w - 1, 6, $d - 1, $brick);
					}
					break;

				case 12: // CORRIDOR_T_CROSSING (9x7x9)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					$c->fillHollow(0, 1, 0, $w - 1, 5, $d - 1, $brick, $air);
					$c->fill(0, 6, 0, $w - 1, 6, $d - 1, $brick);
					// Entrance z = 0, left exit x = 0, right exit x = 8
					$c->fill(3, 2, 0, 5, 4, 0, $air);
					$c->fill(0, 2, 1, 0, 4, 3, $air);
					$c->fill($w - 1, 2, 1, $w - 1, 4, 3, $air);
					// Gallery fence windows along back wall
					foreach([2, 4, 6] as $wx){
						$c->fill($wx, 3, $d - 1, $wx, 4, $d - 1, $fence);
					}
					$c->fill(2, 2, 4, 2, 4, 4, $brick);
					$c->fill(6, 2, 4, 6, 4, 4, $brick);
					break;

				case 13: // CORRIDOR_NETHER_WART (13x14x13)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					// Corner legs at y = 0..2, lower floor y = 3..4
					foreach([[0, 0], [$w - 2, 0], [0, $d - 2], [$w - 2, $d - 2]] as [$lx, $lz]){
						$c->fill($lx, 0, $lz, $lx + 1, 2, $lz + 1, $brick);
					}
					$c->fill(0, 3, 0, $w - 1, 4, $d - 1, $brick);
					$c->fillHollow(0, 4, 0, $w - 1, 12, $d - 1, $brick, $air);
					// Lower entrance and exit
					$c->fill(5, 5, 0, 7, 7, 0, $air);
					$c->fill(5, 5, $d - 1, 7, 7, $d - 1, $air);
					// Fence windows
					foreach([2, 4, 8, 10] as $i){
						$c->fill(0, 6, $i, 0, 7, $i, $fence);
						$c->fill($w - 1, 6, $i, $w - 1, 7, $i, $fence);
					}
					// Twin nether wart planters bordered by brick at y = 5
					foreach([[2, 3], [9, 10]] as [$px0, $px1]){
						$c->fill($px0 - 1, 5, 3, $px1 + 1, 5, 9, $brick);
						$c->fill($px0, 5, 4, $px1, 5, 8, $soulSand);
						if($wart !== $air){
							$c->fill($px0, 6, 4, $px1, 6, 8, $wart);
						}
					}
					// Upper balcony walkway at y = 11..12 with open center above planters
					$c->fill(1, 11, 9, $w - 2, 11, $d - 2, $brick);
					$c->fill(1, 11, 1, 2, 11, 8, $brick);
					$c->fill($w - 3, 11, 1, $w - 2, 11, 8, $brick);
					// Central staircase ascending from y = 5 (z = 3) to upper balcony y = 11 (z = 9)
					for($s = 0; $s < 7; ++$s){
						$syStep = 5 + $s;
						$szStep = 3 + $s;
						$c->fill(5, 5, $szStep, 7, $syStep - 1, $szStep, $brick);
						$c->fill(5, $syStep, $szStep, 7, $syStep, $szStep, $stairsSouth);
					}
					// Clear upper exit opening at z = 12
					$c->fill(5, 12, $d - 1, 7, min($h - 1, 13), $d - 1, $air);
					break;

				case 14: // FORTRESS_END (5x10x8)
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 2, min($d - 1, 1), $brick);
					for($lx = 0; $lx < $w; ++$lx){
						$len = min($d - 1, 3 + $random->nextBoundedInt(5));
						$c->fill($lx, 3, 0, $lx, 4, $len, $brick);
						if($lx === 0 || $lx === $w - 1){
							$wallLen = max(1, $len - $random->nextBoundedInt(2));
							$c->fill($lx, 5, 0, $lx, 5, $wallLen, $brick);
						}
					}
					break;

				default:
					$c->fill(0, 0, 0, $w - 1, $h - 1, $d - 1, $air);
					$c->fill(0, 0, 0, $w - 1, 1, $d - 1, $brick);
					break;
			}

			$isHighFloor = $type === 0 || $type === 1 || $type === 2 || $type === 6 || $type === 13 || $type === 14;
			$chestY = min($h - 1, $isHighFloor ? 5 : 2);
			foreach($p["chests"] as $ch){
				[$lx, $lz] = PieceCanvas::worldOffsetToLocal($ch["x"] - $bx0, $ch["z"] - $bz0, $w, $d, $rot);
				$lx = $w >= 3 ? max(1, min($w - 2, $lx)) : max(0, min($w - 1, $lx));
				$lz = $d >= 3 ? max(1, min($d - 2, $lz)) : max(0, min($d - 1, $lz));
				$c->setTile($lx, $chestY, $lz, $chest);
			}

			$isBridge = $type >= 1 && $type <= 6;
			$flags = ($isBridge || $type === 0 || $type === 13 || $type === 14) ? PlacedPiece::FOUNDATION : 0;
			$out[] = new PlacedPiece($c->toOrientedTemplate($rot), $bx0, $by0, $bz0, $flags, $flags !== 0 ? $brick : null, $p["chests"]);
		}

		return $out;
	}
}
