<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;
use function min;

/** Buried treasure chest at exact cubiomes coordinates encased in sand/sandstone. */
final class BuriedTreasureBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$pieces = $native->getStructurePieces("buried_treasure", $x, $z);
		$px = $pieces !== [] ? $pieces[0]["x"] : ($x + 9);
		$pz = $pieces !== [] ? $pieces[0]["z"] : ($z + 9);
		$chests = $pieces !== [] ? $pieces[0]["chests"] : [];
		$py = max(self::OVERWORLD_MIN_Y + 4, min(self::OVERWORLD_MAX_Y - 1, $native->getSurfaceHeight($px, $pz) - 3));

		$sand = VanillaBlocks::SAND()->getStateId();
		$sandstone = VanillaBlocks::SANDSTONE()->getStateId();

		$c = new PieceCanvas(3, 3, 3);
		// encase chest so it never floats exposed in caves or underwater crevices
		$c->fill(0, 0, 0, 2, 0, 2, $sandstone);
		$c->fill(0, 1, 0, 2, 2, 2, $sand);
		$c->setTile(1, 1, 1, VanillaBlocks::CHEST());

		return [new PlacedPiece($c->toTemplate(), $px - 1, $py - 1, $pz - 1, 0, null, $chests)];
	}
}
