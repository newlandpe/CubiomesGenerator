<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;
use function min;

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
		$chest = VanillaBlocks::CHEST();
		$blocks = [0 => $chest->getStateId()];
		$tiles = [0 => clone $chest];
		return [new PlacedPiece(new StructureTemplate(1, 1, 1, $blocks, $tiles), $px, $py, $pz, 0, null, $chests)];
	}
}
