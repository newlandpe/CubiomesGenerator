<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use Newlandpe\CubiomesGenerator\structure\jigsaw\Jigsaw;
use pocketmine\block\Block;
use pocketmine\block\BrewingStand;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\math\Facing;
use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use function count;
use function explode;
use function file_get_contents;
use function max;
use function min;
use function preg_match;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function substr;
use function zlib_decode;

/**
 * Reads .nbt (Java structure format, big-endian, usually gzipped) templates.
 */
final class TemplateLoader{

	private const MAX_BYTES = 64 * 1024 * 1024;
	private const MAX_AXIS = 512;
	private const MAX_VOLUME = 4 * 1024 * 1024;
	private const MAX_DEPTH = 64;

	/** @throws TemplateException */
	public static function load(string $path) : StructureTemplate{
		$data = @file_get_contents($path);
		if($data === false || $data === ""){
			throw new TemplateException("Cannot read $path");
		}
		try{
			return self::parseJava($data);
		}catch(TemplateException $e){
			throw $e;
		}catch(\Exception $e){
			//NBT decoding, unexpected tag types and block state errors
			throw new TemplateException("$path: " . $e->getMessage(), 0, $e);
		}
	}

	private static function inflate(string $data) : string{
		$result = @zlib_decode($data, self::MAX_BYTES);
		return $result !== false ? $result : throw new TemplateException("Corrupt or oversized compressed data");
	}

	/** @return array{int, int, int} */
	private static function size(ListTag $tag) : array{
		$v = [];
		foreach($tag as $entry){
			$v[] = (int) $entry->getValue();
		}
		if(count($v) !== 3 || min($v) < 1 || max($v) > self::MAX_AXIS || $v[0] * $v[1] * $v[2] > self::MAX_VOLUME){
			throw new TemplateException("Invalid structure size");
		}
		return $v;
	}

	private static function list(CompoundTag $tag, string $name) : ListTag{
		return $tag->getListTag($name) ?? throw new TemplateException("Missing list \"$name\"");
	}

	private static function compound(CompoundTag $tag, string $name) : CompoundTag{
		return $tag->getCompoundTag($name) ?? throw new TemplateException("Missing compound \"$name\"");
	}

	private static function hasTile(Block $block) : bool{
		return $block->getIdInfo()->getTileClass() !== null;
	}

