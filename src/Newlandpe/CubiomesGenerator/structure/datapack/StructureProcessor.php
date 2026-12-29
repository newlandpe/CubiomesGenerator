<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\utils\Random;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function str_starts_with;
use function substr;

/**
 * Applies vanilla Java worldgen processor_list definitions to a StructureTemplate.
 * Supports protected_blocks, block_rot, and rule processors (always_true,
 * block_match, random_block_match, blockstate_match, random_blockstate_match,
 * and tag_match). World-dependent location predicates are skipped cleanly.
 */
final class StructureProcessor{

	/** @var array<string, list<array<string, mixed>>> */
	private array $rawCache = [];

	/** @var array<string, array<int, true>> */
	private array $tagTypeCache = [];

	/** @var array<string, int|false> */
	private array $typeIdCache = [];

	/** @var array<string, array{id: int, block: Block}|false> */
	private array $stateCache = [];

	public function __construct(
		private readonly string $processorRoot,
		private readonly BlockTagResolver $tags
	){}

	public function apply(StructureTemplate $template, ?string $processorListName, Random $random) : StructureTemplate{
		if($processorListName === null || $processorListName === ""){
			return $template;
		}
		$name = self::stripNamespace($processorListName);
		if($name === "" || $name === "empty"){
			return $template;
		}
		$processors = $this->load($name);
		if($processors === []){
			return $template;
		}

		// Collect protected block type IDs across the whole list first
		/** @var array<int, true> $protected */
		$protected = [];
		foreach($processors as $proc){
			if(($proc["processor_type"] ?? "") === "minecraft:protected_blocks"){
				$value = $proc["value"] ?? null;
				if(is_string($value)){
					foreach($this->resolveTypeSet($value) as $typeId => $_){
						$protected[$typeId] = true;
					}
				}
			}
		}

		$registry = RuntimeBlockStateRegistry::getInstance();
		$blocks = $template->blocks;
		$tiles = $template->tileBlocks;
		$tileItems = $template->tileItems;
		$lootTables = $template->lootTables;
		$modified = false;

		foreach($processors as $proc){
			$type = $proc["processor_type"] ?? "";
			if($type === "minecraft:block_rot"){
				$integrity = $proc["integrity"] ?? 1.0;
				$integrityVal = (is_float($integrity) || is_int($integrity)) ? (float) $integrity : 1.0;
				if($integrityVal >= 1.0){
					continue;
				}
				/** @var array<int, true>|null $rottable */
				$rottable = null;
				$rawRottable = $proc["rottable_blocks"] ?? null;
				if(is_string($rawRottable)){
					$rottable = $this->resolveTypeSet($rawRottable);
				}elseif(is_array($rawRottable)){
					$rottable = [];
					foreach($rawRottable as $entry){
						if(is_string($entry)){
							foreach($this->resolveTypeSet($entry) as $typeId => $_){
								$rottable[$typeId] = true;
							}
						}
					}
				}
				foreach($blocks as $index => $stateId){
					if($stateId === Block::EMPTY_STATE_ID){
						continue;
					}
					$typeId = $registry->fromStateId($stateId)->getTypeId();
					if(isset($protected[$typeId])){
						continue;
					}
					if($rottable !== null && !isset($rottable[$typeId])){
						continue;
					}
					if($random->nextFloat() > $integrityVal){
						unset($blocks[$index], $tiles[$index], $tileItems[$index], $lootTables[$index]);
						$modified = true;
					}
				}
			}elseif($type === "minecraft:rule"){
				$rules = $proc["rules"] ?? null;
				if(!is_array($rules) || $rules === []){
					continue;
				}
				$compiled = $this->compileRules($rules);
				if($compiled === []){
					continue;
				}
				foreach($blocks as $index => $stateId){
					$blockObj = $registry->fromStateId($stateId);
					$typeId = $blockObj->getTypeId();
					if(isset($protected[$typeId])){
						continue;
					}
					foreach($compiled as $rule){
						if(!$this->matchesRule($rule, $stateId, $typeId, $random)){
							continue;
						}
						$out = $rule["output"];
						if($out["id"] === Block::EMPTY_STATE_ID){
							$blocks[$index] = Block::EMPTY_STATE_ID;
							unset($tiles[$index], $tileItems[$index], $lootTables[$index]);
						}else{
							$blocks[$index] = $out["id"];
							if($out["block"]->getIdInfo()->getTileClass() !== null){
								$tiles[$index] = clone $out["block"];
							}else{
								unset($tiles[$index], $tileItems[$index], $lootTables[$index]);
							}
						}
						$modified = true;
						break;
					}
				}
			}
		}

		if(!$modified){
			return $template;
		}
		return new StructureTemplate(
			$template->sizeX,
			$template->sizeY,
			$template->sizeZ,
			$blocks,
			$tiles,
			$template->jigsaws,
			$template->markers,
			$tileItems,
			$lootTables
		);
	}

