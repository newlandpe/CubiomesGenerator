<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\VanillaDecorationRandom;
use Newlandpe\CubiomesGenerator\structure\VanillaStructureRandom;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\utils\Random;

/** Java 1.21.1 DesertPyramidPiece, with the archaeology cellar below its main BB. */
final class DesertPyramidBuilder extends ProceduralStructureBuilder{

	public function __construct(WorldGenerator $native, private readonly int $worldSeed = 0){
		parent::__construct($native);
	}

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$orientation = $random->nextBoundedInt(4); // north, east, south, west
		$sizeX = ($orientation & 1) === 0 ? 21 : 21;
		$sizeZ = 21;
		$lowest = PHP_INT_MAX;
		for($px = 0; $px < $sizeX; ++$px){
			for($pz = 0; $pz < $sizeZ; ++$pz){
				$lowest = min($lowest, $this->native->getSurfaceHeight($x + $px, $z + $pz) + 1);
			}
		}
		$ground = $lowest - $random->nextBoundedInt(3);

		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();
		$cut = self::state("minecraft:cut_sandstone", VanillaBlocks::SANDSTONE());
		$chiseled = self::state("minecraft:chiseled_sandstone", VanillaBlocks::SANDSTONE());
		$orange = self::state("minecraft:orange_terracotta", VanillaBlocks::STAINED_CLAY());
		$blue = self::state("minecraft:blue_terracotta", VanillaBlocks::STAINED_CLAY());
		$sand = VanillaBlocks::SAND()->getStateId();
		$suspiciousSand = self::state("minecraft:suspicious_sand", VanillaBlocks::SAND());
		$air = Block::EMPTY_STATE_ID;
		$stairs = static fn(string $facing) : int => self::state(
			"minecraft:sandstone_stairs", VanillaBlocks::SANDSTONE(), ["facing" => $facing, "half" => "bottom"]
		);
		$north = $stairs("north");
		$south = $stairs("south");
		$east = $stairs("east");
		$west = $stairs("west");
		$c = new PieceCanvas(21, 29, 21); // local y -14..14, matching the scattered BB's top
		$put = static function(int $px, int $py, int $pz, int $state) use ($c) : void{
			$c->set($px, $py + 14, $pz, $state);
		};
		$box = static function(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $state) use ($c) : void{
			$c->fill($x0, $y0 + 14, $z0, $x1, $y1 + 14, $z1, $state);
		};
		$hollow = static function(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $edge, int $inside) use ($c) : void{
			$c->fillHollow($x0, $y0 + 14, $z0, $x1, $y1 + 14, $z1, $edge, $inside);
		};
		$regionData = [];
		$worldSeed = $this->worldSeed;
		$regionDataAt = static function(int $localX, int $localZ) use (&$regionData, $x, $z, $orientation, $worldSeed, $sandstone, $sand) : array{
			[$offsetX, $offsetZ] = match($orientation){
				0 => [$localX, 20 - $localZ],
				1 => [$localZ, $localX],
				2 => [$localX, $localZ],
				default => [20 - $localZ, $localX],
			};
			$chunkX = ($x + $offsetX) >> 4;
			$chunkZ = ($z + $offsetZ) >> 4;
			$key = $chunkX . ":" . $chunkZ;
			if(!isset($regionData[$key])){
				$random = VanillaDecorationRandom::forWorldGenRegion($worldSeed, $chunkX, $chunkZ);
				$variant = $random->nextBoolean();
				$roof = [];
				for($px = 14; $px <= 18; ++$px){
					for($pz = 11; $pz <= 15; ++$pz){
						$roof[$px . ":" . $pz] = $random->nextFloat() < 0.33000001311302185 ? $sandstone : $sand;
					}
				}
				$regionData[$key] = ["variant" => $variant, "roof" => $roof];
			}
			return $regionData[$key];
		};

