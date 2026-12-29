<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Slab;
use pocketmine\block\Stair;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use pocketmine\world\format\Chunk;
use function array_column;
use function array_sum;
use function count;
use function in_array;
use function intdiv;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;

final class RuinedPortalBuilder extends TemplateStructureBuilder{

	private const PORTAL_MIN_Y = (Chunk::MIN_SUBCHUNK_INDEX << 4) + 15;

	/** @var list<array{placement: string, weight: float, air_pocket_probability?: float, mossiness?: float, replace_with_blackstone?: bool}> */
	private const PORTAL_STANDARD_SETUPS = [
		["placement" => "underground", "weight" => 0.5, "air_pocket_probability" => 1.0, "mossiness" => 0.2],
		["placement" => "on_land_surface", "weight" => 0.5, "air_pocket_probability" => 0.5, "mossiness" => 0.2],
	];

	/** @var list<array{placement: string, weight: float, air_pocket_probability?: float, mossiness?: float, replace_with_blackstone?: bool}> */
	private const PORTAL_MOUNTAIN_SETUPS = [
		["placement" => "in_mountain", "weight" => 0.5, "air_pocket_probability" => 1.0, "mossiness" => 0.2],
		["placement" => "on_land_surface", "weight" => 0.5, "air_pocket_probability" => 0.5, "mossiness" => 0.2],
	];

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$biome = $this->biome($x + 8, $z + 8);
		$datapack = $this->library?->datapack();

		$setupGroups = [];
		$addGroup = function(string $structureName, array $fallback) use ($datapack, &$setupGroups) : void{
			$rawSetups = $datapack?->structure($structureName)?->raw["setups"] ?? null;
			if(is_array($rawSetups) && $rawSetups !== []){
				$parsed = [];
				foreach($rawSetups as $s){
					if(is_array($s) && isset($s["placement"]) && is_string($s["placement"])){
						$parsed[] = [
							"placement" => $s["placement"],
							"weight" => (isset($s["weight"]) && (is_float($s["weight"]) || is_int($s["weight"]))) ? (float) $s["weight"] : 1.0,
							"air_pocket_probability" => (isset($s["air_pocket_probability"]) && (is_float($s["air_pocket_probability"]) || is_int($s["air_pocket_probability"]))) ? (float) $s["air_pocket_probability"] : 0.5,
							"mossiness" => (isset($s["mossiness"]) && (is_float($s["mossiness"]) || is_int($s["mossiness"]))) ? (float) $s["mossiness"] : 0.0,
							"replace_with_blackstone" => isset($s["replace_with_blackstone"]) && is_bool($s["replace_with_blackstone"]) ? $s["replace_with_blackstone"] : false,
						];
					}
				}
				if($parsed !== []){
					$setupGroups[] = $parsed;
					return;
				}
			}
			$setupGroups[] = $fallback;
		};

		if($biome === 2){
			$addGroup("ruined_portal_desert", [["placement" => "partly_buried", "weight" => 1.0, "air_pocket_probability" => 0.0, "mossiness" => 0.0]]);
		}
		if(in_array($biome, [21, 23, 168], true)){
			$addGroup("ruined_portal_jungle", [["placement" => "on_land_surface", "weight" => 1.0, "air_pocket_probability" => 0.5, "mossiness" => 0.8]]);
		}
		if(in_array($biome, [6, 184], true)){
			$addGroup("ruined_portal_swamp", [["placement" => "on_ocean_floor", "weight" => 1.0, "air_pocket_probability" => 0.0, "mossiness" => 0.5]]);
		}
		if(in_array($biome, [0, 10, 24, 44, 45, 46, 47, 48, 49, 50], true)){
			$addGroup("ruined_portal_ocean", [["placement" => "on_ocean_floor", "weight" => 1.0, "air_pocket_probability" => 0.0, "mossiness" => 0.8]]);
		}
		if(in_array($biome, [
			3, 25, 34, 36, 37, 38, 39, 131, 163, 164, 165, 166, 167, 177, 179, 180, 181, 182, 185,
		], true)){
			$addGroup("ruined_portal_mountain", self::PORTAL_MOUNTAIN_SETUPS);
		}
		if(in_array($biome, [
			1, 4, 5, 7, 11, 12, 14, 16, 26, 27, 29, 30, 32, 35, 129, 132, 133, 140, 155, 158, 159, 160, 174, 175, 178,
		], true)){
			$addGroup("ruined_portal", self::PORTAL_STANDARD_SETUPS);
		}
		if($setupGroups === []){
			$addGroup("ruined_portal", self::PORTAL_STANDARD_SETUPS);
		}

