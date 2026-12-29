<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use pocketmine\utils\Random;
use function abs;
use function max;
use function min;

/** Replays the 1.21 mineshaft piece walk to recover its saved room metadata and Y shift. */
final class MineshaftPiecePlanner{
	private const CORRIDOR = 0;
	private const CROSSING = 1;
	private const ROOM = 2;
	private const STAIRS = 3;

	private const NORTH = 0;
	private const EAST = 1;
	private const SOUTH = 2;
	private const WEST = 3;

	/** @var list<array{type: int, rotation: int, depth: int, bb0x: int, bb0y: int, bb0z: int, bb1x: int, bb1y: int, bb1z: int, additionalData: int, twoFloored: bool, rails: bool, spider: bool, entrances: list<array{int, int, int, int, int, int}>}> */
	private array $pieces = [];

	private function __construct(
		private readonly Random $random,
		private readonly int $startX,
		private readonly int $startZ
	){ }

	/**
	 * @param callable(int, int) : int $surfaceHeight
	 * @return array{yOffset: int, pieces: list<array{type: int, rotation: int, depth: int, bb0x: int, bb0y: int, bb0z: int, bb1x: int, bb1y: int, bb1z: int, additionalData: int, twoFloored: bool, rails: bool, spider: bool, entrances: list<array{int, int, int, int, int, int}>}>, random: Random}
	 */
	public static function plan(int $startX, int $startZ, Random $random, bool $mesa, callable $surfaceHeight, int $minY = -64, int $seaLevel = 63) : array{
		$planner = new self(clone $random, $startX, $startZ);
		$pieces = $planner->generatePieces();
		$minPieceY = PHP_INT_MAX;
		$maxPieceY = PHP_INT_MIN;
		$minPieceX = PHP_INT_MAX;
		$maxPieceX = PHP_INT_MIN;
		$minPieceZ = PHP_INT_MAX;
		$maxPieceZ = PHP_INT_MIN;
		foreach($pieces as $piece){
			$minPieceX = min($minPieceX, $piece["bb0x"]);
			$minPieceY = min($minPieceY, $piece["bb0y"]);
			$minPieceZ = min($minPieceZ, $piece["bb0z"]);
			$maxPieceX = max($maxPieceX, $piece["bb1x"]);
			$maxPieceY = max($maxPieceY, $piece["bb1y"]);
			$maxPieceZ = max($maxPieceZ, $piece["bb1z"]);
		}

		if($mesa){
			$centerX = $minPieceX + intdiv($maxPieceX - $minPieceX + 1, 2);
			$centerY = $minPieceY + intdiv($maxPieceY - $minPieceY + 1, 2);
			$centerZ = $minPieceZ + intdiv($maxPieceZ - $minPieceZ + 1, 2);
			$height = $surfaceHeight($centerX, $centerZ);
			$targetY = $height <= $seaLevel ? $seaLevel : $seaLevel + $planner->random->nextBoundedInt($height - $seaLevel + 1);
			$yOffset = $targetY - $centerY;
		}else{
			$targetMinY = $maxPieceY - $minPieceY + 1 + $minY + 1;
			$maximumMinY = $seaLevel - 10;
			if($targetMinY < $maximumMinY){
				$targetMinY += $planner->random->nextBoundedInt($maximumMinY - $targetMinY);
			}
			$yOffset = $targetMinY - $maxPieceY;
		}

		return ["yOffset" => $yOffset, "pieces" => $pieces, "random" => $planner->random];
	}