		// Foundation layer, nine stepped courses and the two corner towers.
		$box(0, -4, 0, 20, 0, 20, $sandstone);
		for($step = 1; $step <= 9; ++$step){
			$box($step, $step, $step, 20 - $step, $step, 20 - $step, $sandstone);
			$box($step + 1, $step, $step + 1, 19 - $step, $step, 19 - $step, $air);
		}
		$hollow(0, 0, 0, 4, 9, 4, $sandstone, $air);
		$box(1, 10, 1, 3, 10, 3, $sandstone);
		$put(2, 10, 0, $north);
		$put(2, 10, 4, $south);
		$put(0, 10, 2, $east);
		$put(4, 10, 2, $west);
		$hollow(16, 0, 0, 20, 9, 4, $sandstone, $air);
		$box(17, 10, 1, 19, 10, 3, $sandstone);
		$put(18, 10, 0, $north);
		$put(18, 10, 4, $south);
		$put(16, 10, 2, $east);
		$put(20, 10, 2, $west);

		// Front porch and the cut-sandstone arch.
		$hollow(8, 0, 0, 12, 4, 4, $sandstone, $air);
		$box(9, 1, 0, 11, 3, 4, $air);
		foreach([[9, 1], [9, 2], [9, 3], [10, 3], [11, 3], [11, 2], [11, 1]] as [$px, $py]){
			$put($px, $py, 1, $cut);
		}
		$box(4, 1, 1, 8, 3, 3, $sandstone);
		$box(4, 1, 2, 8, 2, 2, $air);
		$box(12, 1, 1, 16, 3, 3, $sandstone);
		$box(12, 1, 2, 16, 2, 2, $air);
		$box(5, 4, 5, 15, 4, 15, $sandstone);
		$box(9, 4, 9, 11, 4, 11, $air);
		foreach([[8, 8], [12, 8], [8, 12], [12, 12]] as [$px, $pz]){
			$box($px, 1, $pz, $px, 3, $pz, $cut);
		}
		$box(1, 1, 5, 4, 4, 11, $sandstone);
		$box(16, 1, 5, 19, 4, 11, $sandstone);
		$box(6, 7, 9, 6, 7, 11, $sandstone);
		$box(14, 7, 9, 14, 7, 11, $sandstone);
		$box(5, 5, 9, 5, 7, 11, $cut);
		$box(15, 5, 9, 15, 7, 11, $cut);
		foreach([[5, 5, 10], [5, 6, 10], [6, 6, 10], [15, 5, 10], [15, 6, 10], [14, 6, 10]] as [$px, $py, $pz]){
			$put($px, $py, $pz, $air);
		}
		$box(2, 4, 4, 2, 6, 4, $air);
		$box(18, 4, 4, 18, 6, 4, $air);
		$put(2, 4, 5, $north);
		$put(2, 3, 4, $north);
		$put(18, 4, 5, $north);
		$put(18, 3, 4, $north);

