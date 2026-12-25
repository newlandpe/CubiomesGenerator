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

final class SwampHutBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$ground = max(self::SEA_LEVEL, $native->getSurfaceHeight($x + 3, $z + 4));
		$spruce = self::state("minecraft:spruce_planks", VanillaBlocks::OAK_PLANKS());
		$log = VanillaBlocks::OAK_LOG()->getStateId();
		$fence = VanillaBlocks::OAK_FENCE()->getStateId();
		$air = Block::EMPTY_STATE_ID;

		$sx = 7;
		$sy = 7;
		$sz = 9;
		$blocks = [];
		$tiles = [];

		foreach([[1, 2], [5, 2], [1, 7], [5, 7]] as [$lx, $lz]){
			self::fillBox($blocks, $sy, $sz, $lx, 0, $lz, $lx, 5, $lz, $log);
		}
		self::fillBox($blocks, $sy, $sz, 1, 2, 1, 5, 2, 7, $spruce);
		self::fillBox($blocks, $sy, $sz, 1, 3, 2, 5, 4, 7, $spruce);
		self::fillBox($blocks, $sy, $sz, 2, 3, 3, 4, 4, 6, $air);
		self::fillBox($blocks, $sy, $sz, 3, 3, 2, 3, 4, 2, $air);
		$blocks[self::idx(1, 4, 4, $sy, $sz)] = $fence;
		$blocks[self::idx(5, 4, 4, $sy, $sz)] = $fence;
		self::fillBox($blocks, $sy, $sz, 0, 5, 1, 6, 5, 8, $spruce);
		self::fillBox($blocks, $sy, $sz, 1, 6, 2, 5, 6, 7, $spruce);
		$blocks[self::idx(2, 3, 6, $sy, $sz)] = self::state("minecraft:cauldron", VanillaBlocks::COBBLESTONE());
		$blocks[self::idx(3, 3, 6, $sy, $sz)] = self::state("minecraft:crafting_table", VanillaBlocks::OAK_PLANKS());
		self::setTile($blocks, $tiles, $sy, $sz, 1, 4, 6, VanillaBlocks::FLOWER_POT());

		return [new PlacedPiece(new StructureTemplate($sx, $sy, $sz, $blocks, $tiles), $x, $ground - 1, $z, PlacedPiece::CLEAR | PlacedPiece::FOUNDATION, $log)];
	}
}
