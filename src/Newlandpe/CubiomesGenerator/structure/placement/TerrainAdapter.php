<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\generator\Dimension;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\format\Chunk;
use function ceil;
use function floor;
use function max;
use function min;
use function sqrt;

/** Clears terrain above/around a piece and builds its foundation or sloped beard mound. */
final class TerrainAdapter{

	private const MAX_FOUNDATION = 24;

	private const MAX_CLEARING = 14;

	private const OVERHANG_HEADROOM = 4;

	/** @var array<int, bool> */
	private array $open = [];

	private readonly int $dirtId;
	private readonly int $grassId;
	private readonly int $sandstoneId;
	private readonly int $sandId;
	private readonly int $bedrockId;

	public function __construct(
		private readonly WorldGenerator $native,
		private readonly int $minY,
		private readonly int $maxY
	){
		$this->dirtId = VanillaBlocks::DIRT()->getStateId();
		$this->grassId = VanillaBlocks::GRASS()->getStateId();
		$this->sandstoneId = VanillaBlocks::SANDSTONE()->getStateId();
		$this->sandId = VanillaBlocks::SAND()->getStateId();
		$this->bedrockId = VanillaBlocks::BEDROCK()->getStateId();
	}

	public function adapt(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		$this->adaptFoundation($chunk, $chunkX, $chunkZ, $piece);
		$this->adaptClearing($chunk, $chunkX, $chunkZ, $piece);
	}

