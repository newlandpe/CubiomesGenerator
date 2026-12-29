<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function array_pop;
use function count;
use function intdiv;

/**
 * Vanilla OceanMonumentPieces layout: 58x23x58 stepped prismarine pyramid on
 * ocean-floor stilts with twin front wings, portico entrance, connected 5x5x3
 * interior room labyrinth, central gold core chamber, dual wet-sponge rooms,
 * and crowned penthouse.
 */
final class MonumentBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$sx = 58;
		$sy = 23;
		$sz = 58;
		$px = $x + 8 - 29;
		$pz = $z + 8 - 29;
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

		// 1. Ocean-floor stilts at y = 0 (unset cells leave seafloor open so TerrainAdapter extends only pillars)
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

		// 2. Base skirt and main floor (y = 1..2) with recessed front courtyard
		$c->fill(0, 1, 0, 57, 2, 57, $prismarine);
		$c->fill(23, 1, 0, 34, 2, 9, $water);
		$c->fill(24, 1, 4, 33, 1, 9, $prismarine);

		// 3. Stepped pyramid exterior shell (y = 3..17)
		for($y = 3; $y <= 17; ++$y){
			$step = intdiv($y - 3, 2);
			$inset = 2 + $step * 2;
			$max = 57 - $inset;
			$wallMat = ($y === 17) ? $dark : $bricks;
			$c->fill($inset, $y, $inset, $max, $y, $max, $wallMat);
			if($y < 17){
				$c->fill($inset + 1, $y, $inset + 1, $max - 1, $y, $max - 1, $water);
				// Recessed dark prismarine vertical ribs along outer faces
				for($p = $inset; $p <= $max; $p += 4){
					$c->set($p, $y, $inset, $dark);
					$c->set($p, $y, $max, $dark);
					$c->set($inset, $y, $p, $dark);
					$c->set($max, $y, $p, $dark);
				}
				// Sea-lantern cornice accents on upper layer of every second step
				if($y === 4 || $y === 8 || $y === 12 || $y === 16){
					foreach([$inset, $max] as $edge){
						$c->set($edge, $y, $inset, $lantern);
						$c->set($edge, $y, $max, $lantern);
					}
					$c->set(28, $y, $max, $lantern);
					$c->set(29, $y, $max, $lantern);
					$c->set($inset, $y, 28, $lantern);
					$c->set($max, $y, 28, $lantern);
					if($y >= 12){
						$c->set(28, $y, $inset, $lantern);
						$c->set(29, $y, $inset, $lantern);
					}
				}
			}else{
				$c->fill($inset + 1, $y, $inset + 1, $max - 1, $y, $max - 1, $prismarine);
			}
		}

		// 4. Twin front wings (x = 0..22 and x = 35..57, z = 0..22)
		foreach([0, 35] as $wx){
			$isLeft = $wx === 0;
			$innerFace = $isLeft ? 22 : 35;
			$c->fill($wx, 2, 0, $wx + 22, 10, 22, $bricks);
			$c->fill($wx + 1, 11, 1, $wx + 21, 11, 21, $prismarine);
			$c->fill($wx + 2, 12, 2, $wx + 20, 12, 20, $dark);
			$c->fill($wx + 3, 3, 3, $wx + 19, 9, 19, $water);
			// Arched colonnade facing front courtyard
			for($z = 4; $z <= 18; ++$z){
				if((($z - 4) % 3) !== 0){
					$c->fill($innerFace, 3, $z, $innerFace, 7, $z, $water);
					if((($z - 4) % 3) === 1){
						$c->set($innerFace, 8, $z, $lantern);
					}
				}else{
					$c->fill($innerFace, 3, $z, $innerFace, 9, $z, $dark);
				}
			}
			// Corner wing accents and front sea-lantern strips
			$c->set($wx + 11, 11, 1, $lantern);
			$c->set($wx + 2, 11, 2, $lantern);
			$c->set($wx + 20, 11, 2, $lantern);
			// Wing doorway connecting inward to main hall
			$doorX = $wx + 9;
			$c->fill($doorX, 3, 19, $doorX + 3, 6, 22, $water);
			$c->set($doorX, 7, 19, $lantern);
			$c->set($doorX + 3, 7, 19, $lantern);
		}

		// 5. Interior 5x5x3 room grid (x, z in 9..48, y in 2..14)
		/** @var array<string, array{int, int, int}> $rooms */
		$rooms = [];
		for($gy = 0; $gy < 3; ++$gy){
			$minG = $gy === 2 ? 1 : 0;
			$maxG = $gy === 2 ? 3 : 4;
			for($gx = $minG; $gx <= $maxG; ++$gx){
				for($gz = $minG; $gz <= $maxG; ++$gz){
					$rooms["$gx,$gy,$gz"] = [$gx, $gy, $gz];
					$x0 = 9 + $gx * 8;
					$y0 = 2 + $gy * 4;
					$z0 = 9 + $gz * 8;
					$c->fillHollow($x0, $y0, $z0, $x0 + 7, $y0 + 4, $z0 + 7, $prismarine, $water);
					$this->decorateRoom($c, $x0, $y0, $z0, $random, $bricks, $dark, $lantern);
				}
			}
		}

		// 6. Connected labyrinth via randomized DFS spanning tree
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

		// 7. EntryRoom (2, 0, 0) grand interior framing
		$ex0 = 9 + 2 * 8;
		$c->fill($ex0 + 1, 3, 10, $ex0 + 6, 5, 15, $water);
		foreach([[$ex0 + 1, 10], [$ex0 + 6, 10], [$ex0 + 1, 15], [$ex0 + 6, 15]] as [$px1, $pz1]){
			$c->fill($px1, 3, $pz1, $px1, 5, $pz1, $dark);
			$c->set($px1, 5, $pz1, $lantern);
		}

		// 8. Dual wet-sponge rooms on upper floor gy = 2: (1, 2, 1) and (3, 2, 3)
		foreach([[1, 2, 1], [3, 2, 3]] as [$sgx, $sgy, $sgz]){
			$x0 = 9 + $sgx * 8;
			$y0 = 2 + $sgy * 4;
			$z0 = 9 + $sgz * 8;
			$c->fill($x0 + 1, $y0, $z0 + 1, $x0 + 6, $y0, $z0 + 6, $dark);
			$c->fill($x0 + 1, $y0 + 1, $z0 + 1, $x0 + 6, $y0 + 3, $z0 + 6, $water);
			// Hanging wet sponge cluster from ceiling (y = y0+2..y0+3)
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

		// 9. Central CoreRoom (16x9x16 at x=21..36, y=2..10, z=21..36) with 8-gold vault
		$c->fillHollow(21, 2, 21, 36, 10, 36, $bricks, $water);
		// 4 corner sea-lantern columns
		foreach([[22, 22], [35, 22], [22, 35], [35, 35]] as [$lx, $lz]){
			$c->fill($lx, 3, $lz, $lx, 9, $lz, $dark);
			$c->set($lx, 5, $lz, $lantern);
			$c->set($lx, 8, $lz, $lantern);
		}
		// 4 arched entrances connecting CoreRoom into the surrounding labyrinth
		$c->fill(28, 3, 21, 29, 6, 21, $water);
		$c->fill(28, 3, 36, 29, 6, 36, $water);
		$c->fill(21, 3, 28, 21, 6, 29, $water);
		$c->fill(36, 3, 28, 36, 6, 29, $water);
		// Corner support legs (y = 3..4) under the 4x4x4 dark prismarine vault
		foreach([[27, 27], [30, 27], [27, 30], [30, 30]] as [$vx, $vz]){
			$c->fill($vx, 3, $vz, $vx, 4, $vz, $dark);
		}
		// 4x4x4 dark prismarine vault encasing the 2x2x2 gold core (8 blocks)
		$c->fill(27, 5, 27, 30, 8, 30, $dark);
		$c->fill(28, 6, 28, 29, 7, 29, $gold);

		// 10. Front portico & grand entrance archway leading into EntryRoom
		foreach([23, 32] as $colX){
			$c->fill($colX, 2, 4, $colX + 2, 11, 10, $bricks);
			$c->fill($colX, 6, 4, $colX + 2, 6, 10, $dark);
			$c->fill($colX, 11, 4, $colX + 2, 11, 10, $dark);
			$c->set($colX + 1, 9, 4, $lantern);
		}
		$c->fill(23, 8, 8, 34, 11, 10, $bricks);
		$c->fill(23, 11, 8, 34, 11, 10, $dark);
		$c->fill(27, 2, 8, 30, 6, 13, $water);
		$c->set(26, 7, 8, $lantern);
		$c->set(31, 7, 8, $lantern);

		// 11. Penthouse (x=22..35, y=17..22, z=22..35) with shaft into top floor
		$c->fillHollow(22, 17, 22, 35, 21, 35, $bricks, $water);
		$c->fill(22, 21, 22, 35, 21, 35, $dark);
		$c->fill(24, 22, 24, 33, 22, 33, $dark);
		$c->fill(26, 22, 26, 31, 22, 31, $prismarine);
		// Central 4x4 shaft dropping from penthouse down to gy=2 room
		$c->fill(27, 14, 27, 30, 17, 30, $water);
		// Arched windows on all 4 sides of penthouse
		$c->fill(27, 18, 22, 30, 20, 22, $water);
		$c->fill(27, 18, 35, 30, 20, 35, $water);
		$c->fill(22, 18, 27, 22, 20, 30, $water);
		$c->fill(35, 18, 27, 35, 20, 30, $water);
		// Corner penthouse sea-lantern pillars and crown accents
		foreach([[22, 22], [35, 22], [22, 35], [35, 35]] as [$lx, $lz]){
			$c->fill($lx, 18, $lz, $lx, 20, $lz, $lantern);
		}
		foreach([[24, 24], [33, 24], [24, 33], [33, 33]] as [$lx, $lz]){
			$c->set($lx, 22, $lz, $lantern);
		}

		$rot = $random->nextBoundedInt(4);
		return [new PlacedPiece($c->toTemplate($rot), $px, 39, $pz, PlacedPiece::FLOOD | PlacedPiece::FOUNDATION, $prismarine)];
	}

	private function decorateRoom(PieceCanvas $c, int $x0, int $y0, int $z0, Random $random, int $bricks, int $dark, int $lantern) : void{
		$variant = $random->nextBoundedInt(3);
		if($variant === 0){
			// Central dark prismarine pillar topped with sea lantern
			$c->fill($x0 + 3, $y0 + 1, $z0 + 3, $x0 + 4, $y0 + 3, $z0 + 4, $dark);
			$c->set($x0 + 3, $y0 + 2, $z0 + 3, $lantern);
			$c->set($x0 + 4, $y0 + 2, $z0 + 4, $lantern);
		}elseif($variant === 1){
			// Low stepped plinth with corner sea lanterns
			$c->fill($x0 + 2, $y0 + 1, $z0 + 2, $x0 + 5, $y0 + 1, $z0 + 5, $dark);
			$c->set($x0 + 1, $y0 + 3, $z0 + 1, $lantern);
			$c->set($x0 + 6, $y0 + 3, $z0 + 6, $lantern);
		}else{
			// Corner brick ribs
			foreach([[$x0 + 1, $z0 + 1], [$x0 + 6, $z0 + 1], [$x0 + 1, $z0 + 6], [$x0 + 6, $z0 + 6]] as [$cx, $cz]){
				$c->fill($cx, $y0 + 1, $cz, $cx, $y0 + 3, $cz, $bricks);
			}
			$c->set($x0 + 1, $y0 + 2, $z0 + 1, $lantern);
		}
	}

	private function carveRoomPassage(PieceCanvas $c, int $gx, int $gy, int $gz, int $dx, int $dy, int $dz, int $water, int $dark) : void{
		$x0 = 9 + $gx * 8;
		$y0 = 2 + $gy * 4;
		$z0 = 9 + $gz * 8;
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
