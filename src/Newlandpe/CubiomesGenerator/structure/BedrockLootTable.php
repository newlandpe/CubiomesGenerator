<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\utils\Random;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use function is_array;
use function max;
use function min;
use function str_replace;

/**
 * Rolls the subset of the Bedrock loot table format which village chests use:
 * pools, rolls, weighted "item" and "empty" entries, set_count and set_data.
 */
final class BedrockLootTable{

	/**
	 * @param array<mixed> $table
	 * @return list<Item>
	 */
	public static function generate(array $table, Random $random) : array{
		$items = [];
		foreach($table["pools"] ?? [] as $pool){
			$entries = $pool["entries"] ?? [];
			$total = 0;
			foreach($entries as $entry){
				$total += max(0, (int) ($entry["weight"] ?? 1));
			}
			if($total <= 0){
				continue;
			}
			for($roll = self::range($pool["rolls"] ?? 1, $random); $roll > 0; --$roll){
				$pick = $random->nextBoundedInt($total);
				foreach($entries as $entry){
					$pick -= max(0, (int) ($entry["weight"] ?? 1));
					if($pick < 0){
						$item = self::toItem($entry, $random);
						if($item !== null){
							$items[] = $item;
						}
						break;
					}
				}
			}
		}
		return $items;
	}

	private static function range(mixed $value, Random $random) : int{
		if(!is_array($value)){
			return (int) $value;
		}
		$min = (int) ($value["min"] ?? 0);
		$max = (int) ($value["max"] ?? $min);
		return $max > $min ? $min + $random->nextBoundedInt($max - $min + 1) : $min;
	}

	/** @param array<mixed> $entry */
	private static function toItem(array $entry, Random $random) : ?Item{
		if(($entry["type"] ?? "") !== "item"){
			return null;
		}
		$count = 1;
		$meta = 0;
		foreach($entry["functions"] ?? [] as $function){
			$type = str_replace("minecraft:", "", (string) ($function["function"] ?? ""));
			if($type === "set_count"){
				$count = self::range($function["count"] ?? 1, $random);
			}elseif($type === "set_data"){
				$meta = self::range($function["data"] ?? 0, $random);
			}
		}
		if($count <= 0){
			return null;
		}
		$name = (string) ($entry["name"] ?? "");
		try{
			$data = GlobalItemDataHandlers::getUpgrader()->upgradeItemTypeDataString($name, $meta, 1, null);
			$item = GlobalItemDataHandlers::getDeserializer()->deserializeStack($data);
		}catch(\Exception){
			$item = StringToItemParser::getInstance()->parse(str_replace("minecraft:", "", $name));
		}
		return $item?->setCount(min($count, $item->getMaxStackSize()));
	}
}
