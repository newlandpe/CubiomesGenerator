<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\MineshaftPieceData;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\utils\Random;
use function in_array;
use function max;
use function min;

/** Replays the Java 1.21.1 mineshaft layout and saves its per-piece fields. */
final class MineshaftBuilder extends ProceduralStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$native = $this->native;
		$nativePieces = $native->getStructurePieces("mineshaft", $x, $z, 512);
		if($nativePieces === []){
			return [];
		}

		$biome = $native->getJavaBiomeAt($x + 8, max(self::SEA_LEVEL, $native->getSurfaceHeight($x + 8, $z + 8)), $z + 8);
		$isMesa = in_array($biome, [37, 38, 39, 165, 166, 167], true);
		$layout = MineshaftPiecePlanner::plan(
			$x,
			$z,
			$random,
			$isMesa,
			static fn(int $surfaceX, int $surfaceZ) : int => $native->getSurfaceHeight($surfaceX, $surfaceZ)
		);
		$yOffset = $layout["yOffset"];
		$out = [];

		foreach($nativePieces as $index => $nativePiece){
			$piece = $layout["pieces"][$index] ?? null;
			if($piece === null
				|| $piece["bb0x"] !== $nativePiece["bb0x"] || $piece["bb0y"] !== $nativePiece["bb0y"] || $piece["bb0z"] !== $nativePiece["bb0z"]
				|| $piece["bb1x"] !== $nativePiece["bb1x"] || $piece["bb1y"] !== $nativePiece["bb1y"] || $piece["bb1z"] !== $nativePiece["bb1z"]){
				$piece = [
					"type" => $nativePiece["type"],
					"rotation" => $nativePiece["rotation"],
					"twoFloored" => $nativePiece["bb1y"] - $nativePiece["bb0y"] + 1 > 3,
					"rails" => ($nativePiece["additionalData"] & 1) !== 0,
					"spider" => ($nativePiece["additionalData"] & 2) !== 0,
					"entrances" => [],
				];
			}

			$bx0 = min($nativePiece["bb0x"], $nativePiece["bb1x"]);
			$bx1 = max($nativePiece["bb0x"], $nativePiece["bb1x"]);
			$by0 = min($nativePiece["bb0y"], $nativePiece["bb1y"]) + $yOffset;
			$by1 = max($nativePiece["bb0y"], $nativePiece["bb1y"]) + $yOffset;
			$bz0 = min($nativePiece["bb0z"], $nativePiece["bb1z"]);
			$bz1 = max($nativePiece["bb0z"], $nativePiece["bb1z"]);
			$sx = $bx1 - $bx0 + 1;
			$sz = $bz1 - $bz0 + 1;
			$entrances = [];
			foreach($piece["entrances"] as [$ex0, $ey0, $ez0, $ex1, $ey1, $ez1]){
				$entrances[] = [$ex0, $ey0 + $yOffset, $ez0, $ex1, $ey1 + $yOffset, $ez1];
			}
			$sizeY = $by1 - $by0 + 1;
			if($sx < 1 || $sz < 1 || $sizeY < 1
				|| $by0 < self::OVERWORLD_MIN_Y || $by1 > self::OVERWORLD_MAX_Y){
				continue;
			}

			$chests = [];
			foreach($nativePiece["chests"] as $chest){
				$chests[] = [
					"x" => $chest["x"],
					"z" => $chest["z"],
					"lootTable" => $chest["lootTable"],
					"lootSeed" => $chest["lootSeed"],
				];
			}
			$data = new MineshaftPieceData(
				$x,
				$z,
				$piece["type"],
				$piece["rotation"],
				$by0,
				$by1,
				$isMesa,
				$piece["twoFloored"],
				$piece["rails"],
				$piece["spider"],
				$entrances,
				$chests
			);
			$out[] = new PlacedPiece(new StructureTemplate($sx, $sizeY, $sz, []), $bx0, $by0, $bz0, 0, null, [], $data);
		}

		return $out;
	}
}
