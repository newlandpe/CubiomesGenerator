<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function in_array;
use function max;
use function min;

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
}