	/** @return list<array{type: int, rotation: int, depth: int, bb0x: int, bb0y: int, bb0z: int, bb1x: int, bb1y: int, bb1z: int, additionalData: int, twoFloored: bool, rails: bool, spider: bool, entrances: list<array{int, int, int, int, int, int}>}> */
	private function generatePieces() : array{
		// MineshaftStructure.findGenerationPoint consumes nextDouble before its room draws.
		$this->random->nextBoolean();
		$this->random->nextBoolean();
		$room = [
			$this->startX + 2,
			50,
			$this->startZ + 2,
			$this->startX + 9 + $this->random->nextBoundedInt(6),
			54 + $this->random->nextBoundedInt(6),
			$this->startZ + 9 + $this->random->nextBoundedInt(6)
		];
		$this->pieces[] = self::piece(self::ROOM, $room, self::NORTH, 0);
		$this->addRoomChildren(0);
		return $this->pieces;
	}

	private function add(array $at, int $direction, int $depth) : ?array{
		if($depth > 8){
			return null;
		}
		$start = $this->pieces[0];
		if(abs($at[0] - $start["bb0x"]) > 80 || abs($at[2] - $start["bb0z"]) > 80){
			return null;
		}
		$piece = $this->createPiece($at, $direction, $depth + 1);
		if($piece === null){
			return null;
		}
		$this->pieces[] = $piece;
		$index = count($this->pieces) - 1;
		$this->addChildren($index);
		return [$piece["bb0x"], $piece["bb0y"], $piece["bb0z"], $piece["bb1x"], $piece["bb1y"], $piece["bb1z"]];
	}

	/** @param array{int, int, int} $at */
	private function createPiece(array $at, int $direction, int $depth) : ?array{
		$selection = $this->random->nextBoundedInt(100);
		if($selection >= 80){
			$top = $this->random->nextBoundedInt(4) === 0 ? 6 : 2;
			$box = match($direction){
				self::SOUTH => self::move([-1, 0, 0, 3, $top, 4], $at),
				self::WEST => self::move([-4, 0, -1, 0, $top, 3], $at),
				self::EAST => self::move([0, 0, -1, 4, $top, 3], $at),
				default => self::move([-1, 0, -4, 3, $top, 0], $at)
			};
			if($this->collides($box)){
				return null;
			}
			$piece = self::piece(self::CROSSING, $box, $direction, $depth);
			$piece["twoFloored"] = $box[4] - $box[1] + 1 > 3;
			return $piece;
		}

		if($selection >= 70){
			$box = match($direction){
				self::SOUTH => self::move([0, -5, 0, 2, 2, 8], $at),
				self::WEST => self::move([-8, -5, 0, 0, 2, 2], $at),
				self::EAST => self::move([0, -5, 0, 8, 2, 2], $at),
				default => self::move([0, -5, -8, 2, 2, 0], $at)
			};
			return $this->collides($box) ? null : self::piece(self::STAIRS, $box, $direction, $depth);
		}

		$length = $this->random->nextBoundedInt(3) + 2;
		while($length > 0){
			$far = $length * 5 - 1;
			$box = match($direction){
				self::SOUTH => self::move([0, 0, 0, 2, 2, $far], $at),
				self::WEST => self::move([-$far, 0, 0, 0, 2, 2], $at),
				self::EAST => self::move([0, 0, 0, $far, 2, 2], $at),
				default => self::move([0, 0, -$far, 2, 2, 0], $at)
			};
			if(!$this->collides($box)){
				$rails = $this->random->nextBoundedInt(3) === 0;
				$spider = !$rails && $this->random->nextBoundedInt(23) === 0;
				$piece = self::piece(self::CORRIDOR, $box, $direction, $depth);
				$piece["rails"] = $rails;
				$piece["spider"] = $spider;
				$piece["additionalData"] = ($rails ? 1 : 0) | ($spider ? 2 : 0);
				return $piece;
			}
			--$length;
		}
		return null;
	}

