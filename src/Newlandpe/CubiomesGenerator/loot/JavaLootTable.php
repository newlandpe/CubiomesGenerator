<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\loot;

use Closure;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\item\Durable;
use pocketmine\item\EnchantedBook;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\item\enchantment\AvailableEnchantmentRegistry;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\utils\Random;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use function array_values;
use function count;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;
use function round;
use function str_starts_with;
use function substr;

/**
 * Evaluates both vanilla Java Edition 1.21 (data/minecraft/loot_table/*.json)
 * and legacy Bedrock (loot_tables/*.json) loot table JSON files.
 */
final class JavaLootTable{

	private const MAX_DEPTH = 4;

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
	 * @param array<mixed>                                 $table
	 * @param (Closure(string) : ?array<mixed>)|null       $tableResolver
	 * @return list<Item>
	 */
	public static function generate(array $table, Random $random, ?Closure $tableResolver = null, int $depth = 0) : array{
		if($depth > self::MAX_DEPTH){
			return [];
		}
		$items = [];
		$pools = $table["pools"] ?? [];
		if(!is_array($pools)){
			return [];
		}
		foreach($pools as $pool){
			if(!is_array($pool)){
				continue;
			}
			if(!self::checkConditions($pool["conditions"] ?? null, $random)){
				continue;
			}
			$entries = $pool["entries"] ?? [];
			if(!is_array($entries) || $entries === []){
				continue;
			}
			$total = 0;
			foreach($entries as $entry){
				if(is_array($entry)){
					$total += max(0, is_int($entry["weight"] ?? null) ? $entry["weight"] : 1);
				}
			}
			if($total <= 0){
				continue;
			}
			$poolFunctions = is_array($pool["functions"] ?? null) ? $pool["functions"] : [];
			$rolls = max(0, self::evalCount($pool["rolls"] ?? 1, $random));
			for($r = 0; $r < $rolls; ++$r){
				$pick = $random->nextBoundedInt($total);
				foreach($entries as $entry){
					if(!is_array($entry)){
						continue;
					}
					$pick -= max(0, is_int($entry["weight"] ?? null) ? $entry["weight"] : 1);
					if($pick >= 0){
						continue;
					}
					if(!self::checkConditions($entry["conditions"] ?? null, $random)){
						break;
					}
					$type = is_string($entry["type"] ?? null) ? self::stripNamespace($entry["type"]) : "";
					if($type === "empty"){
						break;
					}
					if($type === "loot_table"){
						$subName = $entry["value"] ?? ($entry["name"] ?? null);
						if(is_string($subName) && $subName !== ""){
							$subTable = $tableResolver !== null
								? $tableResolver($subName)
								: StructureLibrary::get()?->lootTable($subName);
							if(is_array($subTable)){
								foreach(self::generate($subTable, $random, $tableResolver, $depth + 1) as $subItem){
									$items[] = $subItem;
								}
							}
						}
						break;
					}
					if($type === "item"){
						$item = self::buildItem($entry, $poolFunctions, $random);
						if($item !== null){
							$items[] = $item;
						}
					}
					break;
				}
			}
		}
		return $items;
	}