		//Each matching vanilla portal configuration has structure-set weight 1.
		$setups = $setupGroups[$random->nextBoundedInt(count($setupGroups))];
		$setup = $setups[0];
		if(count($setups) > 1){
			$totalWeight = array_sum(array_column($setups, "weight"));
			$roll = $random->nextFloat() * $totalWeight;
			foreach($setups as $candidate){
				$roll -= $candidate["weight"];
				if($roll < 0.0){
					$setup = $candidate;
					break;
				}
			}
		}
		$placement = $setup["placement"];

		$variant = $this->native->getStructureVariant("ruined_portal", $x, $z);
		if($variant !== null){
			$giant = $variant["giant"];
			$idx = $giant ? max(1, min(3, $variant["start"])) : max(1, min(10, $variant["start"]));
			$rotation = $variant["rotation"] & 3;
			$mirror = $variant["mirror"];
			if($variant["underground"]){
				$placement = $variant["biome"] === 3 ? "in_mountain" : "underground";
			}elseif($placement === "underground" || $placement === "in_mountain"){
				$placement = "on_land_surface";
			}
			$airpocket = $variant["airpocket"] && ($placement === "underground" || $placement === "in_mountain");
		}else{
			$giant = $random->nextFloat() < 0.05;
			$idx = $giant ? (1 + $random->nextBoundedInt(3)) : (1 + $random->nextBoundedInt(10));
			$rotation = $random->nextBoundedInt(4);
			$mirror = $random->nextFloat() >= 0.5;
			$airPocketProb = $setup["air_pocket_probability"] ?? 0.5;
			$airpocket = $random->nextFloat() < $airPocketProb;
		}

		$name = "ruined_portal/" . ($giant ? "giant_portal_$idx" : "portal_$idx");
		$template = $this->template($name);
		if($template === null){
			return [];
		}
		$template = self::applyPortalSetup($template, $setup, $random);
		if($mirror){
			$template = $template->mirrored(false);
		}
		$template = $template->rotated($rotation);

		$px = $x + 8 - ($template->sizeX >> 1);
		$pz = $z + 8 - ($template->sizeZ >> 1);
		$minX = $px;
		$maxX = $px + $template->sizeX - 1;
		$minZ = $pz;
		$maxZ = $pz + $template->sizeZ - 1;
		$height = $this->surface(intdiv($minX + $maxX, 2), intdiv($minZ + $maxZ, 2));
		$topCandidate = match($placement){
			"in_mountain" => self::choosePortalHeight(70, $height - $template->sizeY, $random),
			"underground" => self::choosePortalHeight(self::PORTAL_MIN_Y, $height - $template->sizeY, $random),
			"partly_buried" => $height - $template->sizeY + 2 + $random->nextBoundedInt(7),
			default => $height,
		};