		// Side galleries and the orange-blue floor design.
		$box(1, 1, 3, 2, 2, 3, $sandstone);
		$box(18, 1, 3, 19, 2, 3, $sandstone);
		$put(1, 1, 2, $sandstone);
		$put(19, 1, 2, $sandstone);
		$slab = self::state("minecraft:sandstone_slab", VanillaBlocks::SANDSTONE());
		$put(1, 2, 2, $slab);
		$put(19, 2, 2, $slab);
		$put(2, 1, 2, $west);
		$put(18, 1, 2, $east);
		$box(4, 3, 5, 4, 3, 17, $sandstone);
		$box(16, 3, 5, 16, 3, 17, $sandstone);
		$box(3, 1, 5, 4, 2, 16, $air);
		$box(15, 1, 5, 16, 2, 16, $air);
		for($pz = 5; $pz <= 17; $pz += 2){
			$put(4, 1, $pz, $cut);
			$put(4, 2, $pz, $chiseled);
			$put(16, 1, $pz, $cut);
			$put(16, 2, $pz, $chiseled);
		}
		foreach([[10, 7], [10, 8], [9, 9], [11, 9], [8, 10], [12, 10], [7, 10], [13, 10], [9, 11], [11, 11], [10, 12], [10, 13]] as [$px, $pz]){
			$put($px, 0, $pz, $orange);
		}
		$put(10, 0, 10, $blue);
		foreach([[0, 0], [20, 0]] as [$tx]){
			$rows = [
				[$cut, $orange, $cut], [$cut, $orange, $cut], [$orange, $chiseled, $orange],
				[$cut, $orange, $cut], [$orange, $chiseled, $orange], [$orange, $orange, $orange], [$cut, $cut, $cut],
			];
			foreach($rows as $rowIndex => $row){
				foreach($row as $column => $state){
					$put($tx, 2 + $rowIndex, 1 + $column, $state);
				}
			}
		}
		foreach([2, 18] as $cx){
			foreach($rows as $rowIndex => $row){
				foreach($row as $column => $state){
					$put($cx - 1 + $column, 2 + $rowIndex, 0, $state);
				}
			}
		}
		$box(8, 4, 0, 12, 6, 0, $cut);
		$put(8, 6, 0, $air);
		$put(12, 6, 0, $air);
		$put(9, 5, 0, $orange);
		$put(10, 5, 0, $chiseled);
		$put(11, 5, 0, $orange);

		// Four chests, the TNT pressure-plate room and its stair access.
		$box(8, -14, 8, 12, -11, 12, $cut);
		$box(8, -10, 8, 12, -10, 12, $chiseled);
		$box(8, -9, 8, 12, -9, 12, $cut);
		$box(8, -8, 8, 12, -1, 12, $sandstone);
		$box(9, -11, 9, 11, -1, 11, $air);
		$put(10, -11, 10, self::state("minecraft:stone_pressure_plate", VanillaBlocks::AIR()));
		$tnt = self::state("minecraft:tnt", VanillaBlocks::SANDSTONE());
		$box(9, -13, 9, 11, -13, 11, $tnt);
		$box(9, -12, 9, 11, -12, 11, $sandstone);
		foreach([[8, 10, 7, 10, $east], [12, 10, 13, 10, $west], [10, 8, 10, 7, $south], [10, 12, 10, 13, $north]] as [$cx, $cz, $ox, $oz, $facing]){
			$put($cx, -11, $cz, $air);
			$put($cx, -10, $cz, $air);
			$put($ox, -10, $oz, $chiseled);
			$put($ox, -11, $oz, $cut);
		}
		foreach([[8, 10, Facing::EAST], [10, 8, Facing::SOUTH], [10, 12, Facing::NORTH], [12, 10, Facing::WEST]] as [$cx, $cz, $facing]){
			$c->setTile($cx, -11 + 14, $cz, VanillaBlocks::CHEST()->setFacing($facing));
		}

