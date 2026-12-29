<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function min;

/**
 * Vanilla EndGatewayFeature: 12-block bedrock cage surrounding the gateway
 * position (center left empty as PocketMine has no end_gateway block).
 */
final class EndGatewayBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$fixed = $request->data["fixed"] ?? false;
		if(!$fixed){
			$ground = $this->native->getSurfaceHeight($x + 8, $z + 8);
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
		$c = new PieceCanvas(3, 5, 3);

		// Bottom and top caps
		$c->set(1, 0, 1, $bedrock);
		$c->set(1, 4, 1, $bedrock);

		// Lower and upper 5-block bedrock crosses (y = 1 and y = 3)
		foreach([1, 3] as $y){
			$c->set(1, $y, 1, $bedrock);
			$c->set(0, $y, 1, $bedrock);
			$c->set(2, $y, 1, $bedrock);
			$c->set(1, $y, 0, $bedrock);
			$c->set(1, $y, 2, $bedrock);
		}

		return [new PlacedPiece($c->toTemplate(), $px, $py, $pz)];
	}
}
