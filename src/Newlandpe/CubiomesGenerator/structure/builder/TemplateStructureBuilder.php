<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\structure\jigsaw\JigsawAssembler;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;
use function min;
use function str_starts_with;
use function substr;

/** Shared helpers of builders which place structure templates. */
abstract class TemplateStructureBuilder implements StructureBuilder{

	protected const SEA_LEVEL = Dimension::SEA_LEVEL;

	public function __construct(
		protected readonly ?StructureLibrary $library,
		protected readonly WorldGenerator $native,
		protected readonly int $seed
	){}

	protected function template(string $name) : ?StructureTemplate{
		return $this->library?->template($name);
	}

	/** @return list<string> */
	protected function pool(string $pool) : array{
		return $this->library?->pool($pool) ?? [];
	}

	protected function surface(int $x, int $z) : int{
		return $this->native->getSurfaceHeight($x, $z);
	}

	protected function biome(int $x, int $z) : int{
		return $this->native->getJavaBiomeAt($x, max(self::SEA_LEVEL, $this->surface($x, $z)), $z);
	}

	/** @param list<string> $names */
	protected function pick(Random $random, array $names) : ?StructureTemplate{
		return $names === [] ? null : $this->template($names[$random->nextBoundedInt(count($names))]);
	}

	protected function applyStartProcessor(?StructureTemplate $template, string $poolName, string $location, Random $random) : ?StructureTemplate{
		if($template === null){
			return null;
		}
		$datapack = $this->library?->datapack();
		if($datapack === null){
			return $template;
		}
		$proc = $datapack->processorFor($poolName, $location);
		return $proc !== null ? $datapack->applyProcessors($template, $proc, $random) : $template;
	}

	/**
	 * @return list<array{x: int, z: int, lootTable: string, lootSeed: int}>
	 */
	protected function collectChests(string $type, int $x, int $z) : array{
		$chests = [];
		foreach($this->native->getStructurePieces($type, $x, $z) as $piece){
			foreach($piece["chests"] as $chest){
				$chests[] = $chest;
			}
		}
		return $chests;
	}

	/**
	 * A single rotated template centred on the start chunk.
	 *
	 * @param list<array{x: int, z: int, lootTable: string, lootSeed: int}> $chestLoot
	 * @return list<PlacedPiece>
	 */
	protected function single(Random $random, ?StructureTemplate $template, int $x, int $z, int $sink, int $flags, bool $onSea = false, ?int $rotation = null, array $chestLoot = []) : array{
		if($template === null){
			return [];
		}
		$template = $template->rotated(($rotation ?? $random->nextBoundedInt(4)) & 3);
		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$ground = $this->surface($x + 8, $z + 8);
		if($onSea){
			$ground = max($ground, self::SEA_LEVEL);
		}
		if($ground < self::SEA_LEVEL){
			$flags = ($flags & ~(PlacedPiece::CLEAR | PlacedPiece::FOUNDATION)) | PlacedPiece::FLOOD;
		}
		return [new PlacedPiece($template, $px, $ground - $sink, $pz, $flags, VanillaBlocks::DIRT()->getStateId(), $chestLoot)];
	}

