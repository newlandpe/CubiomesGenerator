<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function in_array;
use function max;
use function min;

/**
 * Vanilla MineshaftPieces details using PieceCanvas: domed dirt starting room,
 * cross-shaped single/double crossings with column torches, timber-framed
 * stair portals, beam-supported corridors with corner cobwebs and dense spider
 * spawner cocoons, and Mesa dark-oak variant. Chests remain vanilla Chest tiles
 * at exact cubiomes positions.
 */
final class MineshaftBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$nativePieces = $native->getStructurePieces("mineshaft", $x, $z, 128);
		if($nativePieces === []){
			return [];
		}

		$biome = $native->getJavaBiomeAt($x + 8, max(self::SEA_LEVEL, $native->getSurfaceHeight($x + 8, $z + 8)), $z + 8);
		$isMesa = in_array($biome, [37, 38, 39, 165, 166, 167], true);
		$yOffset = $isMesa ? max(-25, $native->getSurfaceHeight($x + 8, $z + 8) - 52) : -25;

		$planks = $isMesa ? VanillaBlocks::DARK_OAK_PLANKS()->getStateId() : VanillaBlocks::OAK_PLANKS()->getStateId();
		$fence = $isMesa ? VanillaBlocks::DARK_OAK_FENCE()->getStateId() : VanillaBlocks::OAK_FENCE()->getStateId();
		$log = $isMesa ? VanillaBlocks::DARK_OAK_LOG()->getStateId() : VanillaBlocks::OAK_LOG()->getStateId();
		$railNS = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "north_south"]);
		$railEW = self::state("minecraft:rail", VanillaBlocks::AIR(), ["shape" => "east_west"]);
		$cobweb = VanillaBlocks::COBWEB()->getStateId();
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

			$c = new PieceCanvas($sx, $ty, $sz);

			if($isRoom){ // MS_ROOM: dirt floor and vaulted domed ceiling
				$c->fill(0, 0, 0, $sx - 1, 0, $sz - 1, $dirt);
				if($ty > 1){
					$c->fill(0, 1, 0, $sx - 1, min(3, $ty - 1), $sz - 1, $air);
				}
				for($ly = 4; $ly < $ty; ++$ly){
					$inset = $ly - 3;
					if($inset <= ($sx - 1) - $inset && $inset <= ($sz - 1) - $inset){
						$c->fill($inset, $ly, $inset, $sx - 1 - $inset, $ly, $sz - 1 - $inset, $air);
					}
				}
			}elseif($p["type"] === 1){ // MS_CROSSING: cross decks + 4 support columns with wall torches
				if($sx >= 3 && $sz >= 3){
					$c->fill(1, 1, 0, $sx - 2, $ty - 1, $sz - 1, $air);
					$c->fill(0, 1, 1, $sx - 1, $ty - 1, $sz - 2, $air);
					$c->fill(1, 0, 0, $sx - 2, 0, $sz - 1, $planks);
					$c->fill(0, 0, 1, $sx - 1, 0, $sz - 2, $planks);
					if($sy >= 7 && $ty > 4){
						$c->fill(1, 4, 0, $sx - 2, 4, $sz - 1, $planks);
						$c->fill(0, 4, 1, $sx - 1, 4, $sz - 2, $planks);
					}
				}else{
					$c->fill(0, 0, 0, $sx - 1, $ty - 1, $sz - 1, $air);
					$c->fill(0, 0, 0, $sx - 1, 0, $sz - 1, $planks);
				}
				foreach([[0, 0], [$sx - 1, 0], [0, $sz - 1], [$sx - 1, $sz - 1]] as [$px, $pz]){
					$c->set($px, 0, $pz, $log);
					if($ty > 1){
						$c->fill($px, 1, $pz, $px, $ty - 1, $pz, $planks);
					}
				}
				if($sx >= 3 && $sz >= 3){
					$torchLevels = $sy >= 7 ? [2, 6] : [2];
					foreach($torchLevels as $tyTorch){
						if($tyTorch >= $ty){
							continue;
						}
						$c->set(1, $tyTorch, 0, $torchEast);
						$c->set($sx - 2, $tyTorch, 0, $torchWest);
						$c->set(1, $tyTorch, $sz - 1, $torchEast);
						$c->set($sx - 2, $tyTorch, $sz - 1, $torchWest);
					}
				}
			}elseif($p["type"] === 3){ // MS_STAIRS: stepped tunnel with timber end portals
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
						$c->fill($lx, $floorY, 0, $lx, $floorY, $sz - 1, $planks);
						$c->fill($lx, $floorY + 1, 0, $lx, $ceilY, $sz - 1, $air);
						if($sx >= 3 && $sz >= 3 && ($i === 0 || $i === $len - 1) && $ceilY >= $floorY + 3){
							$c->fill($lx, $floorY + 1, 0, $lx, $floorY + 2, 0, $fence);
							$c->fill($lx, $floorY + 1, $sz - 1, $lx, $floorY + 2, $sz - 1, $fence);
							$c->fill($lx, $floorY + 3, 0, $lx, $floorY + 3, $sz - 1, $planks);
						}
					}else{
						$lz = $rot === 2 ? $i : ($sz - 1 - $i);
						$c->fill(0, $floorY, $lz, $sx - 1, $floorY, $lz, $planks);
						$c->fill(0, $floorY + 1, $lz, $sx - 1, $ceilY, $lz, $air);
						if($sx >= 3 && $sz >= 3 && ($i === 0 || $i === $len - 1) && $ceilY >= $floorY + 3){
							$c->fill(0, $floorY + 1, $lz, 0, $floorY + 2, $lz, $fence);
							$c->fill($sx - 1, $floorY + 1, $lz, $sx - 1, $floorY + 2, $lz, $fence);
							$c->fill(0, $floorY + 3, $lz, $sx - 1, $floorY + 3, $lz, $planks);
						}
					}
				}
			}else{ // MS_CORRIDOR: beams, corner cobwebs, rails, and cave spider cocoons
				$c->fill(0, 0, 0, $sx - 1, $ty - 1, $sz - 1, $air);
				$c->fill(0, 0, 0, $sx - 1, 0, $sz - 1, $planks);
				$hasRails = ($p["additionalData"] & 1) !== 0;
				$isSpider = ($p["additionalData"] & 2) !== 0;
				if($sx >= 3 && $sy >= 3 && $sz >= 3){
					$beamY = $ty - 1;
					$alongX = $sx >= $sz;
					if($alongX){
						$midZ = $sz >> 1;
						for($lx = 2; $lx < $sx; $lx += 5){
							$c->set($lx, 0, 0, $log);
							$c->set($lx, 0, $sz - 1, $log);
							$c->fill($lx, 1, 0, $lx, $beamY - 1, 0, $fence);
							$c->fill($lx, 1, $sz - 1, $lx, $beamY - 1, $sz - 1, $fence);
							$c->fill($lx, $beamY, 0, $lx, $beamY, $sz - 1, $planks);
							if($random->nextBoundedInt(4) === 0){
								$c->set($lx - 1, $beamY, $midZ, $torchWest);
							}
							if($lx + 1 < $sx && $random->nextBoundedInt(4) === 0){
								$c->set($lx + 1, $beamY, $midZ, $torchEast);
							}
							// Vanilla beam-corner cobwebs along outer walls (never blocking center beam clearance)
							foreach([$lx - 1, $lx + 1] as $wx){
								if($wx >= 0 && $wx < $sx){
									if($random->nextBoundedInt(5) < 2 && $c->get($wx, 2, 0) === $air){
										$c->set($wx, 2, 0, $cobweb);
									}
									if($random->nextBoundedInt(5) < 2 && $c->get($wx, 2, $sz - 1) === $air){
										$c->set($wx, 2, $sz - 1, $cobweb);
									}
								}
							}
						}
						if($hasRails && $railEW !== $air){
							for($lx = 0; $lx < $sx; ++$lx){
								if($random->nextBoundedInt(3) !== 0){
									$c->set($lx, 1, $midZ, $railEW);
								}
							}
						}
					}else{
						$midX = $sx >> 1;
						for($lz = 2; $lz < $sz; $lz += 5){
							$c->set(0, 0, $lz, $log);
							$c->set($sx - 1, 0, $lz, $log);
							$c->fill(0, 1, $lz, 0, $beamY - 1, $lz, $fence);
							$c->fill($sx - 1, 1, $lz, $sx - 1, $beamY - 1, $lz, $fence);
							$c->fill(0, $beamY, $lz, $sx - 1, $beamY, $lz, $planks);
							if($random->nextBoundedInt(4) === 0){
								$c->set($midX, $beamY, $lz - 1, $torchNorth);
							}
							if($lz + 1 < $sz && $random->nextBoundedInt(4) === 0){
								$c->set($midX, $beamY, $lz + 1, $torchSouth);
							}
							foreach([$lz - 1, $lz + 1] as $wz){
								if($wz >= 0 && $wz < $sz){
									if($random->nextBoundedInt(5) < 2 && $c->get(0, 2, $wz) === $air){
										$c->set(0, 2, $wz, $cobweb);
									}
									if($random->nextBoundedInt(5) < 2 && $c->get($sx - 1, 2, $wz) === $air){
										$c->set($sx - 1, 2, $wz, $cobweb);
									}
								}
							}
						}
						if($hasRails && $railNS !== $air){
							for($lz = 0; $lz < $sz; ++$lz){
								if($random->nextBoundedInt(3) !== 0){
									$c->set($midX, 1, $lz, $railNS);
								}
							}
						}
					}

					if($isSpider){
						$midX = $sx >> 1;
						$midZ = $sz >> 1;
						$c->setTile($midX, 1, $midZ, $spawner);
						// Dense 3x3x2 cobweb cocoon (skip spawner itself and any beam-center clearance tile)
						for($dx = -1; $dx <= 1; ++$dx){
							for($dy = 0; $dy <= 1; ++$dy){
								for($dz = -1; $dz <= 1; ++$dz){
									if($dx === 0 && $dy === 0 && $dz === 0){
										continue;
									}
									$wx = $midX + $dx;
									$wy = 1 + $dy;
									$wz = $midZ + $dz;
									if($wy === 2){
										if($alongX && $wz === $midZ && $wx >= 2 && ($wx - 2) % 5 === 0){
											continue;
										}
										if(!$alongX && $wx === $midX && $wz >= 2 && ($wz - 2) % 5 === 0){
											continue;
										}
									}
									if($c->get($wx, $wy, $wz) === $air){
										$c->set($wx, $wy, $wz, $cobweb);
									}
								}
							}
						}
					}elseif($random->nextBoundedInt(2) === 0){
						$rx = $random->nextBoundedInt($sx);
						$rz = $random->nextBoundedInt($sz);
						if($c->get($rx, $beamY, $rz) === $air){
							$c->set($rx, $beamY, $rz, $cobweb);
						}
					}
				}
			}

			// Keep vanilla Chest tiles unchanged at exact cubiomes positions
			foreach($p["chests"] as $ch){
				$lx = max(0, min($sx - 1, $ch["x"] - $bx0));
				$lz = max(0, min($sz - 1, $ch["z"] - $bz0));
				$cy = min(1, $ty - 1);
				if($cy + 1 < $ty && $c->get($lx, $cy + 1, $lz) === $cobweb){
					$c->set($lx, $cy + 1, $lz, $air);
				}
				$c->setTile($lx, $cy, $lz, $chest);
			}

			$out[] = new PlacedPiece($c->toTemplate(), $bx0, $py, $bz0, 0, null, $p["chests"]);
		}

		return $out;
	}
}
