<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\VanillaDecorationRandom;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

/** Java 1.21.1 OceanMonumentPieces layout. */
final class MonumentBuilder extends ProceduralStructureBuilder{

	private const WIDTH = 58;
	private const HEIGHT = 23;
	private const DEPTH = 58;

	public function __construct(WorldGenerator $native, private readonly int $worldSeed = 0){
		parent::__construct($native);
	}

	public function build(StructureRequest $request, Random $random) : array{
		$rotation = $random->nextBoundedInt(4); // Direction.Plane.HORIZONTAL: north, east, south, west
		$x = $request->x - 29;
		$z = $request->z - 29;
		if(!self::withinReach($x, $z, self::WIDTH, self::DEPTH, $request->x + 8, $request->z + 8, 48)){
			return [];
		}

		$base = VanillaBlocks::PRISMARINE()->getStateId();
		$light = VanillaBlocks::PRISMARINE_BRICKS()->getStateId();
		$dark = VanillaBlocks::DARK_PRISMARINE()->getStateId();
		$lamp = VanillaBlocks::SEA_LANTERN()->getStateId();
		$water = VanillaBlocks::WATER()->getStateId();
		$gold = VanillaBlocks::GOLD()->getStateId();
		$sponge = VanillaBlocks::SPONGE()->setWet(true)->getStateId();
		$canvas = new PieceCanvas(self::WIDTH, self::HEIGHT, self::DEPTH);
		$foundation = new PieceCanvas(self::WIDTH, 1, self::DEPTH);
		$canvas->fill(0, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, self::DEPTH - 1, Block::EMPTY_STATE_ID);

		// MonumentBuilding.postProcess, in vanilla piece order.
		$this->generateWing($canvas, false, 0, $base, $light, $dark, $lamp);
		$this->generateWing($canvas, true, 33, $base, $light, $dark, $lamp);
		$this->generateEntranceArches($canvas, $light, $dark, $lamp);
		$this->generateEntranceWall($canvas, $base, $light, $dark);
		$this->generateRoofPiece($canvas, $base, $light, $dark, $lamp);
		$this->generateLowerWall($canvas, $base, $light, $dark, $lamp);
		$this->generateMiddleWall($canvas, $base, $light, $dark, $lamp);
		$this->generateUpperWall($canvas, $base, $light, $dark, $lamp);
		$this->generateDefaultFloors($canvas, $foundation, $light);

		$rooms = $this->generateRoomGraph($random);
		$this->generateRoomPieces($canvas, $rooms, $random, $rotation, $x, $z, $base, $light, $dark, $lamp, $water, $gold, $sponge);

		$foundationTemplate = $foundation->toOrientedTemplate($rotation);
		$fillDownColumns = [];
		foreach($foundationTemplate->blocks as $index => $_){
			[$columnX, , $columnZ] = $foundationTemplate->position($index);
			$fillDownColumns[] = [$columnX, $columnZ];
		}

		return [new PlacedPiece(
			$canvas->toOrientedTemplate($rotation),
			$x,
			39,
			$z,
			PlacedPiece::FLOOD,
			foundation: $light,
			fillDownColumns: $fillDownColumns
		)];
	}