	/**
	 * @param array<mixed> $rules
	 * @return list<array{kind: string, typeIds: array<int, true>, stateId: int, probability: float, output: array{id: int, block: Block}}>
	 */
	private function compileRules(array $rules) : array{
		$out = [];
		foreach($rules as $rule){
			if(!is_array($rule)){
				continue;
			}
			// Skip rules with world-dependent location predicates
			$locPred = $rule["location_predicate"] ?? null;
			if(is_array($locPred)){
				$locType = $locPred["predicate_type"] ?? "minecraft:always_true";
				if($locType !== "minecraft:always_true"){
					continue;
				}
			}
			$input = $rule["input_predicate"] ?? null;
			$outputState = $rule["output_state"] ?? null;
			if(!is_array($input) || !is_array($outputState)){
				continue;
			}
			$compiledOut = $this->compileBlockState($outputState);
			if($compiledOut === null){
				continue;
			}
			$predType = $input["predicate_type"] ?? "";
			if(!is_string($predType)){
				continue;
			}
			$kind = self::stripNamespace($predType);
			$probRaw = $input["probability"] ?? 1.0;
			$prob = (is_float($probRaw) || is_int($probRaw)) ? (float) $probRaw : 1.0;
			$typeIds = [];
			$stateId = -1;

			if($kind === "always_true"){
				// Matches any non-protected block
			}elseif($kind === "block_match" || $kind === "random_block_match"){
				$bName = $input["block"] ?? null;
				if(!is_string($bName)){
					continue;
				}
				$typeId = $this->resolveTypeId($bName);
				if($typeId === null){
					continue;
				}
				$typeIds[$typeId] = true;
			}elseif($kind === "tag_match"){
				$tag = $input["tag"] ?? null;
				if(!is_string($tag)){
					continue;
				}
				$typeIds = $this->resolveTypeSet($tag);
				if($typeIds === []){
					continue;
				}
			}elseif($kind === "blockstate_match" || $kind === "random_blockstate_match"){
				$bs = $input["block_state"] ?? null;
				if(!is_array($bs)){
					continue;
				}
				$compiledIn = $this->compileBlockState($bs);
				if($compiledIn === null){
					continue;
				}
				$stateId = $compiledIn["id"];
			}else{
				continue;
			}

			$out[] = [
				"kind" => $kind,
				"typeIds" => $typeIds,
				"stateId" => $stateId,
				"probability" => $prob,
				"output" => $compiledOut,
			];
		}
		return $out;
	}

	/**
	 * @param array{kind: string, typeIds: array<int, true>, stateId: int, probability: float, output: array{id: int, block: Block}} $rule
	 */
	private function matchesRule(array $rule, int $stateId, int $typeId, Random $random) : bool{
		return match($rule["kind"]){
			"always_true" => true,
			"block_match", "tag_match" => isset($rule["typeIds"][$typeId]),
			"random_block_match" => isset($rule["typeIds"][$typeId]) && $random->nextFloat() < $rule["probability"],
			"blockstate_match" => $stateId === $rule["stateId"],
			"random_blockstate_match" => $stateId === $rule["stateId"] && $random->nextFloat() < $rule["probability"],
			default => false,
		};
	}

	/** @return array<int, true> */
	private function resolveTypeSet(string $tagOrBlock) : array{
		if(!str_starts_with($tagOrBlock, "#")){
			$id = $this->resolveTypeId($tagOrBlock);
			return $id !== null ? [$id => true] : [];
		}
		$key = BlockTagResolver::normalize($tagOrBlock);
		if(isset($this->tagTypeCache[$key])){
			return $this->tagTypeCache[$key];
		}
		$set = [];
		foreach($this->tags->resolve($key) as $blockName => $_){
			$id = $this->resolveTypeId($blockName);
			if($id !== null){
				$set[$id] = true;
			}
		}
		return $this->tagTypeCache[$key] = $set;
	}

	private function resolveTypeId(string $javaName) : ?int{
		$key = self::stripNamespace($javaName);
		if(!isset($this->typeIdCache[$key])){
			$block = JavaBlockTranslator::translate($key, []);
			$this->typeIdCache[$key] = $block !== null ? $block->getTypeId() : false;
		}
		$cached = $this->typeIdCache[$key];
		return $cached === false ? null : $cached;
	}

	/**
	 * @param array<mixed> $state
	 * @return array{id: int, block: Block}|null
	 */
	private function compileBlockState(array $state) : ?array{
		$name = $state["Name"] ?? null;
		if(!is_string($name) || $name === ""){
			return null;
		}
		/** @var array<string, string> $props */
		$props = [];
		if(isset($state["Properties"]) && is_array($state["Properties"])){
			foreach($state["Properties"] as $k => $v){
				if(is_string($k) && is_string($v)){
					$props[$k] = $v;
				}
			}
		}
		$key = $name . ($props === [] ? "" : ":" . http_build_query($props));
		if(!isset($this->stateCache[$key])){
			$block = JavaBlockTranslator::translate($name, $props);
			$this->stateCache[$key] = $block !== null ? ["id" => $block->getStateId(), "block" => $block] : false;
		}
		$cached = $this->stateCache[$key];
		return $cached === false ? null : $cached;
	}

	/** @return list<array<string, mixed>> */
	private function load(string $name) : array{
		if(isset($this->rawCache[$name])){
			return $this->rawCache[$name];
		}
		if(preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*$~D', $name) !== 1){
			return $this->rawCache[$name] = [];
		}
		$path = "$this->processorRoot/$name.json";
		if(!is_file($path)){
			return $this->rawCache[$name] = [];
		}
		$raw = @file_get_contents($path);
		$data = $raw !== false ? json_decode($raw, true) : null;
		$result = [];
		if(is_array($data) && isset($data["processors"]) && is_array($data["processors"])){
			foreach($data["processors"] as $entry){
				if(is_array($entry)){
					/** @var array<string, mixed> $entry */
					$result[] = $entry;
				}
			}
		}
		return $this->rawCache[$name] = $result;
	}

	private static function stripNamespace(string $id) : string{
		return str_starts_with($id, "minecraft:") ? substr($id, 10) : $id;
	}
}
