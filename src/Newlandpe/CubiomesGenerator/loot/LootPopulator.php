<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\loot;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use ValueError;
use pocketmine\block\tile\Container;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\utils\Random;
use function count;
use function max;
use function min;
use function range;
use function str_starts_with;
use function substr;


/**
 * Populates structure containers using cubiomes loot tables and deterministic loot seeds.
 */
final class LootPopulator{

	/** @var array<string, string> */
	private const ENCHANTMENT_ALIASES = [
		"vanishing_curse" => "vanishing",
		"binding_curse" => "binding",
	];

	/** @var array<string, string> */
	private const POTION_ALIASES = [
		"instant_health" => "healing",
		"instant_damage" => "harming",
		"speed" => "swiftness",
		"jump_boost" => "leaping",
	];

	/**
	 * @return list<Item>
	 */
	public static function generateItems(string $lootTable, int $lootSeed, int $mcVersion) : array{
		try{
			$entries = WorldGenerator::generateLoot($lootTable, $lootSeed, $mcVersion);
		}catch(ValueError){
			return [];
		}
		$items = [];
		foreach($entries as $entry){
			$item = self::toItem($entry);
			if($item !== null){
				$items[] = $item;
			}
		}
		return $items;
	}

	public static function populate(Container $tile, string $lootTable, int $lootSeed, int $mcVersion) : void{
		self::fill($tile, self::generateItems($lootTable, $lootSeed, $mcVersion), $lootSeed);
	}

	/** Fills a container from a Bedrock loot table of the fetched files, if it exists. */
	public static function populateBedrock(Container $tile, string $lootTable, int $lootSeed) : void{
		$table = StructureLibrary::get()?->lootTable($lootTable);
		if($table !== null){
			self::fill($tile, BedrockLootTable::generate($table, new Random($lootSeed & 0x7fffffff)), $lootSeed);
		}
	}

	/**
	 * Scatters items over the slots of a container.
	 *
	 * @param list<Item> $items
	 */
	private static function fill(Container $tile, array $items, int $lootSeed) : void{
		if($items === []){
			return;
		}

		$inventory = $tile->getInventory();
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

	/**
	 * @param array{item: string, count: int, enchantments: list<array{id: string, level: int}>, effect: ?array{id: string, duration: int}} $entry
	 */
	private static function toItem(array $entry) : ?Item{
		$name = str_starts_with($entry["item"], "minecraft:") ? substr($entry["item"], 10) : $entry["item"];
		$parser = StringToItemParser::getInstance();
		if($name === "book" && $entry["enchantments"] !== []){
			$item = VanillaItems::ENCHANTED_BOOK();
		}elseif($name === "potion" && $entry["effect"] !== null){
			$effId = $entry["effect"]["id"];
			$potionName = self::POTION_ALIASES[$effId] ?? $effId;
			$item = $parser->parse("{$potionName}_potion") ?? $parser->parse($name);
		}else{
			$item = $parser->parse($name);
		}
		if($item === null){
			return null;
		}

		$item->setCount(max(1, min($entry["count"], $item->getMaxStackSize())));
		$enchantParser = StringToEnchantmentParser::getInstance();
		foreach($entry["enchantments"] as $enchData){
			$level = $enchData["level"];
			if($level <= 0){
				continue;
			}
			$id = $enchData["id"];
			$enchantment = $enchantParser->parse($id);
			if($enchantment === null && isset(self::ENCHANTMENT_ALIASES[$id])){
				$enchantment = $enchantParser->parse(self::ENCHANTMENT_ALIASES[$id]);
			}
			if($enchantment !== null){
				$item->addEnchantment(new EnchantmentInstance($enchantment, $level));
			}
		}
		return $item;
	}
}