	/** generateWing(boolean,int,...) */
	private function generateWing(PieceCanvas $c, bool $right, int $x, int $base, int $light, int $dark, int $lamp) : void{
		$this->box($c, $x, 0, 0, $x + 24, 0, 20, $base);
		$c->fill($x, 1, 0, $x + 24, 10, 20, Block::EMPTY_STATE_ID);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, $x + $i, $i + 1, $i, $x + $i, $i + 1, 20, $light);
			$this->box($c, $x + $i + 7, $i + 5, $i + 7, $x + $i + 7, $i + 5, 20, $light);
			$this->box($c, $x + 17 - $i, $i + 5, $i + 7, $x + 17 - $i, $i + 5, 20, $light);
			$this->box($c, $x + 24 - $i, $i + 1, $i, $x + 24 - $i, $i + 1, 20, $light);
			$this->box($c, $x + $i + 1, $i + 1, $i, $x + 23 - $i, $i + 1, $i, $light);
			$this->box($c, $x + $i + 8, $i + 5, $i + 7, $x + 16 - $i, $i + 5, $i + 7, $light);
		}
		$this->box($c, $x + 4, 4, 4, $x + 6, 4, 20, $base);
		$this->box($c, $x + 7, 4, 4, $x + 17, 4, 6, $base);
		$this->box($c, $x + 18, 4, 4, $x + 20, 4, 20, $base);
		$this->box($c, $x + 11, 8, 11, $x + 13, 8, 20, $base);
		foreach([12, 15, 18] as $z){
			$c->set($x + 12, 9, $z, $light);
		}
		$outer = $right ? $x + 19 : $x + 5;
		$inner = $right ? $x + 5 : $x + 19;
		for($i = 20; $i >= 5; $i -= 3){
			$c->set($outer, 5, $i, $light);
		}
		for($i = 19; $i >= 7; $i -= 3){
			$c->set($inner, 5, $i, $light);
		}
		for($i = 0; $i < 4; ++$i){
			$px = $right ? $x + 24 - (17 - $i * 3) : $x + 17 - $i * 3;
			$c->set($px, 5, 5, $light);
		}
		$c->set($inner, 5, 5, $light);
		$this->box($c, $x + 11, 1, 12, $x + 13, 7, 12, $base);
		$this->box($c, $x + 12, 1, 11, $x + 12, 7, 13, $base);
	}

	/** generateEntranceArchs(...) */
	private function generateEntranceArches(PieceCanvas $c, int $light, int $dark, int $lamp) : void{
		$this->box($c, 25, 0, 0, 32, 8, 20, Block::EMPTY_STATE_ID);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 24, 2, 5 + $i * 4, 24, 4, 5 + $i * 4, $light);
			$this->box($c, 22, 4, 5 + $i * 4, 23, 4, 5 + $i * 4, $light);
			$c->set(25, 5, 5 + $i * 4, $light);
			$c->set(26, 6, 5 + $i * 4, $light);
			$c->set(26, 5, 5 + $i * 4, $lamp);
			$this->box($c, 33, 2, 5 + $i * 4, 33, 4, 5 + $i * 4, $light);
			$this->box($c, 34, 4, 5 + $i * 4, 35, 4, 5 + $i * 4, $light);
			$c->set(32, 5, 5 + $i * 4, $light);
			$c->set(31, 6, 5 + $i * 4, $light);
			$c->set(31, 5, 5 + $i * 4, $lamp);
			$this->box($c, 27, 6, 5 + $i * 4, 30, 6, 5 + $i * 4, $this->baseState());
		}
	}

	/** generateEntranceWall(...) */
	private function generateEntranceWall(PieceCanvas $c, int $base, int $light, int $dark) : void{
		$this->box($c, 15, 0, 21, 42, 0, 21, $base);
		$this->box($c, 26, 1, 21, 31, 3, 21, Block::EMPTY_STATE_ID);
		$this->box($c, 21, 12, 21, 36, 12, 21, $base);
		$this->box($c, 17, 11, 21, 40, 11, 21, $base);
		$this->box($c, 16, 10, 21, 41, 10, 21, $base);
		$this->box($c, 15, 7, 21, 42, 9, 21, $base);
		$this->box($c, 16, 6, 21, 41, 6, 21, $base);
		$this->box($c, 17, 5, 21, 40, 5, 21, $base);
		$this->box($c, 21, 4, 21, 36, 4, 21, $base);
		$this->box($c, 22, 3, 21, 26, 3, 21, $base);
		$this->box($c, 31, 3, 21, 35, 3, 21, $base);
		$this->box($c, 23, 2, 21, 25, 2, 21, $base);
		$this->box($c, 32, 2, 21, 34, 2, 21, $base);
		$this->box($c, 28, 4, 20, 29, 4, 21, $light);
		foreach([[27, 3], [30, 3], [26, 2], [31, 2], [25, 1], [32, 1]] as [$x, $y]){
			$c->set($x, $y, 21, $light);
		}
		for($i = 0; $i < 7; ++$i){
			$c->set(28 - $i, 6 + $i, 21, $dark);
			$c->set(29 + $i, 6 + $i, 21, $dark);
		}
		for($i = 0; $i < 4; ++$i){
			$c->set(28 - $i, 9 + $i, 21, $dark);
			$c->set(29 + $i, 9 + $i, 21, $dark);
		}
		$c->set(28, 12, 21, $dark);
		$c->set(29, 12, 21, $dark);
		for($i = 0; $i < 3; ++$i){
			foreach([22 - $i * 2, 35 + $i * 2] as $x){
				$c->set($x, 8, 21, $dark);
				$c->set($x, 9, 21, $dark);
			}
		}
		$this->box($c, 15, 13, 21, 42, 15, 21, Block::EMPTY_STATE_ID);
		foreach([
			[15, 1, 15, 6], [16, 1, 16, 5], [17, 1, 20, 4], [21, 1, 21, 3],
			[22, 1, 22, 2], [23, 1, 24, 1], [42, 1, 42, 6], [41, 1, 41, 5],
			[37, 1, 40, 4], [36, 1, 36, 3], [33, 1, 34, 1], [35, 1, 35, 2],
		] as [$x0, $y0, $x1, $y1]){
			$this->box($c, $x0, $y0, 21, $x1, $y1, 21, Block::EMPTY_STATE_ID);
		}
	}

	/** generateRoofPiece(...) */
	private function generateRoofPiece(PieceCanvas $c, int $base, int $light, int $dark, int $lamp) : void{
		$this->box($c, 21, 0, 22, 36, 0, 36, $base);
		$this->box($c, 21, 1, 22, 36, 23, 36, Block::EMPTY_STATE_ID);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 21 + $i, 13 + $i, 21 + $i, 36 - $i, 13 + $i, 21 + $i, $light);
			$this->box($c, 21 + $i, 13 + $i, 36 - $i, 36 - $i, 13 + $i, 36 - $i, $light);
			$this->box($c, 21 + $i, 13 + $i, 22 + $i, 21 + $i, 13 + $i, 35 - $i, $light);
			$this->box($c, 36 - $i, 13 + $i, 22 + $i, 36 - $i, 13 + $i, 35 - $i, $light);
		}
		$this->box($c, 25, 16, 25, 32, 16, 32, $base);
		foreach([[25, 25], [32, 25], [25, 32], [32, 32]] as [$x, $z]){
			$this->box($c, $x, 17, $z, $x, 19, $z, $light);
		}
		foreach([
			[26,20,26,$light], [27,21,27,$light], [27,20,27,$lamp],
			[26,20,31,$light], [27,21,30,$light], [27,20,30,$lamp],
			[31,20,31,$light], [30,21,30,$light], [30,20,30,$lamp],
			[31,20,26,$light], [30,21,27,$light], [30,20,27,$lamp],
		] as [$x, $y, $z, $state]){
			$c->set($x, $y, $z, $state);
		}
		$this->box($c, 28, 21, 27, 29, 21, 27, $base);
		$this->box($c, 27, 21, 28, 27, 21, 29, $base);
		$this->box($c, 28, 21, 30, 29, 21, 30, $base);
		$this->box($c, 30, 21, 28, 30, 21, 29, $base);
	}

	/** generateLowerWall(...) */
	private function generateLowerWall(PieceCanvas $c, int $base, int $light, int $dark, int $lamp) : void{
		$this->box($c, 0, 0, 21, 6, 0, 57, $base);
		$this->box($c, 0, 1, 21, 6, 7, 57, Block::EMPTY_STATE_ID);
		$this->box($c, 4, 4, 21, 6, 4, 53, $base);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, $i, $i + 1, 21, $i, $i + 1, 57 - $i, $light);
		}
		for($z = 23; $z < 53; $z += 3){
			$c->set(5, 5, $z, $light);
		}
		$c->set(5, 5, 52, $light);
		$this->box($c, 4, 1, 52, 6, 3, 52, $base);
		$this->box($c, 5, 1, 51, 5, 3, 53, $base);
		$this->box($c, 51, 0, 21, 57, 0, 57, $base);
		$this->box($c, 51, 1, 21, 57, 7, 57, Block::EMPTY_STATE_ID);
		$this->box($c, 51, 4, 21, 53, 4, 53, $base);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 57 - $i, $i + 1, 21, 57 - $i, $i + 1, 57 - $i, $light);
		}
		for($z = 23; $z < 53; $z += 3){
			$c->set(52, 5, $z, $light);
		}
		$c->set(52, 5, 52, $light);
		$this->box($c, 51, 1, 52, 53, 3, 52, $base);
		$this->box($c, 52, 1, 51, 52, 3, 53, $base);
		$this->box($c, 7, 0, 51, 50, 0, 57, $base);
		$this->box($c, 7, 1, 51, 50, 10, 57, Block::EMPTY_STATE_ID);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, $i + 1, $i + 1, 57 - $i, 56 - $i, $i + 1, 57 - $i, $light);
		}
	}

	/** generateMiddleWall(...) */
	private function generateMiddleWall(PieceCanvas $c, int $base, int $light, int $dark, int $lamp) : void{
		$this->box($c, 7, 0, 21, 13, 0, 50, $base);
		$this->box($c, 7, 1, 21, 13, 10, 50, Block::EMPTY_STATE_ID);
		$this->box($c, 11, 8, 21, 13, 8, 53, $base);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, $i + 7, $i + 5, 21, $i + 7, $i + 5, 54, $light);
		}
		for($z = 21; $z <= 45; $z += 3){
			$c->set(12, 9, $z, $light);
		}
		$this->box($c, 44, 0, 21, 50, 0, 50, $base);
		$this->box($c, 44, 1, 21, 50, 10, 50, Block::EMPTY_STATE_ID);
		$this->box($c, 44, 8, 21, 46, 8, 53, $base);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 50 - $i, $i + 5, 21, 50 - $i, $i + 5, 54, $light);
		}
		for($z = 21; $z <= 45; $z += 3){
			$c->set(45, 9, $z, $light);
		}
		$this->box($c, 14, 0, 44, 43, 0, 50, $base);
		$this->box($c, 14, 1, 44, 43, 10, 50, Block::EMPTY_STATE_ID);
		for($x = 12; $x <= 45; $x += 3){
			$c->set($x, 9, 45, $light);
			$c->set($x, 9, 52, $light);
			if(!in_array($x, [12, 18, 24, 33, 39, 45], true)){
				continue;
			}
			foreach([[9,47],[9,50],[10,45],[10,46],[10,51],[10,52],[11,47],[11,50],[12,48],[12,49]] as [$y, $z]){
				$c->set($x, $y, $z, $light);
			}
		}
		for($i = 0; $i < 3; ++$i){
			$this->box($c, 8 + $i, 5 + $i, 54, 49 - $i, 5 + $i, 54, $base);
		}
		$this->box($c, 11, 8, 54, 46, 8, 54, $light);
		$this->box($c, 14, 8, 44, 43, 8, 53, $base);
	}

	/** generateUpperWall(...) */
	private function generateUpperWall(PieceCanvas $c, int $base, int $light, int $dark, int $lamp) : void{
		$this->box($c, 14, 0, 21, 20, 0, 43, $base);
		$this->box($c, 14, 1, 22, 20, 14, 43, Block::EMPTY_STATE_ID);
		$this->box($c, 18, 12, 22, 20, 12, 39, $base);
		$this->box($c, 18, 12, 21, 20, 12, 21, $light);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, $i + 14, $i + 9, 21, $i + 14, $i + 9, 43 - $i, $light);
		}
		for($z = 23; $z <= 39; $z += 3){
			$c->set(19, 13, $z, $light);
		}
		$this->box($c, 37, 0, 21, 43, 0, 43, $base);
		$this->box($c, 37, 1, 22, 43, 14, 43, Block::EMPTY_STATE_ID);
		$this->box($c, 37, 12, 22, 39, 12, 39, $base);
		$this->box($c, 37, 12, 21, 39, 12, 21, $light);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 43 - $i, $i + 9, 21, 43 - $i, $i + 9, 43 - $i, $light);
		}
		for($z = 23; $z <= 39; $z += 3){
			$c->set(38, 13, $z, $light);
		}
		$this->box($c, 21, 0, 37, 36, 0, 43, $base);
		$this->box($c, 21, 1, 37, 36, 14, 43, Block::EMPTY_STATE_ID);
		$this->box($c, 21, 12, 37, 36, 12, 39, $base);
		for($i = 0; $i < 4; ++$i){
			$this->box($c, 15 + $i, $i + 9, 43 - $i, 42 - $i, $i + 9, 43 - $i, $light);
		}
		for($x = 21; $x <= 36; $x += 3){
			$c->set($x, 13, 38, $light);
		}
	}

	/** generateDefaultFloor(...) */
	private function generateDefaultFloors(PieceCanvas $c, PieceCanvas $foundation, int $light) : void{
		for($x = 0; $x < 7; ++$x){
			$z = 0;
			while($z < 7){
				if($z === 0 && $x === 3){
					$z = 6;
				}
				for($dx = 0; $dx < 4; ++$dx){
					for($dz = 0; $dz < 4; ++$dz){
						$c->set($x * 9 + $dx, 0, $z * 9 + $dz, $light);
						$foundation->set($x * 9 + $dx, 0, $z * 9 + $dz, $light);
					}
				}
				$z += $x === 0 || $x === 6 ? 1 : 6;
			}
		}
	}

	/** @return array{rooms: array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}>, order: list<int>, core: int} */
	private function generateRoomGraph(Random $random) : array{
		$rooms = [];
		for($y = 0; $y < 2; ++$y){
			for($z = 0; $z < 4; ++$z){
				for($x = 0; $x < 5; ++$x){
					$id = self::roomIndex($x, $y, $z);
					$rooms[$id] = self::emptyRoom([$x, $y, $z]);
				}
			}
		}
		for($z = 0; $z < 2; ++$z){
			for($x = 1; $x < 4; ++$x){
				$id = self::roomIndex($x, 2, $z);
				$rooms[$id] = self::emptyRoom([$x, 2, $z]);
			}
		}

		$directions = [
			[0, -1, 0], [0, 1, 0], [0, 0, -1], [0, 0, 1], [-1, 0, 0], [1, 0, 0],
		];
		$opposites = [1, 0, 3, 2, 5, 4];
		foreach($rooms as $id => $room){
			[$x, $y, $z] = $room['grid'];
			foreach($directions as $dir => [$dx, $dy, $dz]){
				$nx = $x + $dx;
				$ny = $y + $dy;
				$nz = $z + $dz;
				if($nx < 0 || $nx >= 5 || $ny < 0 || $ny >= 3 || $nz < 0 || $nz >= 5){
					continue;
				}
				$neighbor = self::roomIndex($nx, $ny, $nz);
				if(!isset($rooms[$neighbor])){
					continue;
				}
				// Vanilla reverses north/south when connecting the room-grid z axis.
				$linkDir = $nz === $z ? $dir : $opposites[$dir];
				$this->connectRooms($rooms, $id, $linkDir, $neighbor, $opposites);
			}
		}

		$top = 1003;
		$leftWing = 1001;
		$rightWing = 1002;
		$rooms[$top] = self::emptyRoom(null);
		$rooms[$leftWing] = self::emptyRoom(null);
		$rooms[$rightWing] = self::emptyRoom(null);
		$this->connectRooms($rooms, self::roomIndex(2, 2, 0), 1, $top, $opposites);
		$this->connectRooms($rooms, self::roomIndex(0, 1, 0), 3, $leftWing, $opposites);
		$this->connectRooms($rooms, self::roomIndex(4, 1, 0), 3, $rightWing, $opposites);
		$rooms[$top]['claimed'] = true;
		$rooms[$leftWing]['claimed'] = true;
		$rooms[$rightWing]['claimed'] = true;

		$core = self::roomIndex($random->nextBoundedInt(4), 0, 2);
		$coreEast = $rooms[$core]['neighbors'][5];
		$coreNorth = $rooms[$core]['neighbors'][2];
		$coreEastNorth = $rooms[$coreEast]['neighbors'][2];
		$coreUp = $rooms[$core]['neighbors'][1];
		$rooms[$core]['claimed'] = true;
		foreach([$coreEast, $coreNorth, $coreEastNorth, $coreUp, $rooms[$coreEast]['neighbors'][1], $rooms[$coreNorth]['neighbors'][1], $rooms[$coreEastNorth]['neighbors'][1]] as $id){
			$rooms[$id]['claimed'] = true;
		}
		$source = self::roomIndex(2, 0, 0);
		$rooms[$source]['source'] = true;

		foreach($rooms as $id => $room){
			foreach($room['neighbors'] as $direction => $neighbor){
				$rooms[$id]['open'][$direction] = $neighbor !== null;
			}
		}
		foreach([1001, 1002] as $wingId){
			$rooms[$wingId]['open'] = array_fill(0, 6, false);
		}

		// OceanMonumentPieces shuffles the room array in ascending array-index
		// order. roomIndex is y * 25 + z * 5 + x, so iterating x/z/y here
		// changes the shuffle input and, in turn, the room layout.
		$order = [];
		for($id = 0; $id < 75; ++$id){
			if(isset($rooms[$id])){
				$order[] = $id;
			}
		}
		for($i = count($order); $i > 1; --$i){
			$j = $random->nextBoundedInt($i);
			[$order[$i - 1], $order[$j]] = [$order[$j], $order[$i - 1]];
		}

		$scan = 1;
		foreach($order as $id){
			$closed = 0;
			for($attempt = 0; $closed < 2 && $attempt < 5; ++$attempt){
				$direction = $random->nextBoundedInt(6);
				if(!$rooms[$id]['open'][$direction]){
					continue;
				}
				$neighbor = $rooms[$id]['neighbors'][$direction];
				$opposite = $opposites[$direction];
				$rooms[$id]['open'][$direction] = false;
				$rooms[$neighbor]['open'][$opposite] = false;
				if($this->roomCanReachSource($rooms, $id, $source) && $this->roomCanReachSource($rooms, $neighbor, $source)){
					++$closed;
				}else{
					$rooms[$id]['open'][$direction] = true;
					$rooms[$neighbor]['open'][$opposite] = true;
				}
				++$scan;
			}
		}

		$order[] = $top;
		$order[] = $leftWing;
		$order[] = $rightWing;
		return ['rooms' => $rooms, 'order' => $order, 'core' => $core];
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function roomCanReachSource(array $rooms, int $from, int $source) : bool{
		$pending = [$from];
		$visited = [];
		while($pending !== []){
			$id = array_pop($pending);
			if($id === $source){
				return true;
			}
			if(isset($visited[$id])){
				continue;
			}
			$visited[$id] = true;
			foreach($rooms[$id]['open'] as $direction => $open){
				$neighbor = $rooms[$id]['neighbors'][$direction];
				if($open && $neighbor !== null && !isset($visited[$neighbor])){
					$pending[] = $neighbor;
				}
			}
		}
		return false;
	}

	/** @return array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool} */
	private static function emptyRoom(?array $grid) : array{
		return ['grid' => $grid, 'neighbors' => array_fill(0, 6, null), 'open' => array_fill(0, 6, false), 'claimed' => false, 'source' => false];
	}

	private static function roomIndex(int $x, int $y, int $z) : int{
		return $y * 25 + $z * 5 + $x;
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms
	 * @param list<int> $opposites
	 */
	private function connectRooms(array &$rooms, int $from, int $direction, int $to, array $opposites) : void{
		$rooms[$from]['neighbors'][$direction] = $to;
		$rooms[$to]['neighbors'][$opposites[$direction]] = $from;
	}

	/** @param array{rooms: array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}>, order: list<int>, core: int} $plan */
	private function generateRoomPieces(PieceCanvas $c, array $plan, Random $random, int $rotation, int $pieceX, int $pieceZ, int $base, int $light, int $dark, int $lamp, int $water, int $gold, int $sponge) : void{
		$rooms = &$plan['rooms'];
		$decorationRandoms = [];
		$source = self::roomIndex(2, 0, 0);
		// The Java root translates its room-piece list by b(9, 0, 22).
		$this->renderEntryRoom($c, 25, 0, 22, $rooms[$source]['open'], $light, $base, $lamp);
		$rooms[$source]['claimed'] = true;
		[$coreX, $coreY, $coreZ] = $rooms[$plan['core']]['grid'];
		$coreBx = $coreX * 8 + 9;
		$coreBy = $coreY * 4;
		$coreBz = $coreZ * 8 + 22;
		$this->renderCoreRoom($c, $coreBx, $coreBy, $coreBz, $base, $light, $dark, $lamp, $gold);

		foreach($plan['order'] as $id){
			if($rooms[$id]['grid'] === null || $rooms[$id]['claimed']){
				continue;
			}
			$room = $rooms[$id];
			$type = $this->roomPieceType($rooms, $id);
			[$gx, $gy, $gz] = $room['grid'];
			$bx = $gx * 8 + 9;
			$by = $gy * 4;
			$bz = $gz * 8 + 22;
			switch($type){
				case 'double_xy':
					$this->renderDoubleXYRoom($c, $bx, $by, $bz, $room, $rooms, $base, $light, $dark, $lamp);
					$this->claimRoomGroup($rooms, [$id, $room['neighbors'][5], $room['neighbors'][1], $rooms[$room['neighbors'][5]]['neighbors'][1]]);
					break;
				case 'double_yz':
					$this->renderDoubleYZRoom($c, $bx, $by, $bz, $room, $rooms, $base, $light, $dark, $lamp);
					$this->claimRoomGroup($rooms, [$id, $room['neighbors'][2], $room['neighbors'][1], $rooms[$room['neighbors'][2]]['neighbors'][1]]);
					break;
				case 'double_z':
					$this->renderDoubleZRoom($c, $bx, $by, $bz, $room, $rooms, $base, $light, $dark, $lamp);
					$this->claimRoomGroup($rooms, [$id, $room['neighbors'][2]]);
					break;
				case 'double_x':
					$this->renderDoubleXRoom($c, $bx, $by, $bz, $room, $rooms, $base, $light, $dark, $lamp);
					$this->claimRoomGroup($rooms, [$id, $room['neighbors'][5]]);
					break;
				case 'double_y':
					$this->renderDoubleYRoom($c, $bx, $by, $bz, $room, $rooms, $base, $light, $dark, $lamp);
					$this->claimRoomGroup($rooms, [$id, $room['neighbors'][1]]);
					break;
				case 'simple_top':
					$this->renderSimpleTopRoom($c, $bx, $by, $bz, $room['open'], $base, $light, $dark, $lamp);
					$this->placeSimpleTopSponges($c, $bx, $by, $bz, $rotation, $pieceX, $pieceZ, $decorationRandoms, $light, $sponge);
					break;
				default:
					$design = $random->nextBoundedInt(3);
					$this->renderSimpleRoom($c, $bx, $by, $bz, $room['open'], $design, $base, $light, $dark, $lamp);
					if($design !== 0){
						$addCenter = [];
						foreach($this->pieceChunkKeys($bx, $bz, 8, 8, $rotation, $pieceX, $pieceZ) as $chunkKey){
							$decorationRandoms[$chunkKey] ??= $this->newChunkDecorationRandom($chunkKey);
							$roll = $decorationRandoms[$chunkKey]->nextBoolean();
							if($roll && !$room['open'][0] && !$room['open'][1] && count(array_filter($room['open'])) > 1){
								$addCenter[$chunkKey] = true;
							}
						}
						foreach($addCenter as $chunkKey => $_){
							for($x = 3; $x <= 4; ++$x){
								for($y = 1; $y <= 3; ++$y){
									for($z = 3; $z <= 4; ++$z){
										[$wx, $wz] = self::orientedOffset($bx + $x, $bz + $z, $rotation);
										if(self::chunkKey(($pieceX + $wx) >> 4, ($pieceZ + $wz) >> 4) !== $chunkKey){
											continue;
										}
										$this->relativeBox($c, $bx, $by, $bz, $x, $y, $z, $x, $y, $z, $y === 2 ? $base : $light);
									}
								}
							}
						}
					}
					break;
			}
			$rooms[$id]['claimed'] = true;
		}

		// OceanMonumentWingRoom stores one bit from each nextInt() seed.
		$leftDesign = $random->nextSignedInt() & 1;
		$rightDesign = ($leftDesign + 1) & 1;
		$this->renderWingRoom($c, 1, 1, 1, $leftDesign, $base, $light, $dark, $lamp);
		$this->renderWingRoom($c, 34, 1, 1, $rightDesign, $base, $light, $dark, $lamp);
		$this->renderPenthouse($c, 22, 13, 22, $base, $light, $dark, $lamp);

	}

	/**
	 * SimpleTopRoom's postProcess uses the chunk's WorldgenRandom. The RNG is
	 * shared with preceding room pieces in that chunk, so it is advanced in
	 * piece order rather than cloned from the structure-start RNG.
	 * @param array<string, VanillaDecorationRandom> $randoms
	 */
	private function placeSimpleTopSponges(PieceCanvas $c, int $bx, int $by, int $bz, int $rotation, int $pieceX, int $pieceZ, array &$randoms, int $light, int $sponge) : void{
		foreach($this->pieceChunkKeys($bx, $bz, 8, 8, $rotation, $pieceX, $pieceZ) as $chunkKey){
			$randoms[$chunkKey] ??= $this->newChunkDecorationRandom($chunkKey);
			[$chunkX, $chunkZ] = self::parseChunkKey($chunkKey);
			for($x = 1; $x <= 6; ++$x){
				for($z = 1; $z <= 6; ++$z){
					$place = $randoms[$chunkKey]->nextBoundedInt(3) !== 0;
					$y = $place ? 2 + ($randoms[$chunkKey]->nextBoundedInt(4) === 0 ? 0 : 1) : 0;
					if(!$place){
						continue;
					}
					[$wx, $wz] = self::orientedOffset($bx + $x, $bz + $z, $rotation);
					if((($pieceX + $wx) >> 4) !== $chunkX || (($pieceZ + $wz) >> 4) !== $chunkZ){
						continue;
					}
					$this->relativeBox($c, $bx, $by, $bz, $x, $y, $z, $x, 3, $z, $sponge);
				}
			}
		}
	}

	/** @return list<string> */
	private function pieceChunkKeys(int $bx, int $bz, int $width, int $depth, int $rotation, int $pieceX, int $pieceZ) : array{
		$keys = [];
		for($x = 0; $x < $width; ++$x){
			for($z = 0; $z < $depth; ++$z){
				[$wx, $wz] = self::orientedOffset($bx + $x, $bz + $z, $rotation);
				$keys[self::chunkKey(($pieceX + $wx) >> 4, ($pieceZ + $wz) >> 4)] = true;
			}
		}
		return array_keys($keys);
	}

	/** @return array{int, int} */
	private static function orientedOffset(int $x, int $z, int $rotation) : array{
		return match($rotation & 3){
			0 => [$x, self::DEPTH - 1 - $z],
			1 => [$z, $x],
			2 => [$x, $z],
			default => [self::DEPTH - 1 - $z, $x],
		};
	}

	private static function chunkKey(int $chunkX, int $chunkZ) : string{
		return $chunkX . ':' . $chunkZ;
	}

	/** @return array{int, int} */
	private static function parseChunkKey(string $key) : array{
		[$x, $z] = explode(':', $key, 2);
		return [(int) $x, (int) $z];
	}

	private function newChunkDecorationRandom(string $key) : VanillaDecorationRandom{
		[$chunkX, $chunkZ] = self::parseChunkKey($key);
		// In Java 1.21.1 the monument StructureFeature is feature 6 at
		// Decoration step 4; StructureStart passes this feature-seeded stream
		// through the pieces in their saved order.
		return new VanillaDecorationRandom($this->worldSeed, $chunkX, $chunkZ, 6, 4);
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function roomPieceType(array $rooms, int $id) : string{
		$room = $rooms[$id];
		$east = $room['neighbors'][5];
		$up = $room['neighbors'][1];
		$north = $room['neighbors'][2];
		if($room['open'][5] && !$rooms[$east]['claimed'] && $room['open'][1] && !$rooms[$up]['claimed']
			&& $rooms[$east]['open'][1] && !$rooms[$rooms[$east]['neighbors'][1]]['claimed']){
			return 'double_xy';
		}
		if($room['open'][2] && !$rooms[$north]['claimed'] && $room['open'][1] && !$rooms[$up]['claimed']
			&& $rooms[$north]['open'][1] && !$rooms[$rooms[$north]['neighbors'][1]]['claimed']){
			return 'double_yz';
		}
		if($room['open'][2] && !$rooms[$north]['claimed']){
			return 'double_z';
		}
		if($room['open'][5] && !$rooms[$east]['claimed']){
			return 'double_x';
		}
		if($room['open'][1] && !$rooms[$up]['claimed']){
			return 'double_y';
		}
		if(!$room['open'][4] && !$room['open'][5] && !$room['open'][2] && !$room['open'][3] && !$room['open'][1]){
			return 'simple_top';
		}
		return 'simple';
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms
	 * @param list<int|null> $ids
	 */
	private function claimRoomGroup(array &$rooms, array $ids) : void{
		foreach($ids as $id){
			if($id !== null){
				$rooms[$id]['claimed'] = true;
			}
		}
	}

	/** @param array<int, bool> $open */
	private function renderEntryRoom(PieceCanvas $c, int $bx, int $by, int $bz, array $open, int $light, int $base, int $lamp) : void{
		foreach([
			[0,3,0,2,3,7], [5,3,0,7,3,7], [0,2,0,1,2,7], [6,2,0,7,2,7],
			[0,1,0,0,1,7], [7,1,0,7,1,7], [0,1,7,7,3,7],
			[1,1,0,2,3,0], [5,1,0,6,3,0],
		] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
		if($open[2]){
			$this->relativeBox($c,$bx,$by,$bz,3,1,7,4,2,7,Block::EMPTY_STATE_ID);
		}
		if($open[4]){
			$this->relativeBox($c,$bx,$by,$bz,0,1,3,1,2,4,Block::EMPTY_STATE_ID);
		}
		if($open[5]){
			$this->relativeBox($c,$bx,$by,$bz,6,1,3,7,2,4,Block::EMPTY_STATE_ID);
		}
	}

	private function renderCoreRoom(PieceCanvas $c, int $bx, int $by, int $bz, int $base, int $light, int $dark, int $lamp, int $gold) : void{
		$this->relativeWaterBox($c,$bx,$by,$bz,1,8,0,14,8,14,$base);
		foreach([[0,7,0,0,7,15],[15,7,0,15,7,15],[1,7,0,15,7,0],[1,7,15,14,7,15]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
		for($y=1;$y<=6;++$y){
			$edge = in_array($y,[2,6],true) ? $base : $light;
			foreach([0,15] as $x){
				foreach([[0,1],[6,9],[14,15]] as [$z0,$z1]){
					$this->relativeBox($c,$bx,$by,$bz,$x,$y,$z0,$x,$y,$z1,$edge);
				}
			}
			$this->relativeBox($c,$bx,$by,$bz,1,$y,0,1,$y,0,$edge);
			$this->relativeBox($c,$bx,$by,$bz,6,$y,0,9,$y,0,$edge);
			$this->relativeBox($c,$bx,$by,$bz,14,$y,0,14,$y,0,$edge);
			$this->relativeBox($c,$bx,$by,$bz,1,$y,15,14,$y,15,$edge);
		}
		$this->relativeBox($c,$bx,$by,$bz,6,3,6,9,6,9,$dark);
		$this->relativeBox($c,$bx,$by,$bz,7,4,7,8,5,8,$gold);
		for($y=3;$y<=6;$y+=3){
			foreach([6,9] as $z){
				foreach([6,9] as $x){
					$c->set($bx+$x,$by+$y,$bz+$z,$lamp);
				}
			}
		}
		foreach([[5,1,6,5,2,6],[5,1,9,5,2,9],[10,1,6,10,2,6],[10,1,9,10,2,9],
			[6,1,5,6,2,5],[9,1,5,9,2,5],[6,1,10,6,2,10],[9,1,10,9,2,10],
			[5,2,5,5,6,5],[5,2,10,5,6,10],[10,2,5,10,6,5],[10,2,10,10,6,10],
			[5,7,1,5,7,6],[10,7,1,10,7,6],[5,7,9,5,7,14],[10,7,9,10,7,14],
			[1,7,5,6,7,5],[1,7,10,6,7,10],[9,7,5,14,7,5],[9,7,10,14,7,10],
			[2,1,2,2,1,3],[3,1,2,3,1,2],[13,1,2,13,1,3],[12,1,2,12,1,2],
			[2,1,12,2,1,13],[3,1,13,3,1,13],[13,1,12,13,1,13],[12,1,13,12,1,13]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
	}

	private function relativeBox(PieceCanvas $c,int $bx,int $by,int $bz,int $x0,int $y0,int $z0,int $x1,int $y1,int $z1,int $state) : void{
		$minX = min($bx + $x0, $bx + $x1);
		$maxX = max($bx + $x0, $bx + $x1);
		$minY = min($by + $y0, $by + $y1);
		$maxY = max($by + $y0, $by + $y1);
		$minZ = min($bz + $z0, $bz + $z1);
		$maxZ = max($bz + $z0, $bz + $z1);
		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					if(!$c->inBounds($x, $y, $z)){
						continue;
					}
					$c->set($x, $y, $z, $state);
				}
			}
		}
	}

	/** Java's single-state generateBox overload only replaces water. */
	private function relativeWaterBox(PieceCanvas $c,int $bx,int $by,int $bz,int $x0,int $y0,int $z0,int $x1,int $y1,int $z1,int $state) : void{
		$minX = min($bx + $x0, $bx + $x1);
		$maxX = max($bx + $x0, $bx + $x1);
		$minY = min($by + $y0, $by + $y1);
		$maxY = max($by + $y0, $by + $y1);
		$minZ = min($bz + $z0, $bz + $z1);
		$maxZ = max($bz + $z0, $bz + $z1);
		$water = VanillaBlocks::WATER()->getStateId();
		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					if(!$c->inBounds($x, $y, $z)){
						continue;
					}
					$current = $c->get($x, $y, $z);
					if($current !== null && $current !== Block::EMPTY_STATE_ID && $current !== $water){
						continue;
					}
					$c->set($x, $y, $z, $state);
				}
			}
		}
	}

	/** @param array<int, bool> $open */
	private function renderSimpleRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $open,int $design,int $base,int $light,int $dark,int $lamp) : void{
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$open[0],$base,$light);
		}
		if(!$open[1]){
			$this->relativeWaterBox($c,$bx,$by,$bz,1,4,1,6,4,6,$base);
		}
		if($design === 0){
			foreach([[0,1,0,2,1,2],[0,3,0,2,3,2],[5,1,0,7,1,2],[5,3,0,7,3,2],
				[0,2,0,0,2,2],[1,2,0,2,2,0],[7,2,0,7,2,2],[5,2,0,6,2,0],
				[0,1,5,2,1,7],[0,3,5,2,3,7],[0,2,5,0,2,7],[1,2,7,2,2,7],
				[5,1,5,7,1,7],[5,3,5,7,3,7],[7,2,5,7,2,7],[5,2,7,6,2,7]] as $b){
				[$x0,$y0,$z0,$x1,$y1,$z1] = $b;
				$state = ($y0 === 2 && $y1 === 2) ? $base : $light;
				$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$state);
			}
			foreach([[1,2,1],[6,2,1],[1,2,6],[6,2,6]] as [$x,$y,$z]){
				$c->set($bx+$x,$by+$y,$bz+$z,$lamp);
			}
			foreach([
				[3, [3, 4, 0, 0]], [2, [3, 4, 7, 7]],
				[4, [0, 0, 3, 4]], [5, [7, 7, 3, 4]],
			] as [$direction, [$x0, $x1, $z0, $z1]]){
				if($open[$direction]){
					$this->relativeBox($c, $bx, $by, $bz, $x0, 3, $z0, $x1, 3, $z1, $light);
				}
			}
			$this->simpleDoor($c,$bx,$by,$bz,3,$open[3],$base,$light);
			$this->simpleDoor($c,$bx,$by,$bz,2,$open[2],$base,$light);
			$this->simpleDoor($c,$bx,$by,$bz,4,$open[4],$base,$light);
			$this->simpleDoor($c,$bx,$by,$bz,5,$open[5],$base,$light);
		}elseif($design === 1){
			foreach([[2,1,2,2,3,2],[2,1,5,2,3,5],[5,1,5,5,3,5],[5,1,2,5,3,2],
				[0,1,0,1,3,0],[0,1,1,0,3,1],[0,1,7,1,3,7],[0,1,6,0,3,6],
				[6,1,7,7,3,7],[7,1,6,7,3,6],[6,1,0,7,3,0],[7,1,1,7,3,1]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
				$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
			}
			foreach([[1,2,0],[0,2,1],[1,2,7],[0,2,6],[6,2,7],[7,2,6],[6,2,0],[7,2,1]] as [$x,$y,$z]){
				$c->set($bx+$x,$by+$y,$bz+$z,$base);
			}
			foreach([[2,2,2],[2,2,5],[5,2,5],[5,2,2]] as [$x,$y,$z]){
				$c->set($bx+$x,$by+$y,$bz+$z,$lamp);
			}
			foreach([3,2,4,5] as $direction){
				if(!$open[$direction]){
					[$x0,$z0,$x1,$z1] = match($direction){
						3 => [1,0,6,0], 2 => [1,7,6,7], 4 => [0,1,0,6], default => [7,1,7,6],
					};
					$this->relativeBox($c,$bx,$by,$bz,$x0,3,$z0,$x1,3,$z1,$light);
					$this->relativeBox($c,$bx,$by,$bz,$x0,2,$z0,$x1,2,$z1,$base);
					$this->relativeBox($c,$bx,$by,$bz,$x0,1,$z0,$x1,1,$z1,$light);
				}
			}
		}else{
			foreach([0,7] as $x){
				$this->relativeBox($c,$bx,$by,$bz,$x,1,0,$x,1,7,$light);
				$this->relativeBox($c,$bx,$by,$bz,$x,3,0,$x,3,7,$light);
				$this->relativeBox($c,$bx,$by,$bz,$x,2,0,$x,2,7,$dark);
			}
			foreach([0,7] as $z){
				$this->relativeBox($c,$bx,$by,$bz,1,1,$z,6,1,$z,$light);
				$this->relativeBox($c,$bx,$by,$bz,1,3,$z,6,3,$z,$light);
				$this->relativeBox($c,$bx,$by,$bz,1,2,$z,6,2,$z,$dark);
			}
			foreach([[0,1,3,0,2,4],[7,1,3,7,2,4],[3,1,0,4,2,0],[3,1,7,4,2,7]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
				$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$dark);
			}
			$this->openSimpleDoor($c,$bx,$by,$bz,3,$open[3]);
			$this->openSimpleDoor($c,$bx,$by,$bz,2,$open[2]);
			$this->openSimpleDoor($c,$bx,$by,$bz,4,$open[4]);
			$this->openSimpleDoor($c,$bx,$by,$bz,5,$open[5]);
		}
	}

	private function simpleDoor(PieceCanvas $c,int $bx,int $by,int $bz,int $direction,bool $open,int $base,int $light) : void{
		if($open){
			$this->openSimpleDoor($c,$bx,$by,$bz,$direction,true);
			return;
		}
		switch($direction){
			case 3:
				$this->relativeBox($c,$bx,$by,$bz,3,1,0,4,1,1,$light);
				$this->relativeBox($c,$bx,$by,$bz,3,2,0,4,2,0,$base);
				$this->relativeBox($c,$bx,$by,$bz,3,3,0,4,3,1,$light);
				break;
			case 2:
				$this->relativeBox($c,$bx,$by,$bz,3,1,6,4,1,7,$light);
				$this->relativeBox($c,$bx,$by,$bz,3,2,7,4,2,7,$base);
				$this->relativeBox($c,$bx,$by,$bz,3,3,6,4,3,7,$light);
				break;
			case 4:
				$this->relativeBox($c,$bx,$by,$bz,0,1,3,1,1,4,$light);
				$this->relativeBox($c,$bx,$by,$bz,0,2,3,0,2,4,$base);
				$this->relativeBox($c,$bx,$by,$bz,0,3,3,1,3,4,$light);
				break;
			default:
				$this->relativeBox($c,$bx,$by,$bz,6,1,3,7,1,4,$light);
				$this->relativeBox($c,$bx,$by,$bz,7,2,3,7,2,4,$base);
				$this->relativeBox($c,$bx,$by,$bz,6,3,3,7,3,4,$light);
		}
	}

	private function openSimpleDoor(PieceCanvas $c,int $bx,int $by,int $bz,int $direction,bool $open) : void{
		if(!$open){
			return;
		}
		match($direction){
			3 => $this->relativeBox($c,$bx,$by,$bz,3,1,0,4,2,0,Block::EMPTY_STATE_ID),
			2 => $this->relativeBox($c,$bx,$by,$bz,3,1,7,4,2,7,Block::EMPTY_STATE_ID),
			4 => $this->relativeBox($c,$bx,$by,$bz,0,1,3,0,2,4,Block::EMPTY_STATE_ID),
			5 => $this->relativeBox($c,$bx,$by,$bz,7,1,3,7,2,4,Block::EMPTY_STATE_ID),
		};
	}

	private function renderDefaultFloor(PieceCanvas $c,int $bx,int $by,int $bz,bool $hasOpening,int $base,int $light) : void{
		if(!$hasOpening){
			$this->relativeBox($c,$bx,$by,$bz,0,0,0,7,0,7,$base);
			return;
		}
		foreach([[0,0,0,2,0,7],[5,0,0,7,0,7],[3,0,0,4,0,2],[3,0,5,4,0,7]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$base);
		}
		foreach([[3,0,2,4,0,2],[3,0,5,4,0,5],[2,0,3,2,0,4],[5,0,3,5,0,4]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
	}

	/** @param array<int, bool> $open */
	private function renderSimpleTopRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $open,int $base,int $light,int $dark,int $lamp) : void{
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$open[0],$base,$light);
		}
		if(!$open[1]){
			$this->relativeWaterBox($c,$bx,$by,$bz,1,4,1,6,4,6,$base);
		}
		// Vanilla chooses these wet sponge positions from the post-process chunk RNG.
		// The room frame itself is fixed; Placement-time random decoration is added below.
		foreach([0,7] as $x){
			$this->relativeBox($c,$bx,$by,$bz,$x,1,0,$x,1,7,$light);
			$this->relativeBox($c,$bx,$by,$bz,$x,3,0,$x,3,7,$light);
			$this->relativeBox($c,$bx,$by,$bz,$x,2,0,$x,2,7,$dark);
		}
		foreach([0,7] as $z){
			$this->relativeBox($c,$bx,$by,$bz,1,1,$z,6,1,$z,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,3,$z,6,3,$z,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,2,$z,6,2,$z,$dark);
		}
		foreach([[0,1,3,0,2,4],[7,1,3,7,2,4],[3,1,0,4,2,0],[3,1,7,4,2,7]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$dark);
		}
		$this->openSimpleDoor($c,$bx,$by,$bz,3,$open[3]);
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function renderDoubleYRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $room,array $rooms,int $base,int $light,int $dark,int $lamp) : void{
		$up = $rooms[$room['neighbors'][1]];
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$room['open'][0],$base,$light);
		}
		if($up['neighbors'][1] === null){
			$this->relativeWaterBox($c,$bx,$by,$bz,1,8,1,6,8,6,$base);
		}
		foreach([
			[0,4,0,0,4,7],[7,4,0,7,4,7],[1,4,0,6,4,0],[1,4,7,6,4,7],
			[2,4,1,2,4,2],[1,4,2,1,4,2],[5,4,1,5,4,2],[6,4,2,6,4,2],
			[2,4,5,2,4,6],[1,4,5,1,4,5],[5,4,5,5,4,6],[6,4,5,6,4,5],
		] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
		$sideRooms = [$room, $up];
		foreach([1,5] as $roomIndex){
			$sideRoom = $sideRooms[$roomIndex === 1 ? 0 : 1];
			$y = $roomIndex;
			foreach([0,7] as $z){
				$northSide = $z === 0;
				$open = $sideRoom['open'][$northSide ? 3 : 2];
				if($open){
					$this->relativeBox($c,$bx,$by,$bz,2,$y,$z,2,$y+2,$z,$light);
					$this->relativeBox($c,$bx,$by,$bz,5,$y,$z,5,$y+2,$z,$light);
					$this->relativeBox($c,$bx,$by,$bz,3,$y+2,$z,4,$y+2,$z,$light);
				}else{
					$this->relativeBox($c,$bx,$by,$bz,0,$y,$z,7,$y+2,$z,$light);
					$this->relativeBox($c,$bx,$by,$bz,0,$y+1,$z,7,$y+1,$z,$base);
				}
			}
			foreach([0,7] as $x){
				$open = $sideRoom['open'][$x === 0 ? 4 : 5];
				if($open){
					$this->relativeBox($c,$bx,$by,$bz,$x,$y,2,$x,$y+2,2,$light);
					$this->relativeBox($c,$bx,$by,$bz,$x,$y,5,$x,$y+2,5,$light);
					$this->relativeBox($c,$bx,$by,$bz,$x,$y+2,3,$x,$y+2,4,$light);
				}else{
					$this->relativeBox($c,$bx,$by,$bz,$x,$y,0,$x,$y+2,7,$light);
					$this->relativeBox($c,$bx,$by,$bz,$x,$y+1,0,$x,$y+1,7,$base);
				}
			}
		}
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function renderDoubleZRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $room,array $rooms,int $base,int $light,int $dark,int $lamp) : void{
		$north = $rooms[$room['neighbors'][2]];
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$room['open'][0],$base,$light);
			$this->renderDefaultFloor($c,$bx,$by,$bz+8,$north['open'][0],$base,$light);
		}
		if($room['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,4,1,6,4,7,$base);
		if($north['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,4,8,6,4,14,$base);
		foreach([[0,3,0,0,3,15],[7,3,0,7,3,15],[1,3,0,7,3,0],[1,3,15,6,3,15],
			[0,2,0,0,2,15],[7,2,0,7,2,15],[1,2,0,7,2,0],[1,2,15,6,2,15],
			[0,1,0,0,1,15],[7,1,0,7,1,15],[1,1,0,7,1,0],[1,1,15,6,1,15],
			[1,1,1,1,1,2],[6,1,1,6,1,2],[1,3,1,1,3,2],[6,3,1,6,3,2],
			[1,1,13,1,1,14],[6,1,13,6,1,14],[1,3,13,1,3,14],[6,3,13,6,3,14]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$y0===2?$base:$light);
		}
		foreach([[2,1,6,2,3,6],[5,1,6,5,3,6],[2,1,9,2,3,9],[5,1,9,5,3,9],
			[3,2,6,4,2,6],[3,2,9,4,2,9],[2,2,7,2,2,8],[5,2,7,5,2,8]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
		foreach([[2,2,5],[5,2,5],[2,2,10],[5,2,10]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$lamp);
		foreach([[2,3,5],[5,3,5],[2,3,10],[5,3,10]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$light);
		if($room['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,1,0,4,2,0,Block::EMPTY_STATE_ID);
		if($room['open'][5]) $this->relativeBox($c,$bx,$by,$bz,7,1,3,7,2,4,Block::EMPTY_STATE_ID);
		if($room['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,3,0,2,4,Block::EMPTY_STATE_ID);
		if($north['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,1,15,4,2,15,Block::EMPTY_STATE_ID);
		if($north['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,11,0,2,12,Block::EMPTY_STATE_ID);
		if($north['open'][5]) $this->relativeBox($c,$bx,$by,$bz,7,1,11,7,2,12,Block::EMPTY_STATE_ID);
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function renderDoubleYZRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $room,array $rooms,int $base,int $light,int $dark,int $lamp) : void{
		$north = $rooms[$room['neighbors'][2]];
		$up = $rooms[$room['neighbors'][1]];
		$northUp = $rooms[$north['neighbors'][1]];
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$room['open'][0],$base,$light);
			$this->renderDefaultFloor($c,$bx,$by,$bz+8,$north['open'][0],$base,$light);
		}
		if($up['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,8,1,6,8,7,$base);
		if($northUp['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,8,8,6,8,14,$base);
		for($y=1;$y<=7;++$y){
			$state = in_array($y,[2,6],true) ? $base : $light;
			$this->relativeBox($c,$bx,$by,$bz,0,$y,0,0,$y,15,$state);
			$this->relativeBox($c,$bx,$by,$bz,7,$y,0,7,$y,15,$state);
			$this->relativeBox($c,$bx,$by,$bz,1,$y,0,6,$y,0,$state);
			$this->relativeBox($c,$bx,$by,$bz,1,$y,15,6,$y,15,$state);
		}
		for($y=1;$y<=7;++$y){
			$state = in_array($y,[2,6],true) ? $lamp : $dark;
			$this->relativeBox($c,$bx,$by,$bz,3,$y,7,4,$y,8,$state);
		}
		if($room['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,1,0,4,2,0,Block::EMPTY_STATE_ID);
		if($room['open'][5]) $this->relativeBox($c,$bx,$by,$bz,7,1,3,7,2,4,Block::EMPTY_STATE_ID);
		if($room['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,3,0,2,4,Block::EMPTY_STATE_ID);
		if($north['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,1,15,4,2,15,Block::EMPTY_STATE_ID);
		if($north['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,11,0,2,12,Block::EMPTY_STATE_ID);
		if($north['open'][5]) $this->relativeBox($c,$bx,$by,$bz,7,1,11,7,2,12,Block::EMPTY_STATE_ID);
		if($up['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,5,0,4,6,0,Block::EMPTY_STATE_ID);
		if($up['open'][5]){
			$this->relativeBox($c,$bx,$by,$bz,7,5,3,7,6,4,Block::EMPTY_STATE_ID);
			$this->relativeBox($c,$bx,$by,$bz,5,4,2,6,4,5,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,1,2,6,3,2,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,1,5,6,3,5,$light);
		}
		if($up['open'][4]){
			$this->relativeBox($c,$bx,$by,$bz,0,5,3,0,6,4,Block::EMPTY_STATE_ID);
			$this->relativeBox($c,$bx,$by,$bz,1,4,2,2,4,5,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,1,2,1,3,2,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,1,5,1,3,5,$light);
		}
		if($northUp['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,5,15,4,6,15,Block::EMPTY_STATE_ID);
		if($northUp['open'][4]){
			$this->relativeBox($c,$bx,$by,$bz,0,5,11,0,6,12,Block::EMPTY_STATE_ID);
			$this->relativeBox($c,$bx,$by,$bz,1,4,10,2,4,13,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,1,10,1,3,10,$light);
			$this->relativeBox($c,$bx,$by,$bz,1,1,13,1,3,13,$light);
		}
		if($northUp['open'][5]){
			$this->relativeBox($c,$bx,$by,$bz,7,5,11,7,6,12,Block::EMPTY_STATE_ID);
			$this->relativeBox($c,$bx,$by,$bz,5,4,10,6,4,13,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,1,10,6,3,10,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,1,13,6,3,13,$light);
		}
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function renderDoubleXYRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $room,array $rooms,int $base,int $light,int $dark,int $lamp) : void{
		$east = $rooms[$room['neighbors'][5]];
		$up = $rooms[$room['neighbors'][1]];
		$eastUp = $rooms[$east['neighbors'][1]];
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$room['open'][0],$base,$light);
			$this->renderDefaultFloor($c,$bx+8,$by,$bz,$east['open'][0],$base,$light);
		}
		if($up['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,8,1,7,8,6,$base);
		if($eastUp['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,8,8,1,14,8,6,$base);
		for($y=1;$y<=7;++$y){
			$state = in_array($y,[2,6],true) ? $base : $light;
			$this->relativeBox($c,$bx,$by,$bz,0,$y,0,0,$y,7,$state);
			$this->relativeBox($c,$bx,$by,$bz,15,$y,0,15,$y,7,$state);
			$this->relativeBox($c,$bx,$by,$bz,1,$y,0,15,$y,0,$state);
			$this->relativeBox($c,$bx,$by,$bz,1,$y,7,14,$y,7,$state);
		}
		$this->relativeBox($c,$bx,$by,$bz,2,1,3,2,7,4,$light);
		$this->relativeBox($c,$bx,$by,$bz,3,1,2,4,7,2,$light);
		$this->relativeBox($c,$bx,$by,$bz,3,1,5,4,7,5,$light);
		$this->relativeBox($c,$bx,$by,$bz,13,1,3,13,7,4,$light);
		$this->relativeBox($c,$bx,$by,$bz,11,1,2,12,7,2,$light);
		$this->relativeBox($c,$bx,$by,$bz,11,1,5,12,7,5,$light);
		$this->relativeBox($c,$bx,$by,$bz,5,1,3,5,3,4,$light);
		$this->relativeBox($c,$bx,$by,$bz,10,1,3,10,3,4,$light);
		$this->relativeBox($c,$bx,$by,$bz,5,7,2,10,7,5,$light);
		foreach([[5,5,2,5,7,2],[10,5,2,10,7,2],[5,5,5,5,7,5],[10,5,5,10,7,5]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$light);
		}
		foreach([[6,6,2],[9,6,2],[6,6,5],[9,6,5]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$light);
		$this->relativeBox($c,$bx,$by,$bz,5,4,3,6,4,4,$light);
		$this->relativeBox($c,$bx,$by,$bz,9,4,3,10,4,4,$light);
		foreach([[5,4,2],[5,4,5],[10,4,2],[10,4,5]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$lamp);
		if($room['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,1,0,4,2,0,Block::EMPTY_STATE_ID);
		if($room['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,1,7,4,2,7,Block::EMPTY_STATE_ID);
		if($room['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,3,0,2,4,Block::EMPTY_STATE_ID);
		if($east['open'][3]) $this->relativeBox($c,$bx,$by,$bz,11,1,0,12,2,0,Block::EMPTY_STATE_ID);
		if($east['open'][2]) $this->relativeBox($c,$bx,$by,$bz,11,1,7,12,2,7,Block::EMPTY_STATE_ID);
		if($east['open'][5]) $this->relativeBox($c,$bx,$by,$bz,15,1,3,15,2,4,Block::EMPTY_STATE_ID);
		if($up['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,5,0,4,6,0,Block::EMPTY_STATE_ID);
		if($up['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,5,7,4,6,7,Block::EMPTY_STATE_ID);
		if($up['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,5,3,0,6,4,Block::EMPTY_STATE_ID);
		if($eastUp['open'][3]) $this->relativeBox($c,$bx,$by,$bz,11,5,0,12,6,0,Block::EMPTY_STATE_ID);
		if($eastUp['open'][2]) $this->relativeBox($c,$bx,$by,$bz,11,5,7,12,6,7,Block::EMPTY_STATE_ID);
		if($eastUp['open'][5]) $this->relativeBox($c,$bx,$by,$bz,15,5,3,15,6,4,Block::EMPTY_STATE_ID);
	}

	/** @param array<int, array{grid: array{int, int, int}|null, neighbors: array<int, int|null>, open: array<int, bool>, claimed: bool, source: bool}> $rooms */
	private function renderDoubleXRoom(PieceCanvas $c,int $bx,int $by,int $bz,array $room,array $rooms,int $base,int $light,int $dark,int $lamp) : void{
		$east = $rooms[$room['neighbors'][5]];
		if($by > 0){
			$this->renderDefaultFloor($c,$bx,$by,$bz,$room['open'][0],$base,$light);
			$this->renderDefaultFloor($c,$bx+8,$by,$bz,$east['open'][0],$base,$light);
		}
		if($room['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,1,4,1,7,4,6,$base);
		if($east['neighbors'][1] === null) $this->relativeWaterBox($c,$bx,$by,$bz,8,4,1,14,4,6,$base);
		foreach([[0,3,0,0,3,7],[15,3,0,15,3,7],[1,3,0,15,3,0],[1,3,7,14,3,7],
			[0,2,0,0,2,7],[15,2,0,15,2,7],[1,2,0,15,2,0],[1,2,7,14,2,7],
			[0,1,0,0,1,7],[15,1,0,15,1,7],[1,1,0,15,1,0],[1,1,7,14,1,7],
			[5,1,0,10,1,4],[6,2,0,9,2,3],[5,3,0,10,3,4]] as [$x0,$y0,$z0,$x1,$y1,$z1]){
			$this->relativeBox($c,$bx,$by,$bz,$x0,$y0,$z0,$x1,$y1,$z1,$y0 === 2 ? $base : $light);
		}
		foreach([[6,2,3],[9,2,3]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$lamp);
		if($room['open'][3]) $this->relativeBox($c,$bx,$by,$bz,3,1,0,4,2,0,Block::EMPTY_STATE_ID);
		if($room['open'][2]) $this->relativeBox($c,$bx,$by,$bz,3,1,7,4,2,7,Block::EMPTY_STATE_ID);
		if($room['open'][4]) $this->relativeBox($c,$bx,$by,$bz,0,1,3,0,2,4,Block::EMPTY_STATE_ID);
		if($east['open'][3]) $this->relativeBox($c,$bx,$by,$bz,11,1,0,12,2,0,Block::EMPTY_STATE_ID);
		if($east['open'][2]) $this->relativeBox($c,$bx,$by,$bz,11,1,7,12,2,7,Block::EMPTY_STATE_ID);
		if($east['open'][5]) $this->relativeBox($c,$bx,$by,$bz,15,1,3,15,2,4,Block::EMPTY_STATE_ID);
	}

	private function renderWingRoom(PieceCanvas $c,int $bx,int $by,int $bz,int $design,int $base,int $light,int $dark,int $lamp) : void{
		if($design === 0){
			for($i=0;$i<4;++$i){
				$this->relativeBox($c,$bx,$by,$bz,10-$i,3-$i,20-$i,12+$i,3-$i,20,$light);
			}
			$this->relativeBox($c,$bx,$by,$bz,7,0,6,15,0,16,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,0,6,6,3,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,16,0,6,16,3,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,7,1,7,7,1,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,15,1,7,15,1,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,7,1,6,9,3,6,$light);
			$this->relativeBox($c,$bx,$by,$bz,13,1,6,15,3,6,$light);
			$this->relativeBox($c,$bx,$by,$bz,8,1,7,9,1,7,$light);
			$this->relativeBox($c,$bx,$by,$bz,13,1,7,14,1,7,$light);
			$this->relativeBox($c,$bx,$by,$bz,9,0,5,13,0,5,$light);
			$this->relativeBox($c,$bx,$by,$bz,10,0,7,12,0,7,$dark);
			$this->relativeBox($c,$bx,$by,$bz,8,0,10,8,0,12,$dark);
			$this->relativeBox($c,$bx,$by,$bz,14,0,10,14,0,12,$dark);
			for($z=18;$z>=7;$z-=3){
				$c->set($bx+6,$by+3,$bz+$z,$lamp);
				$c->set($bx+16,$by+3,$bz+$z,$lamp);
			}
			foreach([[10,0,10],[12,0,10],[10,0,12],[12,0,12],[8,3,6],[14,3,6]] as [$x,$y,$z]){
				$c->set($bx+$x,$by+$y,$bz+$z,$lamp);
			}
			foreach([[4,2,4],[18,2,4],[4,2,18],[18,2,18]] as [$x,$y,$z]){
				$c->set($bx+$x,$by+$y,$bz+$z,$light);
				$c->set($bx+$x,$by+$y-1,$bz+$z,$lamp);
				$c->set($bx+$x,$by+$y-2,$bz+$z,$light);
			}
			$this->relativeBox($c,$bx,$by,$bz,9,7,20,9,7,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,13,7,20,13,7,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,6,0,21,7,4,21,$light);
			$this->relativeBox($c,$bx,$by,$bz,15,0,21,16,4,21,$light);
		}else{
			$this->relativeBox($c,$bx,$by,$bz,9,3,18,13,3,20,$light);
			$this->relativeBox($c,$bx,$by,$bz,9,0,18,9,2,18,$light);
			$this->relativeBox($c,$bx,$by,$bz,13,0,18,13,2,18,$light);
			foreach([9,13] as $x){
				$c->set($bx+$x,$by+6,$bz+20,$light);
				$c->set($bx+$x,$by+5,$bz+20,$lamp);
				$c->set($bx+$x,$by+4,$bz+20,$light);
			}
			$this->relativeBox($c,$bx,$by,$bz,7,3,7,15,3,14,$light);
			foreach([10,12] as $x){
				$this->relativeBox($c,$bx,$by,$bz,$x,0,10,$x,6,10,$light);
				$this->relativeBox($c,$bx,$by,$bz,$x,0,12,$x,6,12,$light);
				$c->set($bx+$x,$by,$bz+10,$lamp);
				$c->set($bx+$x,$by,$bz+12,$lamp);
				$c->set($bx+$x,$by+4,$bz+10,$lamp);
				$c->set($bx+$x,$by+4,$bz+12,$lamp);
			}
			foreach([8,14] as $x){
				$this->relativeBox($c,$bx,$by,$bz,$x,0,7,$x,2,7,$light);
				$this->relativeBox($c,$bx,$by,$bz,$x,0,14,$x,2,14,$light);
			}
			$this->relativeBox($c,$bx,$by,$bz,8,3,8,8,3,13,$dark);
			$this->relativeBox($c,$bx,$by,$bz,14,3,8,14,3,13,$dark);
		}
	}

	private function renderPenthouse(PieceCanvas $c,int $bx,int $by,int $bz,int $base,int $light,int $dark,int $lamp) : void{
		$this->relativeBox($c,$bx,$by,$bz,2,-1,2,11,-1,11,$light);
		$this->relativeBox($c,$bx,$by,$bz,0,-1,0,1,-1,11,$base);
		$this->relativeBox($c,$bx,$by,$bz,12,-1,0,13,-1,11,$base);
		$this->relativeBox($c,$bx,$by,$bz,2,-1,0,11,-1,1,$base);
		$this->relativeBox($c,$bx,$by,$bz,2,-1,12,11,-1,13,$base);
		$this->relativeBox($c,$bx,$by,$bz,0,0,0,0,0,13,$light);
		$this->relativeBox($c,$bx,$by,$bz,13,0,0,13,0,13,$light);
		$this->relativeBox($c,$bx,$by,$bz,1,0,0,12,0,0,$light);
		$this->relativeBox($c,$bx,$by,$bz,1,0,13,12,0,13,$light);
		for($p=2;$p<=11;$p+=3){
			$c->set($bx,$by,$bz+$p,$lamp);
			$c->set($bx+13,$by,$bz+$p,$lamp);
			$c->set($bx+$p,$by,$bz,$lamp);
		}
		$this->relativeBox($c,$bx,$by,$bz,2,0,3,4,0,9,$light);
		$this->relativeBox($c,$bx,$by,$bz,9,0,3,11,0,9,$light);
		$this->relativeBox($c,$bx,$by,$bz,4,0,9,9,0,11,$light);
		foreach([[5,0,8],[8,0,8],[10,0,10],[3,0,10]] as [$x,$y,$z]) $c->set($bx+$x,$by+$y,$bz+$z,$light);
		$this->relativeBox($c,$bx,$by,$bz,3,0,3,3,0,7,$dark);
		$this->relativeBox($c,$bx,$by,$bz,10,0,3,10,0,7,$dark);
		$this->relativeBox($c,$bx,$by,$bz,6,0,10,7,0,10,$dark);
		foreach([3,10] as $x){
			foreach([2,5,8] as $z){
				$this->relativeBox($c,$bx,$by,$bz,$x,0,$z,$x,2,$z,$light);
			}
		}
		$this->relativeBox($c,$bx,$by,$bz,5,0,10,5,2,10,$light);
		$this->relativeBox($c,$bx,$by,$bz,8,0,10,8,2,10,$light);
		$this->relativeBox($c,$bx,$by,$bz,6,-1,7,7,-1,8,$dark);
		$this->relativeBox($c,$bx,$by,$bz,6,-1,3,7,-1,4,Block::EMPTY_STATE_ID);
	}

	private function box(PieceCanvas $c, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $state) : void{
		$c->fill($x0, $y0, $z0, $x1, $y1, $z1, $state);
	}

	private function baseState() : int{
		return VanillaBlocks::PRISMARINE()->getStateId();
	}
}
