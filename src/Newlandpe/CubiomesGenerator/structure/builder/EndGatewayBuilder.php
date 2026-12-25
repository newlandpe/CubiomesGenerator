<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function min;

final class EndGatewayBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$fixed = $request->data["fixed"] ?? false;
		if(!$fixed){
			$ground = $native->getSurfaceHeight($x + 8, $z + 8);
			if($ground < 50){
				return [];
			}
			$px = $x + 7;
			$pz = $z + 7;
			$py = min(self::NETHER_END_MAX_Y - 5, $ground + 10);
		}else{
			$px = $x - 1;
			$pz = $z - 1;
			$py = 75;
		}
		$bedrock = VanillaBlocks::BEDROCK()->getStateId();
		$blocks = [];
		$sy = 5;
		$sz = 3;
		$blocks[self::idx(1, 0, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 4, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(0, 1, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(2, 1, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 1, 0, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 1, 2, $sy, $sz)] = $bedrock;
		$blocks[self::idx(0, 3, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(2, 3, 1, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 3, 0, $sy, $sz)] = $bedrock;
		$blocks[self::idx(1, 3, 2, $sy, $sz)] = $bedrock;
		return [new PlacedPiece(new StructureTemplate(3, $sy, $sz, $blocks), $px, $py, $pz)];
	}
}
