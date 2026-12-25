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

final class StrongholdBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$nativePieces = $native->getStructurePieces("stronghold", $x, $z, 160);
		if($nativePieces === []){
			return [];
		}
		$yOffset = -54;
		$stoneBricks = self::state("minecraft:stone_bricks", VanillaBlocks::STONE());
		$mossy = self::state("minecraft:mossy_stone_bricks", VanillaBlocks::COBBLESTONE());
		$cracked = self::state("minecraft:cracked_stone_bricks", VanillaBlocks::COBBLESTONE());
		$slab = self::state("minecraft:stone_brick_slab", VanillaBlocks::STONE());
		$stairs = self::state("minecraft:stone_brick_stairs", VanillaBlocks::STONE());
		$bookshelf = self::state("minecraft:bookshelf", VanillaBlocks::OAK_PLANKS());
		$planks = VanillaBlocks::OAK_PLANKS()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$ironBars = self::state("minecraft:iron_bars", VanillaBlocks::COBBLESTONE());
		$ironDoor = self::state("minecraft:iron_door", VanillaBlocks::AIR());
		$cobweb = self::state("minecraft:cobweb", VanillaBlocks::AIR());
		$torch = self::state("minecraft:torch", VanillaBlocks::TORCH());
		$spawner = self::block("minecraft:spawner", VanillaBlocks::STONE());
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
			if($sx < 1 || $sy < 1 || $sz < 1 || $sx > 32 || $sy > 24 || $sz > 32){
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

			//connecting archways on non-filler rooms
			if($p["type"] !== 11 && $sy >= 4){
				self::carveArchways($blocks, $sx, $sy, $sz, 1, $air);
				$blocks[self::idx($sx >> 1, min(2, $sy - 2), $sz >> 1, $sy, $sz)] = $torch;
			}

			switch($p["type"]){
				case 1: //SH_PRISON_HALL
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, 2, 1, 1, 2, min(3, $sy - 2), $sz - 2, $ironBars);
						if($ironDoor !== $air){
							$blocks[self::idx(2, 1, $sz >> 1, $sy, $sz)] = $ironDoor;
						}
					}
					break;
				case 4: //SH_ROOM_CROSSING
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, $sx >> 1, 1, $sz >> 1, $sx >> 1, $sy - 2, $sz >> 1, $stoneBricks);
						$blocks[self::idx(max(1, ($sx >> 1) - 1), 2, $sz >> 1, $sy, $sz)] = $torch;
					}
					break;
				case 5: //SH_STRAIGHT_STAIRS_DOWN
				case 6: //SH_STAIRS_DOWN
					if($sx >= 3 && $sz >= 3 && $sy >= 4){
						$steps = min($sy - 2, max($sx, $sz) - 2);
						for($i = 0; $i < $steps; ++$i){
							$y = 1 + $i;
							if($sx >= $sz){
								self::fillBox($blocks, $sy, $sz, 1 + $i, $y, 1, 1 + $i, $y, $sz - 2, $stairs);
							}else{
								self::fillBox($blocks, $sy, $sz, 1, $y, 1 + $i, $sx - 2, $y, 1 + $i, $stairs);
							}
						}
					}
					break;
				case 8: //SH_CHEST_CORRIDOR
					if($sx >= 3 && $sz >= 3 && $sy >= 3){
						$blocks[self::idx($sx >> 1, 1, $sz >> 1, $sy, $sz)] = $slab;
					}
					break;
				case 9: //SH_LIBRARY
					if($sx >= 5 && $sz >= 5 && $sy >= 4){
						self::fillBox($blocks, $sy, $sz, 1, 1, 1, 1, $sy - 2, $sz - 2, $bookshelf);
						self::fillBox($blocks, $sy, $sz, $sx - 2, 1, 1, $sx - 2, $sy - 2, $sz - 2, $bookshelf);
						if($sy >= 7){
							$mezzY = min(4, $sy - 3);
							self::fillBox($blocks, $sy, $sz, 2, $mezzY, 1, 3, $mezzY, $sz - 2, $planks);
							self::fillBox($blocks, $sy, $sz, $sx - 4, $mezzY, 1, $sx - 3, $mezzY, $sz - 2, $planks);
							self::fillBox($blocks, $sy, $sz, 3, $mezzY + 1, 1, 3, $mezzY + 1, $sz - 2, $fence);
							self::fillBox($blocks, $sy, $sz, $sx - 4, $mezzY + 1, 1, $sx - 4, $mezzY + 1, $sz - 2, $fence);
						}
						if($cobweb !== $air){
							$blocks[self::idx($sx >> 1, $sy - 2, $sz >> 1, $sy, $sz)] = $cobweb;
						}
					}
					break;
				case 10: //SH_PORTAL_ROOM
					if($sx >= 7 && $sz >= 7 && $sy >= 5){
						$cx = $sx >> 1;
						$cz = $sz >> 1;
						$py = min(2, $sy - 2);
						//dais and central lava basin
						self::fillBox($blocks, $sy, $sz, $cx - 2, $py - 1, $cz - 2, $cx + 2, $py - 1, $cz + 2, $stoneBricks);
						self::fillBox($blocks, $sy, $sz, $cx - 1, $py - 1, $cz - 1, $cx + 1, $py - 1, $cz + 1, $lava);
						//side lava troughs
						self::fillBox($blocks, $sy, $sz, 1, 0, $cz - 1, 1, 0, $cz + 1, $lava);
						self::fillBox($blocks, $sy, $sz, $sx - 2, 0, $cz - 1, $sx - 2, 0, $cz + 1, $lava);
						//silverfish spawner on steps
						if($cz - 3 >= 1){
							self::setTile($blocks, $tiles, $sy, $sz, $cx, 1, $cz - 3, $spawner);
						}
						$mask = $p["additionalData"] & 0xfff;
						$frames = [
							[$cx - 1, $cz - 2, "south"], [$cx, $cz - 2, "south"], [$cx + 1, $cz - 2, "south"],
							[$cx + 2, $cz - 1, "west"], [$cx + 2, $cz, "west"], [$cx + 2, $cz + 1, "west"],
							[$cx + 1, $cz + 2, "north"], [$cx, $cz + 2, "north"], [$cx - 1, $cz + 2, "north"],
							[$cx - 2, $cz + 1, "east"], [$cx - 2, $cz, "east"], [$cx - 2, $cz - 1, "east"],
						];
						foreach($frames as $bit => [$fx, $fz, $facing]){
							if($fx < $sx && $fz < $sz){
								$blocks[self::idx($fx, $py, $fz, $sy, $sz)] = self::state(
									"minecraft:end_portal_frame",
									VanillaBlocks::STONE(),
									["facing" => $facing, "eye" => (($mask & (1 << $bit)) !== 0) ? "true" : "false"]
								);
							}
						}
					}
					break;
			}

			foreach($p["chests"] as $c){
				$lx = max(1, min($sx - 2, $c["x"] - $bx0));
				$lz = max(1, min($sz - 2, $c["z"] - $bz0));
				$cy = $p["type"] === 8 && $sy >= 4 ? 2 : min(1, $sy - 1);
				self::setTile($blocks, $tiles, $sy, $sz, $lx, $cy, $lz, $chest);
			}
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $bx0, $by0, $bz0, 0, null, $p["chests"]);
		}
		return $out;
	}
}
