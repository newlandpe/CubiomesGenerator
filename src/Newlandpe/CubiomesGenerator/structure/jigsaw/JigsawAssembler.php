<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\jigsaw;

use Newlandpe\CubiomesGenerator\generator\Dimension;
use Newlandpe\CubiomesGenerator\structure\datapack\TemplatePoolEntry;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\math\Facing;
use pocketmine\utils\Random;
use function array_shift;
use function array_splice;
use function array_values;
use function count;
use function max;
use function min;
use function round;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function substr;

/**
 * A compact take on the vanilla jigsaw algorithm: breadth-first from a start
 * piece, attaching to every jigsaw a random compatible piece of its pool which
 * does not collide with the others. Uses Java worldgen/template_pool weights,
 * fallbacks, projections, list_pool_element overlays, and processor_list
 * definitions when a datapack is present.
 */
final class JigsawAssembler{

	private const MAX_PIECES = 160;

	/** pools which only spawn entities or vanilla "features" */
	private const SKIPPED_POOLS = ["villagers", "animals", "cats", "sheep", "iron_golem", "trees"];

	/**
	 * @var list<array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int}>
	 */
	private array $pieces = [];

	/**
	 * Parent index and whether each piece was placed inside its parent,
	 * parallel to $this->pieces.
	 *
	 * @var list<array{parent: ?int, inside: bool}>
	 */
	private array $links = [];

	/**
	 * @param \Closure(int, int) : int $surface world (x, z) => surface height
	 * @param int $radius pieces stay within this distance of the start
	 * @param bool $flat collision by footprint only (heights follow the terrain)
	 */
	public function __construct(
		private readonly StructureLibrary $library,
		private readonly Random $random,
		private readonly \Closure $surface,
		private readonly int $centerX,
		private readonly int $centerZ,
		private readonly int $radius,
		private readonly int $maxDepth,
		private readonly bool $flat,
		private readonly int $maxPieces = self::MAX_PIECES
	){}

	/**
	 * @return list<array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int}>
	 */
	public function assemble(StructureTemplate $start, int $x, int $y, int $z) : array{
		$this->pieces = [["template" => $start, "x" => $x, "y" => $y, "z" => $z, "terrain" => false, "depth" => 0]];
		$this->links = [["parent" => null, "inside" => false]];
		$queue = [0];
		while($queue !== [] && count($this->pieces) < $this->maxPieces){
			$parentIndex = array_shift($queue);
			$parent = $this->pieces[$parentIndex];
			foreach($this->shuffle($parent["template"]->jigsaws) as $jigsaw){
				$attached = $this->attach($parentIndex, $jigsaw);
				if($attached !== null && count($this->pieces) < $this->maxPieces){
					$this->pieces[] = $attached["piece"];
					$this->links[] = ["parent" => $parentIndex, "inside" => $attached["inside"]];
					$queue[] = count($this->pieces) - 1;
				}
			}
		}
		return $this->pieces;
	}

