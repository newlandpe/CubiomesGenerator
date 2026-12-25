<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;
use function min;

final class FortressBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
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
}
