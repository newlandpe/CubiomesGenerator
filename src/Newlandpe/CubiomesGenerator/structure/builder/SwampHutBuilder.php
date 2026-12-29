<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;

/** Java 1.21.1 SwampHutPiece: scattered-feature dimensions are 7x7x9. */
final class SwampHutBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$orientation = $random->nextBoundedInt(4); // north, east, south, west
		$sizeX = ($orientation & 1) === 0 ? 7 : 9;
		$sizeZ = ($orientation & 1) === 0 ? 9 : 7;
		$total = 0;
		for($px = 0; $px < $sizeX; ++$px){
			for($pz = 0; $pz < $sizeZ; ++$pz){
				$total += $this->native->getSurfaceHeight($x + $px, $z + $pz) + 1;
			}
		}
		$ground = intdiv($total, $sizeX * $sizeZ);

		$spruce = self::state("minecraft:spruce_planks", VanillaBlocks::OAK_PLANKS());
		$log = self::state("minecraft:oak_log", VanillaBlocks::OAK_LOG(), ["axis" => "y"]);
		$fence = self::state("minecraft:oak_fence", VanillaBlocks::OAK_FENCE());
		$air = Block::EMPTY_STATE_ID;
		$stair = static fn(string $facing, string $shape = "straight") : int => self::state(
			"minecraft:spruce_stairs",
			VanillaBlocks::OAK_STAIRS(),
			["facing" => $facing, "half" => "bottom", "shape" => $shape]
		);

		$c = new PieceCanvas(7, 7, 9);
		$c->fill(1, 1, 1, 5, 1, 7, $spruce);
		$c->fill(2, 1, 0, 4, 1, 0, $spruce);

		// Planks, doorway, rear wall and the two side walls from SwampHutPiece.
		$c->fill(1, 2, 3, 1, 3, 6, $spruce);
		$c->fill(5, 2, 3, 5, 3, 6, $spruce);
		$c->fill(2, 2, 7, 4, 3, 7, $spruce);
		$c->fill(2, 2, 2, 3, 3, 2, $spruce);
		$c->set(1, 3, 4, $air);
		$c->set(5, 3, 4, $air);
		$c->set(5, 3, 5, $air);

		// Four oak-log corner posts continue below the hut floor. The short
		// above-ground portions are part of the structure template itself.
		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			$c->fill($lx, 0, $lz, $lx, 3, $lz, $log);
		}
		$c->set(2, 3, 2, $fence);
		$c->set(3, 3, 7, $fence);
		$c->set(1, 3, 5, self::state("minecraft:potted_red_mushroom", VanillaBlocks::FLOWER_POT()));
		$c->set(3, 2, 6, VanillaBlocks::CRAFTING_TABLE()->getStateId());
		$c->set(4, 2, 6, VanillaBlocks::CAULDRON()->getStateId());
		$c->set(1, 2, 1, $fence);
		$c->set(5, 2, 1, $fence);

		// Flat ceiling with the vanilla four-sided stair eave and corner shapes.
		$c->fill(1, 4, 2, 5, 4, 7, $spruce);
		$c->fill(0, 4, 1, 6, 4, 1, $stair("north"));
		$c->fill(0, 4, 2, 0, 4, 7, $stair("east"));
		$c->fill(6, 4, 2, 6, 4, 7, $stair("west"));
		$c->fill(0, 4, 8, 6, 4, 8, $stair("south"));
		$c->set(0, 4, 1, $stair("north", "outer_right"));
		$c->set(6, 4, 1, $stair("north", "outer_left"));
		$c->set(0, 4, 8, $stair("south", "outer_left"));
		$c->set(6, 4, 8, $stair("south", "outer_right"));

		$pieces = [new PlacedPiece(
			$c->toLegacyOrientation($orientation),
			$x,
			$ground,
			$z,
			PlacedPiece::CLEAR,
			$log
		)];
		$supportMinY = PHP_INT_MAX;
		$supportHeights = [];
		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			[$wx, $wz] = match($orientation){
				0 => [$x + $lx, $z + 8 - $lz],
				1 => [$x + $lz, $z + $lx],
				2 => [$x + $lx, $z + $lz],
				default => [$x + 8 - $lz, $z + $lx],
			};
			$surface = $this->native->getSurfaceHeight($wx, $wz);
			$supportHeights[] = [$lx, $lz, $surface + 1];
			$supportMinY = min($supportMinY, $surface + 1);
		}
		$supportHeight = max(1, $ground - $supportMinY);
		$supports = new PieceCanvas(7, $supportHeight, 9);
		foreach($supportHeights as [$lx, $lz, $firstAir]){
			for($worldY = $firstAir; $worldY < $ground; ++$worldY){
				$supports->set($lx, $worldY - $supportMinY, $lz, $log);
			}
		}
		if($supportMinY < $ground){
			$pieces[] = new PlacedPiece($supports->toLegacyOrientation($orientation), $x, $supportMinY, $z);
		}
		return $pieces;
	}
}
