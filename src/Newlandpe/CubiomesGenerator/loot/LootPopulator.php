<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\loot;

use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\block\tile\Container;
use pocketmine\inventory\Inventory;
use pocketmine\item\Item;
use pocketmine\utils\Random;
use function count;
use function range;

/**
 * Populates structure containers using datapack loot tables and deterministic loot seeds.
 */
final class LootPopulator{

	/**
	 * Generates items from the configured Java 1.21 datapack loot table JSON.
	 *
	 * @return list<Item>
	 */
	public static function generateItems(string $lootTable, int $lootSeed) : array{
		$table = StructureLibrary::get()?->lootTable($lootTable);
		if($table === null){
			return [];
		}
		return JavaLootTable::generate($table, new Random($lootSeed & 0x7fffffff));
	}

	public static function populate(Container $tile, string $lootTable, int $lootSeed) : void{
		self::populateInventory($tile->getInventory(), $lootTable, $lootSeed);
	}

	public static function populateInventory(Inventory $inventory, string $lootTable, int $lootSeed) : void{
		self::fill($inventory, self::generateItems($lootTable, $lootSeed), $lootSeed);
	}

	/**
	 * Scatters items over the slots of a container.
	 *
	 * @param list<Item> $items
	 */
	private static function fill(Inventory $inventory, array $items, int $lootSeed) : void{
		if($items === []){
			return;
		}

		$size = $inventory->getSize();
		if($size <= 0){
			return;
		}

		$random = new Random($lootSeed & 0x7fffffff);
		$slots = range(0, $size - 1);
		for($i = $size - 1; $i > 0; --$i){
			$j = $random->nextBoundedInt($i + 1);
			[$slots[$i], $slots[$j]] = [$slots[$j], $slots[$i]];
		}

		$slotCount = count($slots);
		foreach($items as $index => $item){
			if($index >= $slotCount){
				break;
			}
			$inventory->setItem($slots[$index], $item);
		}
	}
}
