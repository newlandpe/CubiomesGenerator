<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\datapack\TemplatePoolEntry;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function count;
use function max;

final class PillagerOutpostBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$tower = $this->template("pillageroutpost/watchtower");
		$datapack = $this->library?->datapack();
		if($tower !== null && $datapack !== null){
			$overgrown = $this->template("pillageroutpost/watchtower_overgrown");
			if($overgrown !== null){
				$overgrown = $datapack->applyProcessors($overgrown, "outpost_rot", $random);
				$tower = self::overlayNonAir($tower, $overgrown);
			}
		}

		$flags = PlacedPiece::CLEAR | PlacedPiece::FOUNDATION;
		$variant = $this->native->getStructureVariant("pillager_outpost", $x, $z);
		$pieces = $this->single(
			$random,
			$tower,
			$x,
			$z,
			0,
			$flags,
			true,
			$variant !== null ? ($variant["rotation"] & 3) : null,
			$this->collectChests("pillager_outpost", $x, $z)
		);
		if($pieces === []){
			return [];
		}

		$foundation = VanillaBlocks::DIRT()->getStateId();
		$featurePool = $datapack?->templatePool("pillager_outpost/features");
		if($featurePool !== null && !$featurePool->isEmpty()){
			foreach([[-18, -4], [14, -4], [-4, -18], [-4, 14]] as [$dx, $dz]){
				$entry = self::pickWeighted($featurePool->elements, $random);
				if($entry->isEmpty){
					continue;
				}
				$feature = $this->template($entry->location);
				if($feature === null){
					continue;
				}
				if($entry->processors !== null && $entry->processors !== ""){
					$feature = $datapack->applyProcessors($feature, $entry->processors, $random);
				}
				$feature = $feature->rotated($random->nextBoundedInt(4));
				$fx = $x + 8 + $dx;
				$fz = $z + 8 + $dz;
				$pieces[] = new PlacedPiece(
					$feature,
					$fx,
					max(self::SEA_LEVEL, $this->surface($fx + ($feature->sizeX >> 1), $fz + ($feature->sizeZ >> 1))),
					$fz,
					$flags,
					$foundation
				);
			}
			return $pieces;
		}

		$features = ["feature_cage1", "feature_cage2", "feature_logs", "feature_targets", "feature_tent1", "feature_tent2"];
		//one feature in up to three of the four directions around the tower
		foreach([[-18, -4], [14, -4], [-4, -18], [-4, 14]] as $i => [$dx, $dz]){
			if($i === 3 || $random->nextBoundedInt(2) === 0){
				continue;
			}
			$feature = $this->template("pillageroutpost/" . $features[$random->nextBoundedInt(count($features))]);
			if($feature !== null){
				$fx = $x + 8 + $dx;
				$fz = $z + 8 + $dz;
				$pieces[] = new PlacedPiece($feature, $fx, max(self::SEA_LEVEL, $this->surface($fx + 4, $fz + 4)), $fz,
					$flags, $foundation);
			}
		}
		return $pieces;
	}

	/** Overlays only non-air blocks (and their tiles) from $overlay onto $base. */
	private static function overlayNonAir(StructureTemplate $base, StructureTemplate $overlay) : StructureTemplate{
		$sx = max($base->sizeX, $overlay->sizeX);
		$sy = max($base->sizeY, $overlay->sizeY);
		$sz = max($base->sizeZ, $overlay->sizeZ);
		$blocks = $tiles = $tileItems = $lootTables = [];

		foreach($base->blocks as $index => $id){
			[$bx, $by, $bz] = $base->position($index);
			$key = ($bx * $sy + $by) * $sz + $bz;
			$blocks[$key] = $id;
			if(isset($base->tileBlocks[$index])){
				$tiles[$key] = $base->tileBlocks[$index];
			}
			if(isset($base->tileItems[$index])){
				$tileItems[$key] = $base->tileItems[$index];
			}
			if(isset($base->lootTables[$index])){
				$lootTables[$key] = $base->lootTables[$index];
			}
		}

		foreach($overlay->blocks as $index => $id){
			if($id === Block::EMPTY_STATE_ID){
				continue;
			}
			[$bx, $by, $bz] = $overlay->position($index);
			$key = ($bx * $sy + $by) * $sz + $bz;
			$blocks[$key] = $id;
			unset($tiles[$key], $tileItems[$key], $lootTables[$key]);
			if(isset($overlay->tileBlocks[$index])){
				$tiles[$key] = $overlay->tileBlocks[$index];
			}
			if(isset($overlay->tileItems[$index])){
				$tileItems[$key] = $overlay->tileItems[$index];
			}
			if(isset($overlay->lootTables[$index])){
				$lootTables[$key] = $overlay->lootTables[$index];
			}
		}

		return new StructureTemplate($sx, $sy, $sz, $blocks, $tiles, $base->jigsaws, $base->markers, $tileItems, $lootTables);
	}

	/** @param list<TemplatePoolEntry> $elements */
	private static function pickWeighted(array $elements, Random $random) : TemplatePoolEntry{
		$total = 0;
		foreach($elements as $entry){
			$total += max(1, $entry->weight);
		}
		$roll = $random->nextBoundedInt($total);
		foreach($elements as $entry){
			$roll -= max(1, $entry->weight);
			if($roll < 0){
				return $entry;
			}
		}
		return $elements[count($elements) - 1];
	}
}
