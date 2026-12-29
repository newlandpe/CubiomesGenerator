<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\VanillaDecorationRandom;
use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\utils\Random;

/** Java 1.21.1 JungleTemplePiece: 12x10x15, including the underground traps. */
final class JungleTempleBuilder extends ProceduralStructureBuilder{

	public function __construct(WorldGenerator $native, private readonly int $worldSeed = 0){
		parent::__construct($native);
	}

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$orientation = $random->nextBoundedInt(4); // north, east, south, west
		$selectorRandom = new VanillaDecorationRandom($this->worldSeed, $x >> 4, $z >> 4, 4, 4);
		$sizeX = ($orientation & 1) === 0 ? 12 : 15;
		$sizeZ = ($orientation & 1) === 0 ? 15 : 12;
		$total = 0;
		for($px = 0; $px < $sizeX; ++$px){
			for($pz = 0; $pz < $sizeZ; ++$pz){
				$total += $this->native->getSurfaceHeight($x + $px, $z + $pz) + 1;
			}
		}
		$ground = intdiv($total, $sizeX * $sizeZ);

		$cobble = VanillaBlocks::COBBLESTONE()->getStateId();
		$mossy = self::state("minecraft:mossy_cobblestone", VanillaBlocks::COBBLESTONE());
		$air = Block::EMPTY_STATE_ID;
		$c = new PieceCanvas(12, 14, 15);
		$put = static function(int $px, int $py, int $pz, int $state) use ($c) : void{
			$c->set($px, $py + 4, $pz, $state);
		};
		$box = static function(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $state) use ($c) : void{
			$c->fill($x0, $y0 + 4, $z0, $x1, $y1 + 4, $z1, $state);
		};
		$stone = static function(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1) use ($c, $selectorRandom, $cobble, $mossy) : void{
			// StructurePiece.generateBox(BlockSelector) iterates y, then x, then z.
			for($py = $y0; $py <= $y1; ++$py){
				for($px = $x0; $px <= $x1; ++$px){
					for($pz = $z0; $pz <= $z1; ++$pz){
						$c->set($px, $py + 4, $pz, $selectorRandom->nextFloat() < 0.4 ? $cobble : $mossy);
					}
				}
			}
		};

		// MossStoneSelector is called for every voxel in this exact order.
		$stone(0, -4, 0, 11, 0, 14);
		foreach([
			[[2, 1, 2], [9, 2, 2]], [[2, 1, 12], [9, 2, 12]],
			[[2, 1, 3], [2, 2, 11]], [[9, 1, 3], [9, 2, 11]],
			[[1, 3, 1], [10, 6, 1]], [[1, 3, 13], [10, 6, 13]],
			[[1, 3, 2], [1, 6, 12]], [[10, 3, 2], [10, 6, 12]],
			[[2, 3, 2], [9, 3, 12]], [[2, 6, 2], [9, 6, 12]],
			[[3, 7, 3], [8, 7, 11]], [[4, 8, 4], [7, 8, 10]],
		] as [[$x0, $y0, $z0], [$x1, $y1, $z1]]){
			$stone($x0, $y0, $z0, $x1, $y1, $z1);
		}

		foreach([
			[[3, 1, 3], [8, 2, 11]], [[4, 3, 6], [7, 3, 9]],
			[[2, 4, 2], [9, 5, 12]], [[4, 6, 5], [7, 6, 9]],
			[[5, 7, 6], [6, 7, 8]], [[5, 1, 2], [6, 2, 2]],
			[[5, 2, 12], [6, 2, 12]], [[5, 5, 1], [6, 5, 1]],
			[[5, 5, 13], [6, 5, 13]],
		] as [[$x0, $y0, $z0], [$x1, $y1, $z1]]){
			$box($x0, $y0, $z0, $x1, $y1, $z1, $air);
		}
		foreach([[1, 5, 5], [10, 5, 5], [1, 5, 9], [10, 5, 9]] as [$px, $py, $pz]){
			$put($px, $py, $pz, $air);
		}

