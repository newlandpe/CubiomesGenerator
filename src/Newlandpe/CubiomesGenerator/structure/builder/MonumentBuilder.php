<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function array_pop;
use function count;

/**
 * Vanilla OceanMonumentPieces layout (58x23x58): built inside-out so the
 * interior 5x3x5 labyrinth, wet sponge rooms, and gold core vault can never
 * breach the outer colonnade walls, twin front wings, stepped pyramid shell,
 * entrance portico, or penthouse.
 */
final class MonumentBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		// Vanilla chooses the horizontal direction before it builds the room graph.
		$rotation = $random->nextBoundedInt(4);
		$sx = 58;
		$sy = 23;
		$sz = 58;
		// Cubiomes returns the minimum block coordinate of the start chunk;
		// MonumentBuilding anchors its 58x58 box at chunkMin - 29.
		$px = $x - 29;
		$pz = $z - 29;
		if(!self::withinReach($px, $pz, $sx, $sz, $x + 8, $z + 8, 48)){
			return [];
		}

		$prismarine = VanillaBlocks::PRISMARINE()->getStateId();
		$bricks = VanillaBlocks::PRISMARINE_BRICKS()->getStateId();
		$dark = VanillaBlocks::DARK_PRISMARINE()->getStateId();
		$lantern = VanillaBlocks::SEA_LANTERN()->getStateId();
		$gold = VanillaBlocks::GOLD()->getStateId();
		$wetSponge = VanillaBlocks::SPONGE()->setWet(true)->getStateId();
		$water = VanillaBlocks::WATER()->getStateId();

		$c = new PieceCanvas($sx, $sy, $sz);

		// 1. Ocean-floor stilts at y = 0 (unset cells leave seafloor open so TerrainAdapter extends only piers)
		foreach([[0, 0], [54, 0], [0, 54], [54, 54]] as [$cx, $cz]){
			$c->fill($cx, 0, $cz, $cx + 3, 0, $cz + 3, $prismarine);
		}
		foreach([7, 14, 21, 35, 42, 49] as $pxOff){
			$c->fill($pxOff, 0, 0, $pxOff + 1, 0, 1, $prismarine);
			$c->fill($pxOff, 0, 56, $pxOff + 1, 0, 57, $prismarine);
		}
		foreach([7, 14, 21, 28, 35, 42, 49] as $pzOff){
			$c->fill(0, 0, $pzOff, 1, 0, $pzOff + 1, $prismarine);
			$c->fill(56, 0, $pzOff, 57, 0, $pzOff + 1, $prismarine);
		}
		foreach([14, 28, 42] as $gx){
			foreach([14, 28, 42] as $gz){
				$c->fill($gx, 0, $gz, $gx + 1, 0, $gz + 1, $prismarine);
			}
		}

		// 2. Base platform (y = 1..2) with recessed front courtyard
		$c->fill(0, 1, 0, 57, 2, 57, $prismarine);
		$c->fill(23, 1, 0, 34, 2, 9, $water);
		$c->fill(24, 1, 4, 33, 1, 9, $prismarine);
		$c->fill(23, 2, 4, 23, 2, 9, $bricks);
		$c->fill(34, 2, 4, 34, 2, 9, $bricks);

		// 3. Interior 5x3x5 room labyrinth strictly inside the pyramid envelope
		// Front wing sides (gx in {0,1,3,4}, gz=0) belong to the twin front wing halls instead of rooms.
		/** @var array<string, array{int, int, int}> $rooms */
		$rooms = [];
		for($gy = 0; $gy < 3; ++$gy){
			$minX = $gy === 2 ? 1 : 0;
			$maxX = $gy === 2 ? 3 : 4;
			$minZ = $gy === 0 ? 0 : 1;
			$maxZ = $gy === 2 ? 3 : 4;
			for($gx = $minX; $gx <= $maxX; ++$gx){
				for($gz = $minZ; $gz <= $maxZ; ++$gz){
					if($gy === 0 && $gz === 0 && $gx !== 2){
						continue;
					}
					$rooms["$gx,$gy,$gz"] = [$gx, $gy, $gz];
					$x0 = 9 + $gx * 8;
					$y0 = 2 + $gy * 4;
					$z0 = 11 + $gz * 8;
					$c->fillHollow($x0, $y0, $z0, $x0 + 7, $y0 + 4, $z0 + 7, $prismarine, $water);
					$this->decorateRoom($c, $x0, $y0, $z0, $random, $bricks, $dark, $lantern);
				}
			}
		}

		// Connected labyrinth via randomized DFS spanning tree (only between existing room cells)
		$visited = ["2,0,0" => true];
		$stack = [[2, 0, 0]];
		$dirs = [
			[1, 0, 0], [-1, 0, 0],
			[0, 0, 1], [0, 0, -1],
			[0, 1, 0], [0, -1, 0],
		];
		while($stack !== []){
			$cur = $stack[count($stack) - 1];
			[$gx, $gy, $gz] = $cur;
			$neighbors = [];
			foreach($dirs as [$dx, $dy, $dz]){
				$nx = $gx + $dx;
				$ny = $gy + $dy;
				$nz = $gz + $dz;
				$key = "$nx,$ny,$nz";
				if(isset($rooms[$key]) && !isset($visited[$key])){
					$neighbors[] = [$nx, $ny, $nz, $dx, $dy, $dz];
				}
			}
			if($neighbors === []){
				array_pop($stack);
				continue;
			}
			[$nx, $ny, $nz, $dx, $dy, $dz] = $neighbors[$random->nextBoundedInt(count($neighbors))];
			$this->carveRoomPassage($c, $gx, $gy, $gz, $dx, $dy, $dz, $water, $dark);
			$visited["$nx,$ny,$nz"] = true;
			$stack[] = [$nx, $ny, $nz];
		}

		// EntryRoom (2, 0, 0) grand foyer (x=25..32, y=2..6, z=11..18)
		$c->fill(26, 3, 12, 31, 5, 17, $water);
		$c->fill(25, 2, 11, 32, 2, 18, $prismarine);
		foreach([[26, 12], [31, 12], [26, 17], [31, 17]] as [$px1, $pz1]){
			$c->fill($px1, 3, $pz1, $px1, 5, $pz1, $dark);
			$c->set($px1, 5, $pz1, $lantern);
		}
		// Ensure foyer links cleanly back into the main lower hall (2, 0, 1)
		$c->fill(28, 3, 18, 29, 5, 19, $water);

		// Dual wet-sponge rooms on gy = 2: (1, 2, 1) and (3, 2, 3)
		foreach([[1, 2, 1], [3, 2, 3]] as [$sgx, $sgy, $sgz]){
			$x0 = 9 + $sgx * 8;
			$y0 = 2 + $sgy * 4;
			$z0 = 11 + $sgz * 8;
			$c->fill($x0 + 1, $y0, $z0 + 1, $x0 + 6, $y0, $z0 + 6, $dark);
			$c->fill($x0 + 1, $y0 + 1, $z0 + 1, $x0 + 6, $y0 + 3, $z0 + 6, $water);
			$c->fill($x0 + 1, $y0 + 3, $z0 + 1, $x0 + 6, $y0 + 3, $z0 + 6, $wetSponge);
			for($lx = $x0 + 1; $lx <= $x0 + 6; ++$lx){
				for($lz = $z0 + 1; $lz <= $z0 + 6; ++$lz){
					if((($lx + $lz) & 1) === 0){
						$c->set($lx, $y0 + 2, $lz, $wetSponge);
					}
				}
			}
			$c->set($x0 + 1, $y0 + 1, $z0 + 1, $lantern);
			$c->set($x0 + 6, $y0 + 1, $z0 + 6, $lantern);
		}

		// Central CoreRoom (16x9x16 at x=21..36, y=2..10, z=23..38) with 8-gold vault
		$c->fillHollow(21, 2, 23, 36, 10, 38, $bricks, $water);
		foreach([[22, 24], [35, 24], [22, 37], [35, 37]] as [$lx, $lz]){
			$c->fill($lx, 3, $lz, $lx, 9, $lz, $dark);
			$c->set($lx, 5, $lz, $lantern);
			$c->set($lx, 8, $lz, $lantern);
		}
		// 4 arched doorways connecting CoreRoom into the surrounding labyrinth
		$c->fill(28, 3, 23, 29, 6, 23, $water);
		$c->fill(28, 3, 38, 29, 6, 38, $water);
		$c->fill(21, 3, 30, 21, 6, 31, $water);
		$c->fill(36, 3, 30, 36, 6, 31, $water);
		// Corner legs under 4x4x4 dark prismarine vault encasing 2x2x2 gold core (8 blocks)
		foreach([[27, 29], [30, 29], [27, 32], [30, 32]] as [$vx, $vz]){
			$c->fill($vx, 3, $vz, $vx, 4, $vz, $dark);
		}
		$c->fill(27, 5, 29, 30, 8, 32, $dark);
		$c->fill(28, 6, 30, 29, 7, 31, $gold);

		// 4. Lower main body exterior hull (y = 3..8) built around the room grid
		// Solid inner backing (x=2, x=55, z=55) ensures zero holes on any side or rear face.
		$c->fill(2, 3, 22, 2, 8, 55, $prismarine);
		$c->fill(1, 3, 22, 1, 8, 56, $bricks);
		$c->fill(55, 3, 22, 55, 8, 55, $prismarine);
		$c->fill(56, 3, 22, 56, 8, 56, $bricks);
		$c->fill(2, 3, 55, 55, 8, 55, $prismarine);
		$c->fill(1, 3, 56, 56, 8, 56, $bricks);
		// Exterior recessed colonnade ribs, dark trim bands, and sea-lantern accents
		for($lz = 22; $lz <= 57; ++$lz){
			if(($lz % 4) === 0){
				$c->fill(0, 3, $lz, 0, 8, $lz, $bricks);
				$c->fill(57, 3, $lz, 57, 8, $lz, $bricks);
			}else{
				$c->fill(0, 4, $lz, 0, 7, $lz, $water);
				$c->fill(57, 4, $lz, 57, 7, $lz, $water);
				if(($lz % 8) === 2){
					$c->set(0, 7, $lz, $lantern);
					$c->set(57, 7, $lz, $lantern);
				}
			}
			$c->set(0, 3, $lz, $dark);
			$c->set(0, 8, $lz, $dark);
			$c->set(57, 3, $lz, $dark);
			$c->set(57, 8, $lz, $dark);
		}
		for($lx = 0; $lx <= 57; ++$lx){
			if(($lx % 4) === 0){
				$c->fill($lx, 3, 57, $lx, 8, 57, $bricks);
			}else{
				$c->fill($lx, 4, 57, $lx, 7, 57, $water);
				if(($lx % 8) === 2){
					$c->set($lx, 7, 57, $lantern);
				}
			}
			$c->set($lx, 3, 57, $dark);
			$c->set($lx, 8, 57, $dark);
		}
		// Solid rear corner pylons
		$c->fill(0, 3, 55, 2, 8, 57, $bricks);
		$c->fill(55, 3, 55, 57, 8, 57, $bricks);
		foreach([3, 8] as $ty){
			$c->fill(0, $ty, 55, 2, $ty, 57, $dark);
			$c->fill(55, $ty, 55, 57, $ty, 57, $dark);
		}
		// Solid collar deck at y = 8 bridging outer hull to room grid, plus transition cap over EntryRoom
		$c->fill(0, 8, 22, 9, 8, 57, $bricks);
		$c->fill(48, 8, 22, 57, 8, 57, $bricks);
		$c->fill(0, 8, 50, 57, 8, 57, $bricks);
		$c->fill(0, 8, 22, 0, 8, 57, $dark);
		$c->fill(57, 8, 22, 57, 8, 57, $dark);
		$c->fill(0, 8, 57, 57, 8, 57, $dark);
		$c->fill(22, 7, 11, 35, 8, 19, $bricks);

		// 5. Twin front wings (x=0..22 and x=35..57, z=0..22) with colonnades and stepped roofs
		foreach([0, 35] as $wx){
			$isLeft = $wx === 0;
			$outerX = $isLeft ? 0 : 57;
			$innerFace = $isLeft ? 22 : 35;
			$c->fill($wx, 3, 0, $wx + 22, 8, 22, $bricks);
			$c->fill($wx + 3, 3, 3, $wx + 19, 8, 19, $water);
			// Solid 3x3 corner pylons with dark trim
			foreach([[$wx, 0], [$wx + 20, 0], [$wx, 20], [$wx + 20, 20]] as [$px1, $pz1]){
				$c->fill($px1, 3, $pz1, $px1 + 2, 8, $pz1 + 2, $bricks);
				$c->fill($px1, 3, $pz1, $px1 + 2, 3, $pz1 + 2, $dark);
				$c->fill($px1, 8, $pz1, $px1 + 2, 8, $pz1 + 2, $dark);
			}
			// Recessed colonnade arches along courtyard inner face
			for($lz = 4; $lz <= 18; ++$lz){
				if((($lz - 4) % 3) !== 0){
					$c->fill($innerFace, 3, $lz, $innerFace, 7, $lz, $water);
					if((($lz - 4) % 3) === 1){
						$c->set($innerFace, 8, $lz, $lantern);
					}
				}else{
					$c->fill($innerFace, 3, $lz, $innerFace, 8, $lz, $dark);
				}
			}
			// Recessed bays on front facade (z = 0) and outer flank (x = outerX)
			for($lx = $wx + 4; $lx <= $wx + 18; ++$lx){
				if((($lx - $wx) % 4) === 0){
					$c->fill($lx, 3, 0, $lx, 8, 0, $dark);
				}else{
					$c->fill($lx, 4, 0, $lx, 7, 0, $water);
					if((($lx - $wx) % 8) === 2){
						$c->set($lx, 7, 0, $lantern);
					}
				}
			}
			for($lz = 4; $lz <= 18; ++$lz){
				if(($lz % 4) === 0){
					$c->fill($outerX, 3, $lz, $outerX, 8, $lz, $dark);
				}else{
					$c->fill($outerX, 4, $lz, $outerX, 7, $lz, $water);
					if(($lz % 8) === 2){
						$c->set($outerX, 7, $lz, $lantern);
					}
				}
			}
			// Clean 4x4 archway connecting wing hall into lower room (0,0,1) or (4,0,1)
			$archX = $isLeft ? 10 : 44;
			$c->fill($archX, 3, 19, $archX + 3, 6, 22, $water);
			$c->set($archX, 7, 19, $lantern);
			$c->set($archX + 3, 7, 19, $lantern);
			// Stepped sloped wing roof (y = 9..12) merging smoothly into main pyramid
			$c->fill($wx, 9, 0, $wx + 22, 9, 22, $bricks);
			$c->fill($wx + 1, 10, 1, $wx + 21, 10, 21, $bricks);
			$c->fill($wx + 2, 11, 2, $wx + 20, 11, 20, $prismarine);
			$c->fill($wx + 3, 12, 3, $wx + 19, 12, 19, $bricks);
			$c->fill($wx + 3, 12, 3, $wx + 19, 12, 3, $dark);
			$c->fill($wx + 3, 12, 19, $wx + 19, 12, 19, $dark);
			$c->fill($wx + 3, 12, 3, $wx + 3, 12, 19, $dark);
			$c->fill($wx + 19, 12, 3, $wx + 19, 12, 19, $dark);
			$c->set($wx + 11, 11, 2, $lantern);
			$c->set($wx + 2, 11, 2, $lantern);
			$c->set($wx + 20, 11, 2, $lantern);
		}

		// 6. Stepped main pyramid shell (y = 9..17) with 3-block-thick borders (no gaps or missing faces)
		$pyramidBounds = [
			9 => [4, 53, 10, 53],
			10 => [6, 51, 11, 51],
			11 => [8, 49, 12, 49],
			12 => [10, 47, 13, 47],
			13 => [12, 45, 14, 45],
			14 => [14, 43, 16, 43],
			15 => [16, 41, 18, 41],
			16 => [18, 39, 20, 39],
			17 => [20, 37, 21, 37],
		];
		foreach($pyramidBounds as $y => [$minX, $maxX, $minZ, $maxZ]){
			$mat = $y === 17 ? $dark : $bricks;
			// Solid 3-block-thick perimeter rim so adjacent steps overlap horizontally
			$c->fill($minX, $y, $minZ, $minX + 2, $y, $maxZ, $mat);
			$c->fill($maxX - 2, $y, $minZ, $maxX, $y, $maxZ, $mat);
			$c->fill($minX, $y, $minZ, $maxX, $y, $minZ + 2, $mat);
			$c->fill($minX, $y, $maxZ - 2, $maxX, $y, $maxZ, $mat);
			// Solid roof ceiling layers above gy = 2 rooms (y = 15..17)
			if($y >= 15){
				$c->fill($minX + 1, $y, $minZ + 1, $maxX - 1, $y, $maxZ - 1, $y === 17 ? $dark : $prismarine);
			}
			// Vertical dark prismarine ribs every 4 blocks along each step's outer faces
			for($p = $minX; $p <= $maxX; $p += 4){
				$c->set($p, $y, $minZ, $dark);
				$c->set($p, $y, $maxZ, $dark);
			}
			for($p = $minZ; $p <= $maxZ; $p += 4){
				$c->set($minX, $y, $p, $dark);
				$c->set($maxX, $y, $p, $dark);
			}
			// Sea-lantern corner and mid-wall cornice accents
			if($y === 10 || $y === 14 || $y === 17){
				$c->set($minX, $y, $minZ, $lantern);
				$c->set($maxX, $y, $minZ, $lantern);
				$c->set($minX, $y, $maxZ, $lantern);
				$c->set($maxX, $y, $maxZ, $lantern);
				$c->set(28, $y, $maxZ, $lantern);
				$c->set(29, $y, $maxZ, $lantern);
				$midZ = ($minZ + $maxZ) >> 1;
				$c->set($minX, $y, $midZ, $lantern);
				$c->set($maxX, $y, $midZ, $lantern);
				if($y >= 14){
					$c->set(28, $y, $minZ, $lantern);
					$c->set(29, $y, $minZ, $lantern);
				}
			}
		}

		// 7. Front entrance portico and Guardian pediment (x=22..35, y=2..13, z=4..12)
		foreach([22, 32] as $colX){
			$c->fill($colX, 2, 4, $colX + 3, 11, 11, $bricks);
			$c->fill($colX, 2, 4, $colX + 3, 2, 11, $dark);
			$c->fill($colX, 6, 4, $colX + 3, 6, 11, $dark);
			$c->fill($colX, 11, 4, $colX + 3, 11, 11, $dark);
			$c->set($colX + 1, 9, 4, $lantern);
			$c->set($colX + 2, 9, 4, $lantern);
		}
		// Overhead lintel and stepped pediment
		$c->fill(22, 8, 7, 35, 11, 11, $bricks);
		$c->fill(22, 11, 7, 35, 11, 11, $dark);
		$c->fill(24, 12, 8, 33, 12, 11, $bricks);
		$c->fill(24, 12, 8, 33, 12, 8, $dark);
		$c->fill(26, 13, 9, 31, 13, 11, $dark);
		$c->set(26, 9, 7, $lantern);
		$c->set(31, 9, 7, $lantern);
		$c->set(28, 10, 7, $lantern);
		$c->set(29, 10, 7, $lantern);
		// Open underwater entrance archway leading straight into EntryRoom
		$c->fill(26, 3, 7, 31, 7, 10, $water);
		$c->fill(27, 3, 11, 30, 5, 12, $water);

		// 8. Penthouse (x=22..35, y=17..22, z=22..35) with central shaft into top floor
		$c->fillHollow(22, 17, 22, 35, 21, 35, $bricks, $water);
		$c->fill(22, 21, 22, 35, 21, 35, $dark);
		$c->fill(24, 22, 24, 33, 22, 33, $dark);
		$c->fill(26, 22, 26, 31, 22, 31, $prismarine);
		$c->fill(27, 14, 27, 30, 17, 30, $water);
		// Arched windows on all 4 sides
		$c->fill(27, 18, 22, 30, 20, 22, $water);
		$c->fill(27, 18, 35, 30, 20, 35, $water);
		$c->fill(22, 18, 27, 22, 20, 30, $water);
		$c->fill(35, 18, 27, 35, 20, 30, $water);
		foreach([[22, 22], [35, 22], [22, 35], [35, 35]] as [$lx, $lz]){
			$c->fill($lx, 18, $lz, $lx, 20, $lz, $lantern);
		}
		foreach([[24, 24], [33, 24], [24, 33], [33, 33]] as [$lx, $lz]){
			$c->set($lx, 22, $lz, $lantern);
		}

		return [new PlacedPiece($c->toOrientedTemplate($rotation), $px, 39, $pz, PlacedPiece::FLOOD | PlacedPiece::FOUNDATION, $prismarine)];
	}

	private function decorateRoom(PieceCanvas $c, int $x0, int $y0, int $z0, Random $random, int $bricks, int $dark, int $lantern) : void{
		$variant = $random->nextBoundedInt(3);
		if($variant === 0){
			$c->fill($x0 + 3, $y0 + 1, $z0 + 3, $x0 + 4, $y0 + 3, $z0 + 4, $dark);
			$c->set($x0 + 3, $y0 + 2, $z0 + 3, $lantern);
			$c->set($x0 + 4, $y0 + 2, $z0 + 4, $lantern);
		}elseif($variant === 1){
			$c->fill($x0 + 2, $y0 + 1, $z0 + 2, $x0 + 5, $y0 + 1, $z0 + 5, $dark);
			$c->set($x0 + 1, $y0 + 3, $z0 + 1, $lantern);
			$c->set($x0 + 6, $y0 + 3, $z0 + 6, $lantern);
		}else{
			foreach([[$x0 + 1, $z0 + 1], [$x0 + 6, $z0 + 1], [$x0 + 1, $z0 + 6], [$x0 + 6, $z0 + 6]] as [$cx, $cz]){
				$c->fill($cx, $y0 + 1, $cz, $cx, $y0 + 3, $cz, $bricks);
			}
			$c->set($x0 + 1, $y0 + 2, $z0 + 1, $lantern);
		}
	}

	private function carveRoomPassage(PieceCanvas $c, int $gx, int $gy, int $gz, int $dx, int $dy, int $dz, int $water, int $dark) : void{
		$x0 = 9 + $gx * 8;
		$y0 = 2 + $gy * 4;
		$z0 = 11 + $gz * 8;
		if($dx === 1){
			$c->fill($x0 + 7, $y0 + 1, $z0 + 3, $x0 + 8, $y0 + 3, $z0 + 4, $water);
			$c->set($x0 + 7, $y0 + 3, $z0 + 2, $dark);
		}elseif($dx === -1){
			$c->fill($x0 - 1, $y0 + 1, $z0 + 3, $x0, $y0 + 3, $z0 + 4, $water);
			$c->set($x0, $y0 + 3, $z0 + 5, $dark);
		}elseif($dz === 1){
			$c->fill($x0 + 3, $y0 + 1, $z0 + 7, $x0 + 4, $y0 + 3, $z0 + 8, $water);
			$c->set($x0 + 2, $y0 + 3, $z0 + 7, $dark);
		}elseif($dz === -1){
			$c->fill($x0 + 3, $y0 + 1, $z0 - 1, $x0 + 4, $y0 + 3, $z0, $water);
			$c->set($x0 + 5, $y0 + 3, $z0, $dark);
		}elseif($dy === 1){
			$c->fill($x0 + 3, $y0 + 4, $z0 + 3, $x0 + 4, $y0 + 4, $z0 + 4, $water);
		}elseif($dy === -1){
			$c->fill($x0 + 3, $y0, $z0 + 3, $x0 + 4, $y0, $z0 + 4, $water);
		}
	}
}