	/**
	 * @param array<mixed> $entry
	 * @param array<mixed> $poolFunctions
	 */
	private static function buildItem(array $entry, array $poolFunctions, Random $random) : ?Item{
		$rawName = is_string($entry["name"] ?? null) ? $entry["name"] : "";
		if($rawName === ""){
			return null;
		}
		$name = self::stripNamespace($rawName);
		$count = 1;
		$meta = 0;
		$potionId = null;
		$damageFraction = null;
		/** @var list<array<mixed>> $enchantFns */
		$enchantFns = [];

		$entryFunctions = is_array($entry["functions"] ?? null) ? $entry["functions"] : [];
		foreach([$entryFunctions, $poolFunctions] as $fnList){
			foreach($fnList as $fn){
				if(!is_array($fn) || !self::checkConditions($fn["conditions"] ?? null, $random)){
					continue;
				}
				$fnName = is_string($fn["function"] ?? null) ? self::stripNamespace($fn["function"]) : "";
				switch($fnName){
					case "set_count":
						$val = self::evalCount($fn["count"] ?? 1, $random);
						$count = ($fn["add"] ?? false) === true ? $count + $val : $val;
						break;
					case "set_data":
						$meta = self::evalCount($fn["data"] ?? 0, $random);
						break;
					case "set_potion":
						if(is_string($fn["id"] ?? null) && $fn["id"] !== ""){
							$potionId = self::stripNamespace($fn["id"]);
						}
						break;
					case "set_damage":
						$damageFraction = max(0.0, min(1.0, self::evalFloat($fn["damage"] ?? 1.0, $random)));
						break;
					case "enchant_randomly":
					case "enchant_with_levels":
					case "set_enchantments":
						$enchantFns[] = $fn;
						break;
				}
			}
		}

		if($count <= 0){
			return null;
		}

		$parser = StringToItemParser::getInstance();
		$item = null;
		if($name === "book" && $enchantFns !== []){
			$item = VanillaItems::ENCHANTED_BOOK();
		}elseif($potionId !== null && ($name === "potion" || $name === "splash_potion" || $name === "lingering_potion" || $name === "tipped_arrow")){
			$aliased = self::POTION_ALIASES[$potionId] ?? $potionId;
			$base = $aliased;
			if(str_starts_with($base, "strong_")){
				$base = substr($base, 7);
			}elseif(str_starts_with($base, "long_")){
				$base = substr($base, 5);
			}
			$base = self::POTION_ALIASES[$base] ?? $base;
			$item = $parser->parse("{$aliased}_{$name}")
				?? $parser->parse("{$base}_{$name}")
				?? $parser->parse($name);
		}elseif($meta !== 0){
			try{
				$data = GlobalItemDataHandlers::getUpgrader()->upgradeItemTypeDataString($rawName, $meta, 1, null);
				$item = GlobalItemDataHandlers::getDeserializer()->deserializeStack($data);
			}catch(\Exception){
				$item = $parser->parse($name);
			}
		}else{
			$item = $parser->parse($name);
			if($item === null){
				try{
					$data = GlobalItemDataHandlers::getUpgrader()->upgradeItemTypeDataString($rawName, 0, 1, null);
					$item = GlobalItemDataHandlers::getDeserializer()->deserializeStack($data);
				}catch(\Exception){
					return null;
				}
			}
		}

		if($item === null){
			return null;
		}

		if($damageFraction !== null && $item instanceof Durable){
			$maxDur = $item->getMaxDurability();
			if($maxDur > 0){
				$item->setDamage(max(0, min($maxDur - 1, (int) round((1.0 - $damageFraction) * $maxDur))));
			}
		}

		foreach($enchantFns as $fn){
			$fnName = is_string($fn["function"] ?? null) ? self::stripNamespace($fn["function"]) : "";
			if($fnName === "enchant_randomly"){
				$pool = self::compatibleEnchantments($item, $fn["options"] ?? null);
				if($pool !== []){
					$ench = $pool[$random->nextBoundedInt(count($pool))];
					$level = 1 + $random->nextBoundedInt(max(1, $ench->getMaxLevel()));
					$item->addEnchantment(new EnchantmentInstance($ench, $level));
				}
			}elseif($fnName === "enchant_with_levels"){
				$pool = self::compatibleEnchantments($item, $fn["options"] ?? null);
				if($pool !== []){
					$levels = max(1, self::evalCount($fn["levels"] ?? 20, $random));
					$numEnch = 1 + $random->nextBoundedInt(min(3, count($pool)));
					$used = [];
					for($i = 0; $i < $numEnch; ++$i){
						$ench = $pool[$random->nextBoundedInt(count($pool))];
						$eid = spl_object_id($ench);
						if(isset($used[$eid])){
							continue;
						}
						$used[$eid] = true;
						$maxLvl = max(1, $ench->getMaxLevel());
						$scaled = max(1, min($maxLvl, (int) round(($levels / 30.0) * $maxLvl) + $random->nextBoundedInt(2) - 1));
						$item->addEnchantment(new EnchantmentInstance($ench, $scaled));
					}
				}
			}elseif($fnName === "set_enchantments" && is_array($fn["enchantments"] ?? null)){
				$enchParser = StringToEnchantmentParser::getInstance();
				foreach($fn["enchantments"] as $rawId => $lvlSpec){
					if(!is_string($rawId)){
						continue;
					}
					$id = self::stripNamespace($rawId);
					$ench = $enchParser->parse($id) ?? (isset(self::ENCHANTMENT_ALIASES[$id]) ? $enchParser->parse(self::ENCHANTMENT_ALIASES[$id]) : null);
					$lvl = self::evalCount($lvlSpec, $random);
					if($ench !== null && $lvl > 0){
						$item->addEnchantment(new EnchantmentInstance($ench, $lvl));
					}
				}
			}
		}

		$item->setCount(max(1, min($count, $item->getMaxStackSize())));
		return $item;
	}

