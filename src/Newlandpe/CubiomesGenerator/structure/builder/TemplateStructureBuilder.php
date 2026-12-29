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
}