	private function addRoomChildren(int $index) : void{
		$room = $this->pieces[$index];
		$x0 = $room["bb0x"];
		$z0 = $room["bb0z"];
		$x1 = $room["bb1x"];
		$z1 = $room["bb1z"];
		$spanX = $x1 - $x0 + 1;
		$spanZ = $z1 - $z0 + 1;
		$height = max($room["bb1y"] - $room["bb0y"] + 1 - 4, 1);
		for($side = 0; $side < 4; ++$side){
			$span = $side < 2 ? $spanX : $spanZ;
			$position = 0;
			while($position < $span){
				$position += $this->random->nextBoundedInt($span);
				if($position + 3 > $span){
					break;
				}
				$y = $room["bb0y"] + $this->random->nextBoundedInt($height) + 1;
				[$at, $direction] = match($side){
					0 => [[$x0 + $position, $y, $z0 - 1], self::NORTH],
					1 => [[$x0 + $position, $y, $z1 + 1], self::SOUTH],
					2 => [[$x0 - 1, $y, $z0 + $position], self::WEST],
					default => [[$x1 + 1, $y, $z0 + $position], self::EAST]
				};
				$child = $this->add($at, $direction, $room["depth"]);
				if($child !== null){
					$entrance = match($side){
						0 => [$child[0], $child[1], $z0, $child[3], $child[4], $z0 + 1],
						1 => [$child[0], $child[1], $z1 - 1, $child[3], $child[4], $z1],
						2 => [$x0, $child[1], $child[2], $x0 + 1, $child[4], $child[5]],
						default => [$x1 - 1, $child[1], $child[2], $x1, $child[4], $child[5]]
					};
					$this->pieces[$index]["entrances"][] = $entrance;
				}
				$position += 4;
			}
		}
	}

	private function addChildren(int $index) : void{
		$piece = $this->pieces[$index];
		[$x0, $y0, $z0, $x1, $y1, $z1] = self::boxOf($piece);
		$depth = $piece["depth"];
		$direction = $piece["rotation"];
		if($piece["type"] === self::ROOM){
			$this->addRoomChildren($index);
			return;
		}
		if($piece["type"] === self::CORRIDOR){
			$this->addCorridorChildren($piece, $x0, $y0, $z0, $x1, $z1, $depth, $direction);
			return;
		}
		if($piece["type"] === self::CROSSING){
			$this->addCrossingChildren($piece, $x0, $y0, $z0, $x1, $z1, $depth, $direction);
			return;
		}
		$at = match($direction){
			self::SOUTH => [[$x0, $y0, $z1 + 1], self::SOUTH],
			self::WEST => [[$x0 - 1, $y0, $z0], self::WEST],
			self::EAST => [[$x1 + 1, $y0, $z0], self::EAST],
			default => [[$x0, $y0, $z0 - 1], self::NORTH]
		};
		$this->add($at[0], $at[1], $depth);
	}

	private function addCorridorChildren(array $piece, int $x0, int $y0, int $z0, int $x1, int $z1, int $depth, int $direction) : void{
		$end = $this->random->nextBoundedInt(4);
		[$forward, $left, $right] = match($direction){
			self::SOUTH => [[$x0, $z1 + 1], [self::WEST, [$x0 - 1, $z1 - 3]], [self::EAST, [$x1 + 1, $z1 - 3]]],
			self::WEST => [[$x0 - 1, $z0], [self::NORTH, [$x0, $z0 - 1]], [self::SOUTH, [$x0, $z1 + 1]]],
			self::EAST => [[$x1 + 1, $z0], [self::NORTH, [$x1 - 3, $z0 - 1]], [self::SOUTH, [$x1 - 3, $z1 + 1]]],
			default => [[$x0, $z0 - 1], [self::WEST, [$x0 - 1, $z0]], [self::EAST, [$x1 + 1, $z0]]]
		};
		if($end < 2){
			$childDirection = $direction;
			$point = $forward;
		}elseif($end === 2){
			[$childDirection, $point] = $left;
		}else{
			[$childDirection, $point] = $right;
		}
		$y = $y0 - 1 + $this->random->nextBoundedInt(3);
		$this->add([$point[0], $y, $point[1]], $childDirection, $depth);
		if($depth >= 8){
			return;
		}
		if($direction !== self::NORTH && $direction !== self::SOUTH){
			for($x = $x0 + 3; $x + 3 <= $x1; $x += 5){
				$side = $this->random->nextBoundedInt(5);
				if($side === 0){
					$this->add([$x, $y0, $z0 - 1], self::NORTH, $depth + 1);
				}elseif($side === 1){
					$this->add([$x, $y0, $z1 + 1], self::SOUTH, $depth + 1);
				}
			}
		}else{
			for($z = $z0 + 3; $z + 3 <= $z1; $z += 5){
				$side = $this->random->nextBoundedInt(5);
				if($side === 0){
					$this->add([$x0 - 1, $y0, $z], self::WEST, $depth + 1);
				}elseif($side === 1){
					$this->add([$x1 + 1, $y0, $z], self::EAST, $depth + 1);
				}
			}
		}
	}

