<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\format\Chunk;
use function floor;
use function max;
use function min;

/** Clears terrain above a piece and builds its foundation. */
final class TerrainAdapter{

	private const MAX_FOUNDATION = 24;

	private const MAX_CLEARING = 32;

	/** @var array<int, bool> */
	private array $open = [];

	public function __construct(
		private readonly WorldGenerator $native,
		private readonly int $minY,
		private readonly int $maxY
	){}

	public function adapt(Chunk $chunk, int $chunkX, int $chunkZ, PlacedPiece $piece) : void{
		if(($piece->flags & PlacedPiece::CARVE_CAVERN) !== 0){
			$this->carveCavern($chunk, $chunkX, $chunkZ, $piece);
		}
		if(($piece->flags & (PlacedPiece::CLEAR | PlacedPiece::FOUNDATION)) === 0){
			return;
		}
		$t = $piece->template;
		$x0 = max($piece->x, $chunkX << 4);
		$x1 = min($piece->x + $t->sizeX - 1, ($chunkX << 4) + 15);
		$z0 = max($piece->z, $chunkZ << 4);
		$z1 = min($piece->z + $t->sizeZ - 1, ($chunkZ << 4) + 15);

		for($wx = $x0; $wx <= $x1; ++$wx){
			for($wz = $z0; $wz <= $z1; ++$wz){
				$x = $wx & 15;
				$z = $wz & 15;
				if(($piece->flags & PlacedPiece::CLEAR) !== 0){
					//cut the hillside (and overhanging foliage) above the piece
					$top = $piece->y + $t->sizeY;
					$limit = min($this->maxY, max($this->native->getSurfaceHeight($wx, $wz) + 8, $top + 4));
					for($y = max($top, $this->minY); $y <= min($limit, $top + self::MAX_CLEARING); ++$y){
						$chunk->setBlockStateId($x, $y, $z, Block::EMPTY_STATE_ID);
					}
				}
				if(($piece->flags & PlacedPiece::FOUNDATION) === 0 || $piece->foundation === null){
					continue;
				}
				//only under columns which have something solid in the lowest layer
				$floor = $t->blocks[$t->index($wx - $piece->x, 0, $wz - $piece->z)] ?? null;
				if($floor === null || $floor === Block::EMPTY_STATE_ID){
					continue;
				}
				for($y = $piece->y - 1; $y >= max($this->minY, $piece->y - self::MAX_FOUNDATION); --$y){
					if(!$this->isOpen($chunk->getBlockStateId($x, $y, $z))){
						break;
					}
					$chunk->setBlockStateId($x, $y, $z, $piece->foundation);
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
		$bedrockId = VanillaBlocks::BEDROCK()->getStateId();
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
					if($chunk->getBlockStateId($x, $y, $z) !== $bedrockId){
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
