<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;

/** Vanilla SwampHutPiece (7x7x9) with stilts, spruce stair roof, interior props, and rotation. */
final class SwampHutBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$ground = max(self::SEA_LEVEL, $this->native->getSurfaceHeight($x + 3, $z + 4));
		$rotation = $random->nextBoundedInt(4);

		$spruce = self::state("minecraft:spruce_planks", VanillaBlocks::OAK_PLANKS());
		$log = VanillaBlocks::OAK_LOG()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$stairsSouth = self::state("minecraft:spruce_stairs", VanillaBlocks::OAK_PLANKS(), ["facing" => "south", "half" => "bottom"]);
		$stairsNorth = self::state("minecraft:spruce_stairs", VanillaBlocks::OAK_PLANKS(), ["facing" => "north", "half" => "bottom"]);
		$stairsEast = self::state("minecraft:spruce_stairs", VanillaBlocks::OAK_PLANKS(), ["facing" => "east", "half" => "bottom"]);
		$stairsWest = self::state("minecraft:spruce_stairs", VanillaBlocks::OAK_PLANKS(), ["facing" => "west", "half" => "bottom"]);
		$air = Block::EMPTY_STATE_ID;

		$c = new PieceCanvas(7, 7, 9);

		// 4 oak log stilts (extended down to terrain by FOUNDATION flag)
		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			$c->fill($lx, 0, $lz, $lx, 3, $lz, $log);
		}

		// spruce floor and front porch entry step
		$c->fill(1, 1, 1, 5, 1, 7, $spruce);
		$c->fill(2, 1, 0, 4, 1, 0, $spruce);

		// hollow spruce walls preserving corner logs
		$c->fillHollow(1, 2, 2, 5, 3, 7, $spruce, $air);
		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			$c->fill($lx, 2, $lz, $lx, 3, $lz, $log);
		}

		// front doorway and windows
		$c->fill(2, 2, 2, 2, 3, 2, $air);
		$c->set(3, 3, 2, $air);
		$c->set(1, 3, 4, $fence);
		$c->set(5, 3, 4, $fence);
		// front porch corner fence posts
		$c->fill(1, 2, 1, 1, 3, 1, $fence);
		$c->fill(5, 2, 1, 5, 3, 1, $fence);

		// flat ceiling and sloped spruce stair eaves on all four sides
		$c->fill(1, 4, 2, 5, 4, 7, $spruce);
		$c->fill(0, 4, 1, 6, 4, 1, $stairsSouth);
		$c->fill(0, 4, 8, 6, 4, 8, $stairsNorth);
		$c->fill(0, 4, 2, 0, 4, 7, $stairsEast);
		$c->fill(6, 4, 2, 6, 4, 7, $stairsWest);
		// upper roof ridge cap
		$c->fill(1, 5, 2, 5, 5, 7, $spruce);
		$c->fill(2, 6, 3, 4, 6, 6, $spruce);

		// interior props: cauldron, crafting table, potted red mushroom
		$c->set(4, 2, 6, VanillaBlocks::CAULDRON()->getStateId());
		$c->set(3, 2, 6, VanillaBlocks::CRAFTING_TABLE()->getStateId());
		$c->setTile(1, 3, 5, VanillaBlocks::FLOWER_POT()->setPlant(VanillaBlocks::RED_MUSHROOM()));

		return [new PlacedPiece(
			$c->toTemplate($rotation),
			$x,
			$ground - 1,
			$z,
			PlacedPiece::CLEAR | PlacedPiece::FOUNDATION,
			$log
		)];
	}
}
