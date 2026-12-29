<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use Newlandpe\CubiomesGenerator\structure\template\BlockRotator;
use pocketmine\block\Block;
use function max;
use function min;

/**
 * Local-coordinate voxel canvas mirroring vanilla StructurePiece primitives.
 * Allows building structures cleanly in a canonical orientation and rotating
 * the resulting StructureTemplate (including directional block states and tiles).
 */
final class PieceCanvas{

	/** @var array<int, int> */
	private array $blocks = [];

	/** @var array<int, Block> */
	private array $tiles = [];

	public function __construct(
		public readonly int $sizeX,
		public readonly int $sizeY,
		public readonly int $sizeZ
	){}

	public function inBounds(int $x, int $y, int $z) : bool{
		return $x >= 0 && $x < $this->sizeX
			&& $y >= 0 && $y < $this->sizeY
			&& $z >= 0 && $z < $this->sizeZ;
	}

	public function set(int $x, int $y, int $z, int $stateId) : void{
		if(!$this->inBounds($x, $y, $z)){
			return;
		}
		$this->blocks[$this->idx($x, $y, $z)] = $stateId;
	}

	public function get(int $x, int $y, int $z) : ?int{
		if(!$this->inBounds($x, $y, $z)){
			return null;
		}
		return $this->blocks[$this->idx($x, $y, $z)] ?? null;
	}

	public function setTile(int $x, int $y, int $z, Block $block) : void{
		if(!$this->inBounds($x, $y, $z)){
			return;
		}
		$index = $this->idx($x, $y, $z);
		$clone = clone $block;
		$this->blocks[$index] = $clone->getStateId();
		$this->tiles[$index] = $clone;
	}

	public function fill(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $stateId) : void{
		[$minX, $maxX] = [min($x0, $x1), max($x0, $x1)];
		[$minY, $maxY] = [min($y0, $y1), max($y0, $y1)];
		[$minZ, $maxZ] = [min($z0, $z1), max($z0, $z1)];
		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					$this->set($x, $y, $z, $stateId);
				}
			}
		}
	}

	public function fillHollow(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $edge, int $inside) : void{
		[$minX, $maxX] = [min($x0, $x1), max($x0, $x1)];
		[$minY, $maxY] = [min($y0, $y1), max($y0, $y1)];
		[$minZ, $maxZ] = [min($z0, $z1), max($z0, $z1)];
		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					$isEdge = $x === $minX || $x === $maxX
						|| $y === $minY || $y === $maxY
						|| $z === $minZ || $z === $maxZ;
					$this->set($x, $y, $z, $isEdge ? $edge : $inside);
				}
			}
		}
	}

	/** @param \Closure(int, int, int) : int $selector */
	public function fillRandom(int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, \Closure $selector, bool $skipExistingAir = false) : void{
		[$minX, $maxX] = [min($x0, $x1), max($x0, $x1)];
		[$minY, $maxY] = [min($y0, $y1), max($y0, $y1)];
		[$minZ, $maxZ] = [min($z0, $z1), max($z0, $z1)];
		$air = Block::EMPTY_STATE_ID;
		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					if($skipExistingAir && ($this->get($x, $y, $z) ?? $air) === $air){
						continue;
					}
					$this->set($x, $y, $z, $selector($x, $y, $z));
				}
			}
		}
	}

	public function toTemplate(int $rotation = 0) : StructureTemplate{
		return (new StructureTemplate($this->sizeX, $this->sizeY, $this->sizeZ, $this->blocks, $this->tiles))->rotated($rotation & 3);
	}

	/**
	 * Converts canonical (+z forward) coordinates to world orientation matching cubiomes rotPos():
	 * rot 0 (NORTH): (x, D-1-z) -> mirrored(false)
	 * rot 1 (EAST):  (z, x)     -> mirrored(false)->rotated(1)
	 * rot 2 (SOUTH): (x, z)     -> identity
	 * rot 3 (WEST):  (D-1-z, x) -> rotated(1)
	 */
	public function toOrientedTemplate(int $cubiomesRot) : StructureTemplate{
		$template = new StructureTemplate($this->sizeX, $this->sizeY, $this->sizeZ, $this->blocks, $this->tiles);
		return match($cubiomesRot & 3){
			0 => $template->mirrored(false),
			1 => $template->mirrored(false)->rotated(1),
			2 => $template,
			default => $template->rotated(1),
		};
	}

	/** Applies vanilla StructurePiece's direction-specific local-to-world mapping. */
	public function toLegacyOrientation(int $direction) : StructureTemplate{
		$direction &= 3;
		$sizeX = ($direction & 1) === 0 ? $this->sizeX : $this->sizeZ;
		$sizeZ = ($direction & 1) === 0 ? $this->sizeZ : $this->sizeX;
		$transformState = static function(int $stateId) use ($direction) : int{
			if($direction === 2 || $direction === 3){
				$stateId = BlockRotator::mirrorStateId($stateId, false);
			}
			if($direction === 1 || $direction === 3){
				$stateId = BlockRotator::rotateStateId($stateId, 1);
			}
			return $stateId;
		};
		$depth = $this->sizeZ;
		$map = static fn(int $x, int $z) : array => match($direction){
			0 => [$x, $depth - 1 - $z],
			1 => [$z, $x],
			2 => [$x, $z],
			default => [$depth - 1 - $z, $x],
		};
		$blocks = [];
		foreach($this->blocks as $index => $stateId){
			$z = $index % $this->sizeZ;
			$rest = intdiv($index, $this->sizeZ);
			$x = intdiv($rest, $this->sizeY);
			$y = $rest % $this->sizeY;
			[$wx, $wz] = $map($x, $z);
			$blocks[($wx * $this->sizeY + $y) * $sizeZ + $wz] = $transformState($stateId);
		}
		$tiles = [];
		foreach($this->tiles as $index => $block){
			$z = $index % $this->sizeZ;
			$rest = intdiv($index, $this->sizeZ);
			$x = intdiv($rest, $this->sizeY);
			$y = $rest % $this->sizeY;
			[$wx, $wz] = $map($x, $z);
			$transformed = clone $block;
			if($direction === 2 || $direction === 3){
				$transformed = BlockRotator::mirror($transformed, false);
			}
			if($direction === 1 || $direction === 3){
				$transformed = BlockRotator::rotate($transformed, 1);
			}
			$tiles[($wx * $this->sizeY + $y) * $sizeZ + $wz] = $transformed;
		}
		return new StructureTemplate($sizeX, $this->sizeY, $sizeZ, $blocks, $tiles);
	}

	/**
	 * Inverse of toOrientedTemplate(): maps world offset (dx, dz) from piece bb0
	 * back to canonical local (lx, lz) before orientation.
	 *
	 * @return array{int, int}
	 */
	public static function worldOffsetToLocal(int $dx, int $dz, int $sizeX, int $sizeZ, int $cubiomesRot) : array{
		return match($cubiomesRot & 3){
			0 => [$dx, $sizeZ - 1 - $dz],
			1 => [$dz, $dx],
			2 => [$dx, $dz],
			default => [$dz, $sizeZ - 1 - $dx],
		};
	}

	private function idx(int $x, int $y, int $z) : int{
		return ($x * $this->sizeY + $y) * $this->sizeZ + $z;
	}
}
