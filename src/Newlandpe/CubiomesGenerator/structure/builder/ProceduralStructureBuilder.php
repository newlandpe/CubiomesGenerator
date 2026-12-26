<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use pocketmine\block\Block;
use function abs;
use function min;

/** Shared voxel helpers of builders which generate structures from code. */
abstract class ProceduralStructureBuilder implements StructureBuilder{

	public function __construct(protected readonly WorldGenerator $native){}

	protected const SEA_LEVEL = Dimension::SEA_LEVEL;

	protected const OVERWORLD_MIN_Y = Dimension::OVERWORLD_MIN_Y + 1;

	protected const OVERWORLD_MAX_Y = Dimension::OVERWORLD_MAX_Y - 1;

	protected const NETHER_END_MIN_Y = Dimension::NETHER_END_MIN_Y + 1;

	protected const NETHER_END_MAX_Y = Dimension::NETHER_END_MAX_Y - 1;

	/** @param array<string, string> $props */
	protected static function block(string $javaName, Block $fallback, array $props = []) : Block{
		return JavaBlockTranslator::translate($javaName, $props) ?? clone $fallback;
	}

	/** @param array<string, string> $props */
	protected static function state(string $javaName, Block $fallback, array $props = []) : int{
		return self::block($javaName, $fallback, $props)->getStateId();
	}

	protected static function idx(int $x, int $y, int $z, int $sy, int $sz) : int{
		return ($x * $sy + $y) * $sz + $z;
	}

	/** @param array<int, int> $blocks */
	protected static function fillBox(array &$blocks, int $sy, int $sz, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $stateId) : void{
		for($x = $x0; $x <= $x1; ++$x){
			for($y = $y0; $y <= $y1; ++$y){
				for($z = $z0; $z <= $z1; ++$z){
					$blocks[self::idx($x, $y, $z, $sy, $sz)] = $stateId;
				}
			}
		}
	}

	/**
	 * @param array<int, int>   $blocks
	 * @param array<int, Block> $tiles
	 */
	protected static function setTile(array &$blocks, array &$tiles, int $sy, int $sz, int $x, int $y, int $z, Block $block) : void{
		$index = self::idx($x, $y, $z, $sy, $sz);
		$clone = clone $block;
		$blocks[$index] = $clone->getStateId();
		$tiles[$index] = $clone;
	}

	/** @param array<int, int> $blocks */
	protected static function carveArchways(array &$blocks, int $sx, int $sy, int $sz, int $floorY, int $air) : void{
		$top = min($sy - 2, $floorY + 2);
		if($top < $floorY){
			return;
		}
		$midX = $sx >> 1;
		$midZ = $sz >> 1;
		if($sx >= 5){
			self::fillBox($blocks, $sy, $sz, $midX - 1, $floorY, 0, $midX + 1, $top, 0, $air);
			self::fillBox($blocks, $sy, $sz, $midX - 1, $floorY, $sz - 1, $midX + 1, $top, $sz - 1, $air);
		}
		if($sz >= 5){
			self::fillBox($blocks, $sy, $sz, 0, $floorY, $midZ - 1, 0, $top, $midZ + 1, $air);
			self::fillBox($blocks, $sy, $sz, $sx - 1, $floorY, $midZ - 1, $sx - 1, $top, $midZ + 1, $air);
		}
	}

	protected static function withinReach(int $px, int $pz, int $sx, int $sz, int $ox, int $oz, int $reach) : bool{
		return abs($px - $ox) <= $reach && abs($px + $sx - $ox) <= $reach
			&& abs($pz - $oz) <= $reach && abs($pz + $sz - $oz) <= $reach;
	}
}
