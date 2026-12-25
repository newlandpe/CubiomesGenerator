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

final class GeodeBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$radius = 5 + $random->nextBoundedInt(2);
		$size = $radius * 2 + 1;
		$basalt = self::state("minecraft:smooth_basalt", VanillaBlocks::BASALT());
		$calcite = VanillaBlocks::CALCITE()->getStateId();
		$amethyst = self::state("minecraft:amethyst_block", VanillaBlocks::CALCITE());
		$air = Block::EMPTY_STATE_ID;

		$blocks = [];
		$rOuter2 = $radius * $radius;
		$rMid2 = ($radius - 1) * ($radius - 1);
		$rInner2 = ($radius - 2) * ($radius - 2);
		$rCore2 = max(1, ($radius - 3) * ($radius - 3));
		for($lx = 0; $lx < $size; ++$lx){
			$dx = $lx - $radius;
			for($ly = 0; $ly < $size; ++$ly){
				$dy = $ly - $radius;
				for($lz = 0; $lz < $size; ++$lz){
					$dz = $lz - $radius;
					$d2 = $dx * $dx + $dy * $dy + $dz * $dz;
					if($d2 > $rOuter2){
						continue;
					}
					if($d2 > $rMid2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $basalt;
					}elseif($d2 > $rInner2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $calcite;
					}elseif($d2 > $rCore2){
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $amethyst;
					}else{
						$blocks[self::idx($lx, $ly, $lz, $size, $size)] = $air;
					}
				}
			}
		}
		$py = -45 + $random->nextBoundedInt(60);
		return [new PlacedPiece(new StructureTemplate($size, $size, $size, $blocks), $x - $radius, $py, $z - $radius)];
	}
}
