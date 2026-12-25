<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\utils\Random;

/** Lays out one kind of structure. */
interface StructureBuilder{

	/** @return list<PlacedPiece> */
	public function build(StructureRequest $request, Random $random) : array;
}
