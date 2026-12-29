<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Trapdoor;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function max;

final class IglooBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$variant = $this->native->getStructureVariant("igloo", $x, $z);
		$basement = $variant !== null ? $variant["basement"] : ($random->nextBoundedInt(2) === 0);
		$segments = $variant !== null ? max(1, $variant["size"]) : (4 + $random->nextBoundedInt(8));
		$rotation = $variant !== null ? (($variant["mirror"] ? 2 : 0) | ($variant["rotation"] & 1)) : null;
		$template = $this->template($basement ? "igloo/igloo_top_trapdoor" : "igloo/igloo_top_no_trapdoor");
		if($basement && $template !== null){
			$template = $this->iglooWithBasement($template, $segments);
		}elseif($template !== null){
			$template = self::stripTrapdoors($template);
		}
		if($template === null){
			return [];
		}
		//no flooded huts where the biome edge dips below the water line
		if($this->surface($x + 8, $z + 8) < self::SEA_LEVEL){
			return [];
		}
		$sink = 0;
		if($basement){
			//keep the lab above bedrock
			$ground = $this->surface($x + 8, $z + 8);
			$top = $this->template("igloo/igloo_top_trapdoor");
			$sink = $template->sizeY - ($top->sizeY ?? 0);
			if($ground - $sink < -50){
				return [];
			}
		}
		$chestLoot = $basement ? $this->collectChests("igloo", $x, $z) : [];
		return $this->single($random, $template, $x, $z, $sink, PlacedPiece::CLEAR, false, $rotation, $chestLoot);
	}

	/** Replaces trapdoors with snow blocks for Java's unified igloo/top.nbt without a basement. */
	private static function stripTrapdoors(StructureTemplate $template) : StructureTemplate{
		$registry = RuntimeBlockStateRegistry::getInstance();
		$snow = VanillaBlocks::SNOW()->getStateId();
		$blocks = $template->blocks;
		$changed = false;
		foreach($blocks as $index => $id){
			if($registry->fromStateId($id) instanceof Trapdoor){
				$blocks[$index] = $snow;
				$changed = true;
			}
		}
		if(!$changed){
			return $template;
		}
		return new StructureTemplate(
			$template->sizeX,
			$template->sizeY,
			$template->sizeZ,
			$blocks,
			$template->tileBlocks,
			$template->jigsaws,
			$template->markers,
			$template->tileItems,
			$template->lootTables
		);
	}

	/** Stacks laboratory, ladder shaft and hut so that ladders meet the trapdoor. */
	private function iglooWithBasement(StructureTemplate $top, int $segments) : StructureTemplate{
		$middle = $this->template("igloo/igloo_middle");
		$bottom = $this->template("igloo/igloo_bottom");
		$trapdoor = self::find($top, static fn(int $id) => self::isA($id, "Trapdoor"));
		$shaft = $middle === null ? null : self::find($middle, static fn(int $id) => self::isA($id, "Ladder"));
		$exit = $bottom === null ? null : self::find($bottom, static fn(int $id) => self::isA($id, "Ladder"));
		if($trapdoor === null || $shaft === null || $exit === null){
			return $top;
		}
		[$x, , $z] = $trapdoor;
		$parts = [[$bottom, $x - $exit[0], -$segments * $middle->sizeY - $bottom->sizeY, $z - $exit[2]]];
		for($i = 1; $i <= $segments; ++$i){
			$parts[] = [$middle, $x - $shaft[0], -$i * $middle->sizeY, $z - $shaft[2]];
		}
		$parts[] = [$top, 0, 0, 0];
		return StructureTemplate::merge($parts);
	}

	private static function isA(int $stateId, string $class) : bool{
		$block = \pocketmine\block\RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
		return $block instanceof ("pocketmine\\block\\$class");
	}

	/**
	 * @param \Closure(int) : bool $matches
	 * @return array{int, int, int}|null
	 */
	private static function find(StructureTemplate $t, \Closure $matches) : ?array{
		foreach($t->blocks as $index => $id){
			if($matches($id)){
				return $t->position($index);
			}
		}
		return null;
	}
}