		// Archaeology cellar stairs and the room's sand/cut-sandstone pattern.
		$put(13, -1, 17, $west);
		$put(14, -2, 17, $west);
		$put(15, -3, 17, $west);
		$variantAtWest = $regionDataAt(15, 17)["variant"];
		$variantAtEast = $regionDataAt(16, 17)["variant"];
		for($dx = -4; $dx <= 0; ++$dx){
			$put(16 + $dx, 0, 17, $sand);
		}
		$put(14, -1, 17, $sand);
		$put(15, -1, 17, $variantAtWest ? $sand : $sandstone);
		$put(16, -1, 17, $variantAtEast ? $sandstone : $sand);
		$put(15, -2, 17, $sand);
		$put(16, -2, 17, $sandstone);
		$put(16, -3, 17, $sand);
		foreach([[$cut, -3], [$chiseled, -2], [$cut, -1]] as [$state, $py]){
			$box(13, $py, 10, 13, $py, 15, $state);
			$box(19, $py, 10, 19, $py, 15, $state);
			$box(13, $py, 10, 19, $py, 11, $state);
			$box(13, $py, 16, 19, $py, 16, $state);
		}
		for($px = 14; $px <= 18; ++$px){
			for($pz = 11; $pz <= 15; ++$pz){
				$roof = $regionDataAt($px, $pz)["roof"];
				$put($px, 0, $pz, $roof[$px . ":" . $pz]);
			}
		}
		$put(16, -4, 13, $blue);
		foreach([[1, -1], [1, 1], [-1, -1], [-1, 1], [2, 0], [-2, 0], [0, 2], [0, -2]] as [$dx, $dz]){
			$put(16 + $dx, -4, 13 + $dz, $orange);
		}
		$put(19, -4, 13, $orange);
		$put(20, -3, 13, $cut);
		$put(20, -2, 13, $chiseled);
		$put(13, -4, 13, $orange);
		$put(12, -3, 13, $cut);
		$put(12, -2, 13, $chiseled);
		$put(16, -4, 16, $orange);
		$put(16, -4, 10, $orange);
		$put(16, -3, 9, $cut);
		$put(16, -2, 9, $chiseled);

		// Select the scattered suspicious-sand candidates from the archaeology
		// cellar and the collapsed roof. Their positions are randomized per start.
		$positions = [];
		for($py = -3; $py <= -1; ++$py){
			for($px = 14; $px <= 18; ++$px){
				for($pz = 11; $pz <= 15; ++$pz){
					$positions[] = [$px, $py, $pz];
				}
			}
		}
		foreach([[19, 13], [13, 13], [16, 16], [16, 10]] as [$px, $pz]){
			$positions[] = [$px, -3, $pz];
			$positions[] = [$px, -2, $pz];
		}
		usort($positions, static fn(array $a, array $b) : int => [$a[1], $a[2], $a[0]] <=> [$b[1], $b[2], $b[0]]);
		$cellarRandom = VanillaStructureRandom::atPosition($this->worldSeed, $x + 10, $ground + 7, $z + 10);
		for($i = count($positions) - 1; $i > 0; --$i){
			$j = $cellarRandom->nextBoundedInt($i + 1);
			[$positions[$i], $positions[$j]] = [$positions[$j], $positions[$i]];
		}
		$count = 5 + $cellarRandom->nextBoundedInt(3);
		for($i = 0; $i < count($positions); ++$i){
			[$px, $py, $pz] = $positions[$i];
			$put($px, $py, $pz, $i < $count ? $suspiciousSand : $sand);
		}
		[$roofBaseX, $roofBaseZ] = match($orientation){
			0 => [$x + 14, $z + 9],
			1 => [$x + 11, $z + 14],
			2 => [$x + 14, $z + 11],
			default => [$x + 9, $z + 14],
		};
		$roofRandom = VanillaStructureRandom::atPosition($this->worldSeed, $roofBaseX, $ground, $roofBaseZ);
		$roofX = 14 + $roofRandom->nextBoundedInt(5);
		$roofZ = 11 + $roofRandom->nextBoundedInt(5);
		$put($roofX, 0, $roofZ, $suspiciousSand);

		$nativePieces = $this->native->getStructurePieces("desert_pyramid", $x, $z);
		$chests = $nativePieces !== [] ? $nativePieces[0]["chests"] : [];
		$foundation = new PieceCanvas(21, 1, 21);
		$foundation->fill(0, 0, 0, 20, 0, 20, $sandstone);
		return [
			new PlacedPiece($foundation->toLegacyOrientation($orientation), $x, $ground - 5, $z, PlacedPiece::FOUNDATION, $sandstone),
			new PlacedPiece($c->toLegacyOrientation($orientation), $x, $ground - 14, $z, PlacedPiece::CLEAR, null, $chests),
		];
	}
}