		//Descend until three footprint corners have a solid surface at this height.
		for($floorY = $topCandidate; $floorY > self::PORTAL_MIN_Y; --$floorY){
			$supported = 0;
			foreach([[$minX, $minZ], [$maxX, $minZ], [$minX, $maxZ], [$maxX, $maxZ]] as [$cornerX, $cornerZ]){
				if($this->surface($cornerX, $cornerZ) >= $floorY && ++$supported === 3){
					break;
				}
			}
			if($supported >= 3){
				break;
			}
		}
		$flags = 0;
		if(!$airpocket){
			$flags |= PlacedPiece::KEEP_AIR;
		}
		if($placement === "on_ocean_floor" || $floorY < self::SEA_LEVEL){
			$flags |= PlacedPiece::FLOOD;
		}
		if($placement === "on_land_surface" || $placement === "on_ocean_floor"){
			$flags |= PlacedPiece::FOUNDATION;
		}
		return [new PlacedPiece($template, $px, $floorY, $pz, $flags, VanillaBlocks::DIRT()->getStateId(), $this->collectChests("ruined_portal", $x, $z))];
	}

	/**
	 * Applies datapack ruined_portal setup weathering (replace_with_blackstone
	 * and mossiness) while preserving stair/slab orientation.
	 *
	 * @param array{replace_with_blackstone?: bool, mossiness?: float} $setup
	 */
	public static function applyPortalSetup(StructureTemplate $template, array $setup, Random $random) : StructureTemplate{
		$blackstone = $setup["replace_with_blackstone"] ?? false;
		$mossiness = $setup["mossiness"] ?? 0.0;
		if(!$blackstone && $mossiness <= 0.0){
			return $template;
		}

		$registry = RuntimeBlockStateRegistry::getInstance();
		$stoneBricks = VanillaBlocks::STONE_BRICKS()->getTypeId();
		$crackedBricks = VanillaBlocks::CRACKED_STONE_BRICKS()->getTypeId();
		$mossyBricks = VanillaBlocks::MOSSY_STONE_BRICKS()->getTypeId();
		$chiseledBricks = VanillaBlocks::CHISELED_STONE_BRICKS()->getTypeId();
		$cobble = VanillaBlocks::COBBLESTONE()->getTypeId();
		$brickStairs = VanillaBlocks::STONE_BRICK_STAIRS()->getTypeId();
		$brickSlab = VanillaBlocks::STONE_BRICK_SLAB()->getTypeId();

		$bsBricks = VanillaBlocks::POLISHED_BLACKSTONE_BRICKS()->getStateId();
		$bsCracked = VanillaBlocks::CRACKED_POLISHED_BLACKSTONE_BRICKS()->getStateId();
		$bsChiseled = VanillaBlocks::CHISELED_POLISHED_BLACKSTONE()->getStateId();
		$bsRaw = VanillaBlocks::BLACKSTONE()->getStateId();
		$mossyBricksId = VanillaBlocks::MOSSY_STONE_BRICKS()->getStateId();
		$mossyCobbleId = VanillaBlocks::MOSSY_COBBLESTONE()->getStateId();

		$blocks = $template->blocks;
		$modified = false;
		foreach($blocks as $index => $stateId){
			$block = $registry->fromStateId($stateId);
			$typeId = $block->getTypeId();
			if($blackstone){
				if($typeId === $stoneBricks || $typeId === $mossyBricks){
					$blocks[$index] = $bsBricks;
					$modified = true;
				}elseif($typeId === $crackedBricks){
					$blocks[$index] = $bsCracked;
					$modified = true;
				}elseif($typeId === $chiseledBricks){
					$blocks[$index] = $bsChiseled;
					$modified = true;
				}elseif($typeId === $cobble){
					$blocks[$index] = $bsRaw;
					$modified = true;
				}elseif($typeId === $brickStairs && $block instanceof Stair){
					$replacement = VanillaBlocks::POLISHED_BLACKSTONE_BRICK_STAIRS()
						->setFacing($block->getFacing())
						->setUpsideDown($block->isUpsideDown())
						->setShape($block->getShape());
					$blocks[$index] = $replacement->getStateId();
					$modified = true;
				}elseif($typeId === $brickSlab && $block instanceof Slab){
					$replacement = VanillaBlocks::POLISHED_BLACKSTONE_BRICK_SLAB()
						->setSlabType($block->getSlabType());
					$blocks[$index] = $replacement->getStateId();
					$modified = true;
				}
			}elseif($mossiness > 0.0){
				if($typeId === $stoneBricks && $random->nextFloat() < $mossiness){
					$blocks[$index] = $mossyBricksId;
					$modified = true;
				}elseif($typeId === $cobble && $random->nextFloat() < $mossiness){
					$blocks[$index] = $mossyCobbleId;
					$modified = true;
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
			$template->tileBlocks,
			$template->jigsaws,
			$template->markers,
			$template->tileItems,
			$template->lootTables
		);
	}

	private static function choosePortalHeight(int $min, int $max, Random $random) : int{
		return $min < $max ? $min + $random->nextBoundedInt($max - $min + 1) : $max;
	}
}
