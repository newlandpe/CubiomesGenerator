<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function max;
use function min;

final class RuinedPortalNetherBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$variant = $this->native->getStructureVariant("ruined_portal_n", $x, $z);
		if($variant !== null){
			$giant = $variant["giant"];
			$idx = $giant ? max(1, min(3, $variant["start"])) : max(1, min(10, $variant["start"]));
			$rotation = $variant["rotation"] & 3;
			$mirror = $variant["mirror"];
		}else{
			$giant = $random->nextFloat() < 0.05;
			$idx = $giant ? (1 + $random->nextBoundedInt(3)) : (1 + $random->nextBoundedInt(10));
			$rotation = $random->nextBoundedInt(4);
			$mirror = $random->nextFloat() >= 0.5;
		}
		$template = $this->template("ruined_portal/" . ($giant ? "giant_portal_$idx" : "portal_$idx"));
		if($template === null){
			return [];
		}

		$setup = ["replace_with_blackstone" => true, "mossiness" => 0.0];
		$rawSetups = $this->library?->datapack()?->structure("ruined_portal_nether")?->raw["setups"] ?? null;
		if(is_array($rawSetups) && isset($rawSetups[0]) && is_array($rawSetups[0])){
			$first = $rawSetups[0];
			$setup = [
				"replace_with_blackstone" => isset($first["replace_with_blackstone"]) && is_bool($first["replace_with_blackstone"]) ? $first["replace_with_blackstone"] : true,
				"mossiness" => (isset($first["mossiness"]) && (is_float($first["mossiness"]) || is_int($first["mossiness"]))) ? (float) $first["mossiness"] : 0.0,
			];
		}
		$template = RuinedPortalBuilder::applyPortalSetup($template, $setup, $random);

		if($mirror){
			$template = $template->mirrored(false);
		}
		$template = $template->rotated($rotation);
		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$py = max(32, min(100, $this->surface($x + 8, $z + 8)));
		return [new PlacedPiece($template, $px, $py, $pz, PlacedPiece::KEEP_AIR | PlacedPiece::FOUNDATION, VanillaBlocks::NETHERRACK()->getStateId(), $this->collectChests("ruined_portal_n", $x, $z))];
	}
}