	public function adaptFoundation(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		if(($piece->flags & PlacedPiece::FOUNDATION) === 0 || $piece->foundation === null){
			return;
		}
		$t = $piece->template;
		$px1 = $piece->x + $t->sizeX - 1;
		$pz1 = $piece->z + $t->sizeZ - 1;
		$margin = ($piece->flags & PlacedPiece::BEARD_THIN) !== 0 ? PlacedPiece::BEARD_MARGIN : 0;
		$x0 = max($piece->x - $margin, $chunkX << 4);
		$x1 = min($px1 + $margin, ($chunkX << 4) + 15);
		$z0 = max($piece->z - $margin, $chunkZ << 4);
		$z1 = min($pz1 + $margin, ($chunkZ << 4) + 15);
		$minFillY = max($this->minY, $piece->y - self::MAX_FOUNDATION);

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$dx = max(0, $piece->x - $wx, $wx - $px1);
				$dz = max(0, $piece->z - $wz, $wz - $pz1);
				$distSq = $dx * $dx + $dz * $dz;
				if($distSq > $margin * $margin){
					continue;
				}
				$clampedX = min(max($wx, $piece->x), $px1);
				$clampedZ = min(max($wz, $piece->z), $pz1);
				//only under or beside columns which have something solid in the lowest layer
				$floor = $t->blocks[$t->index($clampedX - $piece->x, 0, $clampedZ - $piece->z)] ?? null;
				if($floor === null || $floor === Block::EMPTY_STATE_ID){
					continue;
				}
				$x = $wx & 15;
				$z = $wz & 15;
				if($distSq === 0){
					for($y = $piece->y - 1; $y >= $minFillY; --$y){
						if(!$this->isOpen($chunk->getBlockStateId($x, $y, $z))){
							break;
						}
						$chunk->setBlockStateId($x, $y, $z, $piece->foundation);
					}
					continue;
				}

				$dist = (int) ceil(sqrt((float) $distSq));
				$moundTop = $piece->y - $dist;
				if($moundTop < $minFillY){
					continue;
				}
				$cap = $piece->foundation;
				if($piece->foundation === $this->dirtId && $moundTop > Dimension::SEA_LEVEL){
					$cap = $this->grassId;
				}elseif($piece->foundation === $this->sandstoneId){
					$cap = $this->sandId;
				}
				for($y = $moundTop; $y >= $minFillY; --$y){
					if(!$this->isOpen($chunk->getBlockStateId($x, $y, $z))){
						break;
					}
					$chunk->setBlockStateId($x, $y, $z, $y === $moundTop ? $cap : $piece->foundation);
				}
			}
		}
	}

	/** Fills the explicit columns used by vanilla StructurePiece::fillColumnDown(). */
	public function fillColumnsDown(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		if($piece->foundation === null){
			return;
		}
		foreach($piece->fillDownColumns as [$localX, $localZ]){
			$wx = $piece->x + $localX;
			$wz = $piece->z + $localZ;
			if(($wx >> 4) !== $chunkX || ($wz >> 4) !== $chunkZ){
				continue;
			}
			$x = $wx & 15;
			$z = $wz & 15;
			for($y = $piece->y - 1; $y > $this->minY + 1; --$y){
				if(!$this->isOpen($chunk->getBlockStateId($x, $y, $z))){
					break;
				}
				$chunk->setBlockStateId($x, $y, $z, $piece->foundation);
			}
		}
	}

	public function adaptClearing(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		if(($piece->flags & PlacedPiece::CARVE_CAVERN) !== 0){
			$this->carveCavern($chunk, $chunkX, $chunkZ, $piece);
		}
		if(($piece->flags & PlacedPiece::BEARD_THIN) !== 0){
			$this->carveBeardThin($chunk, $chunkX, $chunkZ, $piece);
			return;
		}
		if(($piece->flags & PlacedPiece::CLEAR) === 0){
			return;
		}
		$t = $piece->template;
		$x0 = max($piece->x, $chunkX << 4);
		$x1 = min($piece->x + $t->sizeX - 1, ($chunkX << 4) + 15);
		$z0 = max($piece->z, $chunkZ << 4);
		$z1 = min($piece->z + $t->sizeZ - 1, ($chunkZ << 4) + 15);
		$top = $piece->y + $t->sizeY;
		$clearFrom = max($top, $this->minY);

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$surface = $this->native->getSurfaceHeight($wx, $wz);
				$clearTo = $surface <= $top + self::MAX_CLEARING
					? min($this->maxY, max($surface + 8, $top + 4))
					: min($this->maxY, $top + self::OVERHANG_HEADROOM);
				$x = $wx & 15;
				$z = $wz & 15;
				for($y = $clearFrom; $y <= $clearTo; ++$y){
					$chunk->setBlockStateId($x, $y, $z, Block::EMPTY_STATE_ID);
				}
			}
		}
	}

	/** Clears interior space above the floor and bevels hillside slopes smoothly (vanilla beard_thin). */
	private function carveBeardThin(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		$margin = PlacedPiece::BEARD_MARGIN;
		$t = $piece->template;
		$px1 = $piece->x + $t->sizeX - 1;
		$pz1 = $piece->z + $t->sizeZ - 1;
		$x0 = max($piece->x - $margin, $chunkX << 4);
		$x1 = min($px1 + $margin, ($chunkX << 4) + 15);
		$z0 = max($piece->z - $margin, $chunkZ << 4);
		$z1 = min($pz1 + $margin, ($chunkZ << 4) + 15);
		$top = $piece->y + $t->sizeY;
		$minSafeY = $this->minY + 5;

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$dx = max(0, $piece->x - $wx, $wx - $px1);
				$dz = max(0, $piece->z - $wz, $wz - $pz1);
				$distSq = $dx * $dx + $dz * $dz;
				if($distSq > $margin * $margin){
					continue;
				}
				$dist = $distSq === 0 ? 0 : (int) ceil(sqrt((float) $distSq));
				$surface = $this->native->getSurfaceHeight($wx, $wz);
				$clearFrom = max($minSafeY, $piece->y + 1 + $dist * 2);
				if($clearFrom <= Dimension::SEA_LEVEL && $surface < Dimension::SEA_LEVEL){
					continue;
				}
				$clearTo = $surface <= $top + self::MAX_CLEARING
					? min($this->maxY, max($surface + 8, $top + 3))
					: min($this->maxY, $top + max(0, self::OVERHANG_HEADROOM - $dist));
				if($clearFrom > $clearTo){
					continue;
				}
				$x = $wx & 15;
				$z = $wz & 15;
				for($y = $clearFrom; $y <= $clearTo; ++$y){
					if($chunk->getBlockStateId($x, $y, $z) !== $this->bedrockId){
						$chunk->setBlockStateId($x, $y, $z, Block::EMPTY_STATE_ID);
					}
				}
			}
		}
	}

	/** Carves an organic underground cavern around a piece (vanilla beard_box). */
	private function carveCavern(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		$margin = PlacedPiece::CAVERN_MARGIN;
		$t = $piece->template;
		$px1 = $piece->x + $t->sizeX - 1;
		$pz1 = $piece->z + $t->sizeZ - 1;
		$x0 = max($piece->x - $margin, $chunkX << 4);
		$x1 = min($px1 + $margin, ($chunkX << 4) + 15);
		$z0 = max($piece->z - $margin, $chunkZ << 4);
		$z1 = min($pz1 + $margin, ($chunkZ << 4) + 15);
		$minSafeY = $this->minY + 5;
		$marginSq = (float) ($margin * $margin);

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$dx = max(0, $piece->x - $wx, $wx - $px1);
				$dz = max(0, $piece->z - $wz, $wz - $pz1);
				$distSq = $dx * $dx + $dz * $dz;
				if($distSq > $margin * $margin){
					continue;
				}
				$surface = $this->native->getSurfaceHeight($wx, $wz);
				$roofBump = (($wx * 31 + $wz * 17) & 3) % 3;
				$baseBottom = max($minSafeY, $piece->y);
				$baseTop = min($this->maxY, $surface - 6, $piece->y + $t->sizeY + 5 + $roofBump);
				if($distSq > 0){
					$ratio = $distSq / $marginSq;
					$colBottom = $baseBottom + (int) floor($ratio * 4.0);
					$colTop = $baseTop - (int) floor($ratio * 7.0);
				}else{
					$colBottom = $baseBottom;
					$colTop = $baseTop;
				}
				if($colBottom > $colTop){
					continue;
				}
				$x = $wx & 15;
				$z = $wz & 15;
				for($y = $colBottom; $y <= $colTop; ++$y){
					if($chunk->getBlockStateId($x, $y, $z) !== $this->bedrockId){
						$chunk->setBlockStateId($x, $y, $z, Block::EMPTY_STATE_ID);
					}
				}
			}
		}
	}

	/** Whether a foundation has to fill this block. */
	private function isOpen(int $stateId) : bool{
		if(!isset($this->open[$stateId])){
			$block = RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId);
			$this->open[$stateId] = $block->canBeReplaced() || $block instanceof Liquid || $block instanceof Leaves
				|| $block->getTypeId() === BlockTypeIds::SNOW_LAYER;
		}
		return $this->open[$stateId];
	}
}
