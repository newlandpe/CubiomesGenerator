<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\builder\mansion\MansionLayout;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function min;

final class MansionBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$rotation = $random->nextBoundedInt(4);
		$ox = $x + 7;
		$oz = $z + 7;
		//as in vanilla: stand on the lowest of four points, and not in water
		[$dx, $dz] = [[5, 5], [-5, 5], [-5, -5], [5, -5]][$rotation];
		$ground = min($this->surface($ox, $oz), $this->surface($ox + $dx, $oz),
			$this->surface($ox, $oz + $dz), $this->surface($ox + $dx, $oz + $dz));
		if($ground < 60){
			return [];
		}
		$foundation = VanillaBlocks::COBBLESTONE()->getStateId();
		$pieces = [];
		foreach(MansionLayout::generate($random, $rotation) as [$name, $px, $py, $pz, $turns, $mirror]){
			$template = $this->template("woodland_mansion/$name");
			if($template === null){
				return []; //half a mansion is worse than none
			}
			//the far corner, mirrored and turned about the origin like every block
			[$fx, $fz] = [$template->sizeX - 1, $template->sizeZ - 1];
			if($mirror !== null){
				$template = $template->mirrored($mirror);
				$mirror ? $fx = -$fx : $fz = -$fz;
			}
			[$fx, $fz] = match($turns){
				0 => [$fx, $fz],
				1 => [-$fz, $fx],
				2 => [-$fx, -$fz],
				default => [$fz, -$fx],
			};
			$flags = PlacedPiece::CLEAR | ($py === 0 ? PlacedPiece::FOUNDATION : 0);
			$pieces[] = new PlacedPiece($template->rotated($turns), $ox + $px + min(0, $fx), $ground + 1 + $py,
				$oz + $pz + min(0, $fz), $flags, $foundation);
		}
		return $pieces;
	}
}