	/** @return list<PlacedPiece> */
	protected function buried(Random $random, ?StructureTemplate $start, int $x, int $y, int $z, int $radius, int $depth, int $flags = 0, ?int $foundation = null) : array{
		if($this->library === null || $start === null){
			return [];
		}
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, $radius, $depth, false);
		$pieces = [];
		foreach($assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), $y, $z + 8 - ($start->sizeZ >> 1)) as $p){
			$pieces[] = new PlacedPiece($p["template"], $p["x"], $p["y"], $p["z"], $flags, $foundation);
		}
		return $pieces;
	}

	/**
	 * Assembles a minecraft:jigsaw structure driven by its Java datapack
	 * worldgen/structure/<name>.json definition (start_pool, start_jigsaw_name,
	 * size, max_distance_from_center, start_height, project_start_to_heightmap,
	 * and terrain_adaptation).
	 *
	 * @return list<array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int, flags: int, foundation: ?int}>|null
	 *         null if no datapack definition is available (caller falls back to BDS)
	 */
	protected function assembleJigsawDefinition(
		string $structureName,
		Random $random,
		int $x,
		int $z,
		?string $startLocationOverride = null,
		?int $rotationOverride = null,
		?int $yOverride = null,
		?int $foundationOverride = null,
		?int $radiusCap = null,
		bool $skipAllAirPieces = false
	) : ?array{
		if($this->library === null){
			return null;
		}
		$datapack = $this->library->datapack();
		$def = $datapack?->structure($structureName);
		if($datapack === null || $def === null || $def->startPool === null){
			return null;
		}
		$startPool = $datapack->templatePool($def->startPool);
		if($startPool === null || $startPool->isEmpty()){
			return null;
		}

		$entry = null;
		$location = null;
		if($startLocationOverride !== null){
			$location = str_starts_with($startLocationOverride, "minecraft:")
				? substr($startLocationOverride, 10)
				: $startLocationOverride;
			foreach($startPool->elements as $candidate){
				if(!$candidate->isEmpty && $candidate->location === $location){
					$entry = $candidate;
					break;
				}
			}
		}else{
			$total = 0;
			foreach($startPool->elements as $candidate){
				if(!$candidate->isEmpty){
					$total += max(1, $candidate->weight);
				}
			}
			if($total <= 0){
				return [];
			}
			$roll = $random->nextBoundedInt($total);
			foreach($startPool->elements as $candidate){
				if($candidate->isEmpty){
					continue;
				}
				$roll -= max(1, $candidate->weight);
				if($roll < 0){
					$entry = $candidate;
					$location = $candidate->location;
					break;
				}
			}
		}
		if($location === null){
			return [];
		}

		$start = $this->template($location);
		if($start === null){
			return [];
		}
		$processors = $entry !== null ? $entry->processors : $datapack->processorFor($def->startPool, $location);
		if($processors !== null && $processors !== ""){
			$start = $datapack->applyProcessors($start, $processors, $random);
		}
		if($entry !== null){
			foreach($entry->overlays as $ov){
				$ovTpl = $this->template($ov["location"]);
				if($ovTpl === null){
					continue;
				}
				if($ov["processors"] !== null && $ov["processors"] !== ""){
					$ovTpl = $datapack->applyProcessors($ovTpl, $ov["processors"], $random);
				}
				$start = $start->overlayNonAir($ovTpl);
			}
		}

		$rot = ($rotationOverride ?? $random->nextBoundedInt(4)) & 3;
		$start = $start->rotated($rot);

		if($yOverride !== null){
			$y = $yOverride;
		}else{
			$y = $def->resolveHeight($random);
			if($def->projectStartToHeightmap !== null){
				$ground = $this->surface($x + 8, $z + 8);
				if($def->terrainAdaptation === "beard_thin"){
					$ground = max(self::SEA_LEVEL, $ground);
				}
				$y += $ground;
			}
		}

		if($def->startJigsawName !== null){
			foreach($start->jigsaws as $jigsaw){
				$jName = str_starts_with($jigsaw->name, "minecraft:") ? substr($jigsaw->name, 10) : $jigsaw->name;
				if($jName === $def->startJigsawName){
					$y -= $jigsaw->y;
					break;
				}
			}
		}

		$flat = $def->projectStartToHeightmap !== null && $def->terrainAdaptation === "beard_thin";
		$radius = $radiusCap !== null ? min($def->maxDistanceFromCenter, $radiusCap) : $def->maxDistanceFromCenter;
		$assembler = new JigsawAssembler($this->library, $random, $this->surface(...), $x + 8, $z + 8, $radius, $def->size, $flat);
		$raw = $assembler->assemble($start, $x + 8 - ($start->sizeX >> 1), $y, $z + 8 - ($start->sizeZ >> 1));

		$out = [];
		foreach($raw as $p){
			if($skipAllAirPieces && $p["template"]->isAllAir()){
				continue;
			}
			[$flags, $foundation] = match($def->terrainAdaptation){
				"beard_box" => [PlacedPiece::CARVE_CAVERN | PlacedPiece::FOUNDATION, $foundationOverride ?? VanillaBlocks::DEEPSLATE()->getStateId()],
				"beard_thin" => [$p["terrain"] ? PlacedPiece::TERRAIN : (PlacedPiece::BEARD_THIN | PlacedPiece::FOUNDATION), $foundationOverride ?? VanillaBlocks::DIRT()->getStateId()],
				"encapsulate" => [PlacedPiece::FOUNDATION, $foundationOverride ?? VanillaBlocks::DEEPSLATE()->getStateId()],
				default => [0, null],
			};
			$out[] = [
				"template" => $p["template"],
				"x" => $p["x"],
				"y" => $p["y"],
				"z" => $p["z"],
				"terrain" => $p["terrain"],
				"depth" => $p["depth"],
				"flags" => $flags,
				"foundation" => $foundation,
			];
		}
		return $out;
	}
}
