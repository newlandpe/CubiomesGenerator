<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\math\Facing;
use function crc32;
use function preg_match;

final class VillageResidentQuery{

	/**
	 * Resolve entity pools separately so they never consume the structure layout RNG.
	 * @param list<PlacedPiece> $pieces
	 * @return \Generator<int, array{int, int, int, string, string, int, bool}>
	 */
	public static function inChunk(int $seed, int $cx, int $cz, array $pieces, StructureLibrary $library) : \Generator{
		$seen = [];
		foreach($pieces as $piece){
			if(($piece->flags & PlacedPiece::TERRAIN) !== 0){
				continue;
			}
			foreach($piece->template->jigsaws as $joint){
				if($joint->front !== Facing::UP || !preg_match('~^(?:minecraft:)?village/[a-z_]+/(?:zombie/)?villagers$~D', $joint->pool)){
					continue;
				}
				$x = $piece->x + $joint->x;
				$y = $piece->y + $joint->y + 1;
				$z = $piece->z + $joint->z;
				$key = "$x:$y:$z";
				if(($x >> 4) !== $cx || ($z >> 4) !== $cz || isset($seen[$key])){
					continue;
				}
				$seen[$key] = true;
				$entries = $library->datapack()?->templatePool($joint->pool)?->elements ?? [];
				$total = 0;
				foreach($entries as $entry){
					$total += $entry->weight;
				}
				if($total === 0){
					continue;
				}
				$roll = crc32("$seed:$key") % $total;
				foreach($entries as $entry){
					$roll -= $entry->weight;
					if($roll >= 0){
						continue;
					}
					if(!$entry->isEmpty && preg_match('~^village/[a-z_]+/(?:zombie/)?villagers/[a-z_]+$~D', $entry->location)){
						$data = $library->template($entry->location)?->resident;
						if($data !== null){
							yield [$x, $y, $z, ...$data];
						}
					}
					break;
				}
			}
		}
	}
}