		foreach([0, 14] as $pz){
			foreach([2, 4, 7, 9] as $px){
				$stone($px, 4, $pz, $px, 5, $pz);
			}
		}
		$stone(5, 6, 0, 6, 6, 0);
		foreach([0, 11] as $px){
			for($pz = 2; $pz <= 12; $pz += 2){
				$stone($px, 4, $pz, $px, 5, $pz);
			}
			$stone($px, 6, 5, $px, 6, 5);
			$stone($px, 6, 9, $px, 6, 9);
		}
		foreach([
			[[2, 7, 2], [2, 9, 2]], [[9, 7, 2], [9, 9, 2]],
			[[2, 7, 12], [2, 9, 12]], [[9, 7, 12], [9, 9, 12]],
			[[4, 9, 4], [4, 9, 4]], [[7, 9, 4], [7, 9, 4]],
			[[4, 9, 10], [4, 9, 10]], [[7, 9, 10], [7, 9, 10]],
			[[5, 9, 7], [6, 9, 7]],
		] as [[$x0, $y0, $z0], [$x1, $y1, $z1]]){
			$stone($x0, $y0, $z0, $x1, $y1, $z1);
		}

		$stairs = static fn(string $facing) : int => self::state(
			"minecraft:cobblestone_stairs", VanillaBlocks::OAK_STAIRS(), ["facing" => $facing, "half" => "bottom"]
		);
		$north = $stairs("north");
		$south = $stairs("south");
		$east = $stairs("east");
		$west = $stairs("west");
		foreach([[5, 9, 6, $north], [6, 9, 6, $north], [5, 9, 8, $south], [6, 9, 8, $south]] as [$px, $py, $pz, $state]){
			$put($px, $py, $pz, $state);
		}
		foreach([[4, 0, 0], [5, 0, 0], [6, 0, 0], [7, 0, 0], [4, 1, 8], [4, 2, 9], [4, 3, 10], [7, 1, 8], [7, 2, 9], [7, 3, 10]] as [$px, $py, $pz]){
			$put($px, $py, $pz, $north);
		}
		$stone(4, 1, 9, 4, 1, 9);
		$stone(7, 1, 9, 7, 1, 9);
		$stone(4, 1, 10, 7, 2, 10);
		$stone(5, 4, 5, 6, 4, 5);
		$put(4, 4, 5, $east);
		$put(7, 4, 5, $west);
		for($i = 0; $i < 4; ++$i){
			$put(5, -$i, 6 + $i, $south);
			$put(6, -$i, 6 + $i, $south);
			$box(5, -$i, 7 + $i, 6, -$i, 9 + $i, $air);
		}

		$box(1, -3, 12, 10, -1, 13, $air);
		$box(1, -3, 1, 3, -1, 13, $air);
		$box(1, -3, 1, 9, -1, 5, $air);
		for($pz = 1; $pz <= 13; $pz += 2){
			$stone(1, -3, $pz, 1, -2, $pz);
		}
		for($pz = 2; $pz <= 12; $pz += 2){
			$stone(1, -1, $pz, 3, -1, $pz);
		}
		$stone(2, -2, 1, 5, -2, 1);
		$stone(7, -2, 1, 9, -2, 1);
		$stone(6, -3, 1, 6, -3, 1);
		$stone(6, -1, 1, 6, -1, 1);