	/** The "LootTable" tag of a container, without namespace, e.g. "chests/village/village_mason". */
	private static function parseLootTable(CompoundTag $nbt) : ?string{
		$table = str_replace("minecraft:", "", $nbt->getString("LootTable", ""));
		if(str_ends_with($table, ".json")){
			$table = substr($table, 0, -5);
		}
		return preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $table) === 1 ? $table : null;
	}

	/** @return array<int, Item> */
	private static function parseTileItems(CompoundTag $nbt, Block $block) : array{
		$list = $nbt->getListTag("Items");
		if($list === null){
			return [];
		}
		$parser = StringToItemParser::getInstance();
		$items = [];
		foreach($list as $entry){
			if(!$entry instanceof CompoundTag){
				continue;
			}
			$slotTag = $entry->getTag("Slot");
			if($slotTag instanceof ByteTag || $slotTag instanceof IntTag){
				$slot = $slotTag->getValue();
			}else{
				continue;
			}
			$countTag = $entry->getTag("Count") ?? $entry->getTag("count");
			if($countTag instanceof ByteTag || $countTag instanceof IntTag){
				$count = $countTag->getValue();
			}else{
				$count = 1;
			}
			$rawId = $entry->getString("id", "");
			if($rawId === ""){
				continue;
			}
			if(str_starts_with($rawId, "minecraft:")){
				$rawId = substr($rawId, 10);
			}
			$potion = $entry->getCompoundTag("tag")?->getString("Potion", "") ?? "";
			if($potion === ""){
				$potion = $entry->getCompoundTag("components")?->getCompoundTag("minecraft:potion_contents")?->getString("potion", "") ?? "";
			}
			if(str_starts_with($potion, "minecraft:")){
				$potion = substr($potion, 10);
			}
			if($potion !== "" && ($rawId === "potion" || $rawId === "splash_potion" || $rawId === "lingering_potion")){
				$item = $parser->parse("{$potion}_{$rawId}") ?? $parser->parse($rawId);
			}else{
				$item = $parser->parse($rawId);
			}
			if($item === null){
				continue;
			}
			$item->setCount(max(1, min($count, $item->getMaxStackSize())));
			if($block instanceof BrewingStand){
				$slot = match($slot){
					0 => 1, // SLOT_BOTTLE_LEFT
					1 => 2, // SLOT_BOTTLE_MIDDLE
					2 => 3, // SLOT_BOTTLE_RIGHT
					3 => 0, // SLOT_INGREDIENT
					default => $slot,
				};
			}
			if($slot >= 0){
				$items[$slot] = $item;
			}
		}
		return $items;
	}

	/** @throws \Exception */
	public static function parseJava(string $data) : StructureTemplate{
		if(str_starts_with($data, "\x1f\x8b")){
			$data = self::inflate($data);
		}
		$offset = 0;
		$root = (new BigEndianNbtSerializer())->read($data, $offset, self::MAX_DEPTH)->mustGetCompoundTag();
		[$sx, $sy, $sz] = self::size(self::list($root, "size"));

		//some templates carry several equivalent palettes; take the first
		$palettes = $root->getListTag("palettes");
		$paletteTag = $palettes !== null ? $palettes->first() : self::list($root, "palette");
		if(!$paletteTag instanceof ListTag){
			throw new TemplateException("Missing palette");
		}
		//before the 1.13 flattening "stone_stairs" meant the cobblestone ones
		$legacy = $root->getInt("DataVersion", 0) < 1451;
		$palette = [];
		foreach($paletteTag as $entry){
			if(!$entry instanceof CompoundTag){
				throw new TemplateException("Invalid palette");
			}
			$properties = [];
			foreach($entry->getCompoundTag("Properties") ?? [] as $key => $value){
				if($value instanceof StringTag){
					$properties[(string) $key] = $value->getValue();
				}
			}
			$name = $entry->getString("Name");
			if($legacy && str_ends_with($name, "_stairs")){
				unset($properties["shape"]);
			}
			$palette[] = [$name, $properties, $name === "minecraft:jigsaw" ? null : JavaBlockTranslator::translate(
				$legacy && $name === "minecraft:stone_stairs" ? "minecraft:cobblestone_stairs" : $name, $properties)];
		}

		$blocks = $tiles = $jigsaws = $markers = $tileItems = $lootTables = [];
		foreach(self::list($root, "blocks") as $entry){
			if(!$entry instanceof CompoundTag){
				throw new TemplateException("Invalid block list");
			}
			[$x, $y, $z] = [0, 0, 0];
			$i = 0;
			$pos = [];
			foreach(self::list($entry, "pos") as $value){
				$pos[$i++] = (int) $value->getValue();
			}
			[$x, $y, $z] = $pos + [-1, -1, -1];
			if($x < 0 || $y < 0 || $z < 0 || $x >= $sx || $y >= $sy || $z >= $sz){
				throw new TemplateException("Block outside the structure");
			}
			[$name, $properties, $block] = $palette[$entry->getInt("state")] ?? throw new TemplateException("Bad palette index");

			if($name === "minecraft:jigsaw"){
				$nbt = self::compound($entry, "nbt");
				//1.14-1.15: "facing" + "attachement_type"; 1.16+: "orientation" + name/target/pool
				$direction = $properties["facing"] ?? explode("_", $properties["orientation"] ?? "north_up")[0];
				$front = match($direction){
					"down" => Facing::DOWN, "up" => Facing::UP, "south" => Facing::SOUTH,
					"west" => Facing::WEST, "east" => Facing::EAST, default => Facing::NORTH,
				};
				$old = $nbt->getString("attachement_type", "");
				$jigsaws[] = new Jigsaw($x, $y, $z, $front, $nbt->getString("name", $old),
					$nbt->getString("target", $old), $nbt->getString("pool", $nbt->getString("target_pool", "")));
				$final = JavaBlockTranslator::fromString($nbt->getString("final_state", "minecraft:air"));
				$block = $final;
			}
			//mansion rooms mark their chests with data structure blocks
			if($name === "minecraft:structure_block"){
				$marker = $entry->getCompoundTag("nbt")?->getString("metadata", "") ?? "";
				//coral crusts mark where plants may grow ("blockMarker", "blockMarkers")
				if(str_starts_with($marker, "blockMarker")){
					$markers[] = ($x * $sy + $y) * $sz + $z;
				}
				$chest = match($marker){
					"ChestNorth" => Facing::NORTH, "ChestSouth" => Facing::SOUTH,
					"ChestWest" => Facing::WEST, "ChestEast" => Facing::EAST, default => null,
				};
				if($chest !== null){
					$block = VanillaBlocks::CHEST()->setFacing($chest);
				}
			}
			if($block === null){
				continue;
			}
			$index = ($x * $sy + $y) * $sz + $z;
			$blocks[$index] = $block->getStateId();
			if(self::hasTile($block)){
				$tiles[$index] = clone $block;
				$nbt = $entry->getCompoundTag("nbt");
				if($nbt !== null){
					$table = self::parseLootTable($nbt);
					if($table !== null){
						$lootTables[$index] = $table;
					}
					$parsed = self::parseTileItems($nbt, $block);
					if($parsed !== []){
						$tileItems[$index] = $parsed;
					}
				}
				if($name === "minecraft:structure_block" && !isset($lootTables[$index])){
					$lootTables[$index] = "chests/woodland_mansion";
				}
			}
		}
		$resident = null;
		foreach($root->getListTag("entities") ?? [] as $entity){
			$nbt = $entity instanceof CompoundTag ? $entity->getCompoundTag("nbt") : null;
			$id = $nbt?->getString("id", "");
			if($nbt !== null && ($id === "minecraft:villager" || $id === "minecraft:zombie_villager")){
				$data = $nbt->getCompoundTag("VillagerData");
				$resident = [
					str_replace("minecraft:", "", $data?->getString("type", "plains") ?? "plains"),
					str_replace("minecraft:", "", $data?->getString("profession", "none") ?? "none"),
					$nbt->getInt("Age", 0),
					$id === "minecraft:zombie_villager"
				];
				break;
			}
		}
		return new StructureTemplate($sx, $sy, $sz, $blocks, $tiles, $jigsaws, $markers, $tileItems, $lootTables, $resident);
	}
}