	/**
	 * @return array{piece: array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int}, inside: bool}|null
	 */
	private function attach(int $parentIndex, Jigsaw $jigsaw) : ?array{
		$parent = $this->pieces[$parentIndex];
		if($jigsaw->pool === "" || $jigsaw->pool === "minecraft:empty"){
			return null;
		}
		foreach(self::SKIPPED_POOLS as $skipped){
			if(str_ends_with($jigsaw->pool, "/$skipped")){
				return null;
			}
		}
		$depth = $parent["depth"] + 1;
		$pool = str_replace("minecraft:", "", $jigsaw->pool);
		$datapack = $this->library->datapack();
		$poolDef = $datapack?->templatePool($pool);

		if($depth > $this->maxDepth){
			if($poolDef !== null){
				if($depth > $this->maxDepth + 1 || $poolDef->fallback === "" || $poolDef->fallback === "empty"){
					return null;
				}
				$poolDef = $datapack->templatePool($poolDef->fallback);
				if($poolDef === null || $poolDef->isEmpty()){
					return null;
				}
			}else{
				//close open streets with a terminator
				if($depth > $this->maxDepth + 1 || !str_ends_with($pool, "/streets")){
					return null;
				}
				$pool = substr($pool, 0, -7) . "terminators";
			}
		}

		[$dx, $dy, $dz] = [0, 0, 0];
		match($jigsaw->front){
			Facing::DOWN => $dy = -1,
			Facing::UP => $dy = 1,
			Facing::NORTH => $dz = -1,
			Facing::SOUTH => $dz = 1,
			Facing::WEST => $dx = -1,
			default => $dx = 1,
		};
		$sourceX = $parent["x"] + $jigsaw->x;
		$sourceY = $parent["y"] + $jigsaw->y;
		$sourceZ = $parent["z"] + $jigsaw->z;
		$targetX = $sourceX + $dx;
		$targetY = $sourceY + $dy;
		$targetZ = $sourceZ + $dz;
		$inside = self::contains($parent, $targetX, $targetY, $targetZ);
		$vertical = Facing::axis($jigsaw->front) === \pocketmine\math\Axis::Y;

		if($poolDef !== null && !$poolDef->isEmpty()){
			foreach($this->weightedOrder($poolDef->elements) as $entry){
				if($entry->isEmpty){
					return null;
				}
				$template = $this->library->template($entry->location);
				if($template === null || $template->jigsaws === []){
					continue;
				}
				$terrain = $entry->projection === "terrain_matching";
				$result = $this->tryPlace($parentIndex, $jigsaw, $template, $terrain, $depth, $targetX, $targetY, $targetZ, $sourceY, $inside, $vertical);
				if($result !== null){
					$placed = $result["piece"];
					$turns = $result["turns"];
					$merged = $placed["template"];
					if($entry->processors !== null && $entry->processors !== ""){
						$merged = $datapack->applyProcessors($merged, $entry->processors, $this->random);
					}
					foreach($entry->overlays as $ov){
						$ovTpl = $this->library->template($ov["location"]);
						if($ovTpl === null){
							continue;
						}
						$ovTpl = $ovTpl->rotated($turns);
						if($ov["processors"] !== null && $ov["processors"] !== ""){
							$ovTpl = $datapack->applyProcessors($ovTpl, $ov["processors"], $this->random);
						}
						$merged = $merged->overlayNonAir($ovTpl);
					}
					$placed["template"] = $merged;
					return ["piece" => $placed, "inside" => $inside];
				}
			}
			return null;
		}

		foreach($this->shuffle($this->library->pool($pool)) as $name){
			$template = $this->library->template($name);
			if($template === null || $template->jigsaws === []){
				continue;
			}
			$terrain = str_contains($name, "/streets/") || str_contains($name, "/terminators/");
			$result = $this->tryPlace($parentIndex, $jigsaw, $template, $terrain, $depth, $targetX, $targetY, $targetZ, $sourceY, $inside, $vertical);
			if($result !== null){
				return ["piece" => $result["piece"], "inside" => $inside];
			}
		}
		return null;
	}

	/**
	 * @return array{piece: array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int}, turns: int}|null
	 */
	private function tryPlace(
		int $parentIndex,
		Jigsaw $jigsaw,
		StructureTemplate $template,
		bool $terrain,
		int $depth,
		int $targetX,
		int $targetY,
		int $targetZ,
		int $sourceY,
		bool $inside,
		bool $vertical
	) : ?array{
		$parent = $this->pieces[$parentIndex];
		foreach($this->shuffle([0, 1, 2, 3]) as $turns){
			$rotated = $template->rotated($turns);
			foreach($this->shuffle($rotated->jigsaws) as $other){
				if($other->name !== $jigsaw->target || $other->front !== Facing::opposite($jigsaw->front)){
					continue;
				}
				$x = $targetX - $other->x;
				$z = $targetZ - $other->z;
				if($parent["terrain"] && !$terrain){
					//a building next to a street must fit the terrain across its footprint
					//instead of getting embedded into a steep cliff or sunk below water
					$hTarget = ($this->surface)($targetX, $targetZ);
					$fx1 = $x + $rotated->sizeX - 1;
					$fz1 = $z + $rotated->sizeZ - 1;
					$h00 = ($this->surface)($x, $z);
					$h10 = ($this->surface)($fx1, $z);
					$h01 = ($this->surface)($x, $fz1);
					$h11 = ($this->surface)($fx1, $fz1);
					$hCenter = ($this->surface)($x + ($rotated->sizeX >> 1), $z + ($rotated->sizeZ >> 1));
					$minH = min($h00, $h10, $h01, $h11, $hCenter);
					$maxH = max($h00, $h10, $h01, $h11, $hCenter);
					if($maxH - $minH > 12){
						continue 2;
					}
					$ground = (int) round(($hTarget + $hCenter) / 2);
					$y = ($this->flat ? max($ground, Dimension::SEA_LEVEL) : $ground) + 1 - $other->y;
					if($maxH - $y > 10){
						continue 2;
					}
				}elseif($terrain && !$parent["terrain"]){
					$y = $sourceY - 1;
				}else{
					$y = $targetY - $other->y;
				}
				$child = ["template" => $rotated, "x" => $x, "y" => $y, "z" => $z, "terrain" => $terrain, "depth" => $depth];
				if($this->fits($child, $parentIndex, $inside, $vertical)){
					return ["piece" => $child, "turns" => $turns];
				}
				continue 2; //the same position for this rotation would collide again
			}
		}
		return null;
	}

