<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;

final class EndIslandBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		if($native->getSurfaceHeight($x + 8, $z + 8) >= 20){
			return [];
		}
		$endStone = VanillaBlocks::END_STONE()->getStateId();
		$maxR = 4 + $random->nextBoundedInt(3);
		$height = $maxR + 1;
		$size = $maxR * 2 + 1;
		$blocks = [];
		for($ly = 0; $ly < $height; ++$ly){
			$r = max(1, (int) ($maxR * ($ly + 1) / $height));
			$r2 = $r * $r;
			for($lx = 0; $lx < $size; ++$lx){
				$dx = $lx - $maxR;
				for($lz = 0; $lz < $size; ++$lz){
					$dz = $lz - $maxR;
					if($dx * $dx + $dz * $dz <= $r2){
						$blocks[self::idx($lx, $ly, $lz, $height, $size)] = $endStone;
					}
				}
			}
		}
		$py = 52 + $random->nextBoundedInt(16);
		return [new PlacedPiece(new StructureTemplate($size, $height, $size, $blocks), $x + 8 - $maxR, $py, $z + 8 - $maxR)];
	}
}