	/** @return list<Enchantment> */
	private static function compatibleEnchantments(Item $item, mixed $options) : array{
		$enchParser = StringToEnchantmentParser::getInstance();
		if(is_string($options) && !str_starts_with($options, "#")){
			$id = self::stripNamespace($options);
			$ench = $enchParser->parse($id) ?? (isset(self::ENCHANTMENT_ALIASES[$id]) ? $enchParser->parse(self::ENCHANTMENT_ALIASES[$id]) : null);
			return $ench !== null ? [$ench] : [];
		}
		if(is_array($options)){
			$out = [];
			foreach($options as $rawId){
				if(!is_string($rawId)){
					continue;
				}
				$id = self::stripNamespace($rawId);
				$ench = $enchParser->parse($id) ?? (isset(self::ENCHANTMENT_ALIASES[$id]) ? $enchParser->parse(self::ENCHANTMENT_ALIASES[$id]) : null);
				if($ench !== null){
					$out[] = $ench;
				}
			}
			if($out !== []){
				return $out;
			}
		}
		if(!$item instanceof EnchantedBook){
			$primary = AvailableEnchantmentRegistry::getInstance()->getPrimaryEnchantmentsForItem($item);
			if($primary !== []){
				return array_values($primary);
			}
		}
		return array_values(VanillaEnchantments::getAll());
	}

	private static function checkConditions(mixed $conditions, Random $random) : bool{
		if(!is_array($conditions)){
			return true;
		}
		foreach($conditions as $cond){
			if(!is_array($cond)){
				continue;
			}
			$type = is_string($cond["condition"] ?? null) ? self::stripNamespace($cond["condition"]) : "";
			if($type === "random_chance"){
				$chance = is_float($cond["chance"] ?? null) || is_int($cond["chance"] ?? null) ? (float) $cond["chance"] : 1.0;
				if($random->nextFloat() >= $chance){
					return false;
				}
			}
		}
		return true;
	}

	private static function evalCount(mixed $spec, Random $random) : int{
		if(is_int($spec) || is_float($spec)){
			return (int) $spec;
		}
		if(!is_array($spec)){
			return 0;
		}
		$type = is_string($spec["type"] ?? null) ? self::stripNamespace($spec["type"]) : "";
		if($type === "constant"){
			return (int) ($spec["value"] ?? 0);
		}
		if($type === "binomial"){
			$n = max(0, (int) ($spec["n"] ?? 0));
			$p = is_float($spec["p"] ?? null) || is_int($spec["p"] ?? null) ? (float) $spec["p"] : 0.0;
			$hits = 0;
			for($i = 0; $i < $n; ++$i){
				if($random->nextFloat() < $p){
					++$hits;
				}
			}
			return $hits;
		}
		if(isset($spec["min"]) || isset($spec["max"])){
			$min = (int) round((float) ($spec["min"] ?? 0));
			$max = (int) round((float) ($spec["max"] ?? $min));
			return $max > $min ? $min + $random->nextBoundedInt($max - $min + 1) : $min;
		}
		if(isset($spec["value"])){
			return (int) $spec["value"];
		}
		return 0;
	}

	private static function evalFloat(mixed $spec, Random $random) : float{
		if(is_float($spec) || is_int($spec)){
			return (float) $spec;
		}
		if(!is_array($spec)){
			return 0.0;
		}
		$type = is_string($spec["type"] ?? null) ? self::stripNamespace($spec["type"]) : "";
		if($type === "constant"){
			return (float) ($spec["value"] ?? 0.0);
		}
		if(isset($spec["min"]) || isset($spec["max"])){
			$min = (float) ($spec["min"] ?? 0.0);
			$max = (float) ($spec["max"] ?? $min);
			return $max > $min ? $min + $random->nextFloat() * ($max - $min) : $min;
		}
		return 0.0;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
