<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\placement;

use Cubiomes\WorldGenerator;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\world\format\Chunk;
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
