<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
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

	private function idx(int $x, int $y, int $z) : int{
		return ($x * $this->sizeY + $y) * $this->sizeZ + $z;
	}
}