	/**
	 * Weighted sampling without replacement matching vanilla pool selection order.
	 *
	 * @param list<TemplatePoolEntry> $elements
	 * @return list<TemplatePoolEntry>
	 */
	private function weightedOrder(array $elements) : array{
		$remaining = $elements;
		$ordered = [];
		while($remaining !== []){
			$total = 0;
			foreach($remaining as $entry){
				$total += max(1, $entry->weight);
			}
			$pick = $this->random->nextBoundedInt($total);
			$chosen = 0;
			foreach($remaining as $idx => $entry){
				$pick -= max(1, $entry->weight);
				if($pick < 0){
					$chosen = $idx;
					break;
				}
			}
			$ordered[] = $remaining[$chosen];
			array_splice($remaining, $chosen, 1);
		}
		return $ordered;
	}

	/** @param array{template: StructureTemplate, x: int, y: int, z: int} $piece */
	private static function contains(array $piece, int $x, int $y, int $z) : bool{
		$t = $piece["template"];
		return $x >= $piece["x"] && $x < $piece["x"] + $t->sizeX
			&& $y >= $piece["y"] && $y < $piece["y"] + $t->sizeY
			&& $z >= $piece["z"] && $z < $piece["z"] + $t->sizeZ;
	}

	/**
	 * @param array{template: StructureTemplate, x: int, y: int, z: int, terrain: bool, depth: int} $child
	 */
	private function fits(array $child, int $parentIndex, bool $inside, bool $vertical) : bool{
		$t = $child["template"];
		if($child["x"] < $this->centerX - $this->radius || $child["x"] + $t->sizeX > $this->centerX + $this->radius
			|| $child["z"] < $this->centerZ - $this->radius || $child["z"] + $t->sizeZ > $this->centerZ + $this->radius){
			return false;
		}
		$allowed = [];
		if($inside || ($vertical && $this->flat)){
			$anc = $parentIndex;
			$allowed[$anc] = true;
			while($this->links[$anc]["inside"] && $this->links[$anc]["parent"] !== null){
				$anc = $this->links[$anc]["parent"];
				$allowed[$anc] = true;
			}
		}
		foreach($this->pieces as $pieceIndex => $piece){
			//decorations standing on, or placed inside of, their parent or true inside-chain ancestors
			if(isset($allowed[$pieceIndex])){
				continue;
			}
			$o = $piece["template"];
			if($child["x"] >= $piece["x"] + $o->sizeX || $child["x"] + $t->sizeX <= $piece["x"]
				|| $child["z"] >= $piece["z"] + $o->sizeZ || $child["z"] + $t->sizeZ <= $piece["z"]){
				continue;
			}
			if(!$this->flat && ($child["y"] >= $piece["y"] + $o->sizeY || $child["y"] + $t->sizeY <= $piece["y"])){
				continue;
			}
			return false;
		}
		return true;
	}

	/**
	 * @template T
	 * @param array<T> $items
	 * @return list<T>
	 */
	private function shuffle(array $items) : array{
		$items = array_values($items);
		for($i = count($items) - 1; $i > 0; --$i){
			$j = $this->random->nextBoundedInt($i + 1);
			[$items[$i], $items[$j]] = [$items[$j], $items[$i]];
		}
		return $items;
	}
}
