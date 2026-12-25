<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\source;

use Cubiomes\WorldGenerator;
use function hash;
use function hexdec;
use function substr;


/**
 * Overworld fossils and coral reefs. Fossils come directly from cubiomes
 * (`getFossilsForChunk`); coral reefs are decorations not covered by cubiomes,
 * so each chunk rolls for its own from the seed.
 */
final class Features{

	private const WARM_OCEAN = 44;
	/** one chunk in this many, in a warm ocean */
	private const CORAL_RARITY = 4;

	/**
	 * Features which may reach into the chunk: none is wider than one chunk, so
	 * only the direct neighbours matter.
	 *
	 * @return list<array{type: string, x: int, z: int, y?: int, rotation?: int, fossilIndex?: int, sx?: int, sy?: int, sz?: int, numOreBlocks?: int}>
	 */
	public static function near(WorldGenerator $native, int $seed, int $chunkX, int $chunkZ) : array{
		$out = [];
		foreach($native->getFossilsForChunk($chunkX, $chunkZ) as $fossil){
			$out[] = [
				"type" => $fossil["type"] === "diamond_fossil" ? "deep_fossil" : "fossil",
				"x" => $fossil["x"],
				"z" => $fossil["z"],
				"y" => $fossil["y"],
				"rotation" => $fossil["rotation"],
				"fossilIndex" => $fossil["fossilIndex"],
				"sx" => $fossil["sx"],
				"sy" => $fossil["sy"],
				"sz" => $fossil["sz"],
				"numOreBlocks" => $fossil["numOreBlocks"],
			];
		}
		for($cx = $chunkX - 1; $cx <= $chunkX + 1; ++$cx){
			for($cz = $chunkZ - 1; $cz <= $chunkZ + 1; ++$cz){
				if(hexdec(substr(hash("xxh64", "$seed:feature:coral:$cx:$cz"), 0, 8)) % self::CORAL_RARITY !== 0){
					continue;
				}
				if($native->getJavaBiomeAt(($cx << 4) + 8, 63, ($cz << 4) + 8) === self::WARM_OCEAN){
					$out[] = ["type" => "coral", "x" => $cx << 4, "z" => $cz << 4];
				}
			}
		}
		return $out;
	}
}