	private function addCrossingChildren(array $piece, int $x0, int $y0, int $z0, int $x1, int $z1, int $depth, int $direction) : void{
		$n = [[$x0 + 1, $y0, $z0 - 1], self::NORTH];
		$s = [[$x0 + 1, $y0, $z1 + 1], self::SOUTH];
		$w = [[$x0 - 1, $y0, $z0 + 1], self::WEST];
		$e = [[$x1 + 1, $y0, $z0 + 1], self::EAST];
		$order = match($direction){
			self::SOUTH => [$s, $w, $e],
			self::WEST => [$n, $s, $w],
			self::EAST => [$n, $s, $e],
			default => [$n, $w, $e]
		};
		foreach($order as [$at, $childDirection]){
			$this->add($at, $childDirection, $depth);
		}
		if($piece["twoFloored"]){
			foreach([$n, $w, $e, $s] as [$at, $childDirection]){
				if($this->random->nextBoolean()){
					$this->add([$at[0], $y0 + 4, $at[2]], $childDirection, $depth);
				}
			}
		}
	}

	private function collides(array $box) : bool{
		foreach($this->pieces as $piece){
			if($box[0] <= $piece["bb1x"] && $box[3] >= $piece["bb0x"]
				&& $box[1] <= $piece["bb1y"] && $box[4] >= $piece["bb0y"]
				&& $box[2] <= $piece["bb1z"] && $box[5] >= $piece["bb0z"]){
				return true;
			}
		}
		return false;
	}

	/** @param array{int, int, int, int, int, int} $box @param array{int, int, int} $at @return array{int, int, int, int, int, int} */
	private static function move(array $box, array $at) : array{
		return [$box[0] + $at[0], $box[1] + $at[1], $box[2] + $at[2], $box[3] + $at[0], $box[4] + $at[1], $box[5] + $at[2]];
	}

	/** @param array{int, int, int, int, int, int} $box @return array{type: int, rotation: int, depth: int, bb0x: int, bb0y: int, bb0z: int, bb1x: int, bb1y: int, bb1z: int, additionalData: int, twoFloored: bool, rails: bool, spider: bool, entrances: list<array{int, int, int, int, int, int}>} */
	private static function piece(int $type, array $box, int $direction, int $depth) : array{
		return [
			"type" => $type,
			"rotation" => $direction,
			"depth" => $depth,
			"bb0x" => $box[0], "bb0y" => $box[1], "bb0z" => $box[2],
			"bb1x" => $box[3], "bb1y" => $box[4], "bb1z" => $box[5],
			"additionalData" => 0,
			"twoFloored" => false,
			"rails" => false,
			"spider" => false,
			"entrances" => []
		];
	}

	/** @param array<string, int> $piece @return array{int, int, int, int, int, int} */
	private static function boxOf(array $piece) : array{
		return [$piece["bb0x"], $piece["bb0y"], $piece["bb0z"], $piece["bb1x"], $piece["bb1y"], $piece["bb1z"]];
	}
}