		$hook = static fn(string $facing) : int => self::state("minecraft:tripwire_hook", VanillaBlocks::AIR(), ["facing" => $facing, "attached" => "true"]);
		$wireEW = self::state("minecraft:tripwire", VanillaBlocks::AIR(), ["east" => "true", "west" => "true", "attached" => "true"]);
		$wireNS = self::state("minecraft:tripwire", VanillaBlocks::AIR(), ["north" => "true", "south" => "true", "attached" => "true"]);
		$redstoneNS = self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["north" => "side", "south" => "side"]);
		$put(1, -3, 8, $hook("east"));
		$put(4, -3, 8, $hook("west"));
		$put(2, -3, 8, $wireEW);
		$put(3, -3, 8, $wireEW);
		for($pz = 7; $pz >= 2; --$pz){
			$put(5, -3, $pz, $redstoneNS);
		}
		$put(5, -3, 1, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["north" => "side", "west" => "side"]));
		$put(4, -3, 1, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["east" => "side", "west" => "side"]));
		$put(3, -3, 1, $mossy);
		$put(3, -2, 1, self::state("minecraft:dispenser", VanillaBlocks::BARREL(), ["facing" => "north"]));
		$put(3, -2, 2, self::state("minecraft:vine", VanillaBlocks::AIR(), ["south" => "true"]));
		$put(7, -3, 1, $hook("north"));
		$put(7, -3, 5, $hook("south"));
		for($pz = 2; $pz <= 4; ++$pz){
			$put(7, -3, $pz, $wireNS);
		}
		$put(8, -3, 6, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["east" => "side", "west" => "side"]));
		$put(9, -3, 6, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["west" => "side", "south" => "side"]));
		$put(9, -3, 5, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["north" => "side", "south" => "up"]));
		$put(9, -3, 4, $mossy);
		$put(9, -2, 4, $redstoneNS);
		$put(9, -2, 3, self::state("minecraft:dispenser", VanillaBlocks::BARREL(), ["facing" => "west"]));
		$vineEast = self::state("minecraft:vine", VanillaBlocks::AIR(), ["east" => "true"]);
		$put(8, -1, 3, $vineEast);
		$put(8, -2, 3, $vineEast);

		foreach([[9, -3, 2], [8, -3, 1], [4, -3, 5], [5, -2, 5], [5, -1, 5], [6, -3, 5], [7, -2, 5], [7, -1, 5], [8, -3, 5]] as [$px, $py, $pz]){
			$put($px, $py, $pz, $mossy);
		}
		$stone(9, -1, 1, 9, -1, 5);
		$box(8, -3, 8, 10, -1, 10, $air);
		$chiseled = self::state("minecraft:chiseled_stone_bricks", VanillaBlocks::COBBLESTONE());
		$lever = self::state("minecraft:lever", VanillaBlocks::AIR(), ["facing" => "north", "face" => "wall"]);
		for($px = 8; $px <= 10; ++$px){
			$put($px, -2, 11, $chiseled);
			$put($px, -2, 12, $lever);
		}
		$stone(8, -3, 8, 8, -3, 10);
		$stone(10, -3, 8, 10, -3, 10);
		$put(10, -2, 9, $mossy);
		$put(8, -2, 9, $redstoneNS);
		$put(8, -2, 10, $redstoneNS);
		$put(10, -1, 9, self::state("minecraft:redstone_wire", VanillaBlocks::AIR(), ["north" => "side", "south" => "side", "east" => "side", "west" => "side"]));
		$put(9, -2, 8, self::state("minecraft:sticky_piston", VanillaBlocks::STONE(), ["facing" => "up"]));
		$pistonWest = self::state("minecraft:sticky_piston", VanillaBlocks::STONE(), ["facing" => "west"]);
		$put(10, -2, 8, $pistonWest);
		$put(10, -1, 8, $pistonWest);
		$put(10, -2, 10, self::state("minecraft:repeater", VanillaBlocks::AIR(), ["facing" => "north"]));

		foreach([[3, -2, 1, "north"], [9, -2, 3, "west"]] as [$px, $py, $pz, $facing]){
			$c->setTile($px, $py + 4, $pz, self::block("minecraft:dispenser", VanillaBlocks::BARREL(), ["facing" => $facing]));
		}
		$c->setTile(8, -3 + 4, 3, VanillaBlocks::CHEST()->setFacing(Facing::NORTH));
		$c->setTile(9, -3 + 4, 10, VanillaBlocks::CHEST()->setFacing(Facing::NORTH));

		$nativePieces = $this->native->getStructurePieces("jungle_temple", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		return [new PlacedPiece(
			$c->toLegacyOrientation($orientation),
			$x,
			$ground - 4,
			$z,
			PlacedPiece::CLEAR,
			null,
			$chests
		)];
	}
}
