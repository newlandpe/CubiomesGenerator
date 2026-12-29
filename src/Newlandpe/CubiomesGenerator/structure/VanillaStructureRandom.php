<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use pocketmine\utils\Random;
use function intdiv;
use InvalidArgumentException;

/** Java's 48-bit worldgen random stream used to seed structure starts. */
final class VanillaStructureRandom extends Random{
	private const MULTIPLIER = 0x5DEECE66D;
	private const ADDEND = 0xB;
	private const MASK = 0xFFFFFFFFFFFF;

	private int $state = 0;

	public function __construct(int $seed = 0){
		parent::__construct(0);
		$this->setSeed($seed);
	}

	public function setSeed(int $seed) : void{
		parent::setSeed($seed);
		$this->state = ($seed ^ self::MULTIPLIER) & self::MASK;
	}

	public function setLargeFeatureSeed(int $worldSeed, int $chunkX, int $chunkZ) : void{
		$this->setSeed($worldSeed);
		$a = $this->nextLong();
		$b = $this->nextLong();
		$this->setSeed(
			self::multiplyLongByInt($a, $chunkX)
			^ self::multiplyLongByInt($b, $chunkZ)
			^ $worldSeed
		);
	}

	/** Java LegacyPositionalRandom::at(BlockPos), including its forked source. */
	public static function atPosition(int $worldSeed, int $x, int $y, int $z) : self{
		$xSeed = self::signedInt32($x * 3_129_871);
		$zSeed = self::multiplyLong($z, 116_129_781);
		$mixed = $xSeed ^ $zSeed ^ $y;
		$positionSeed = self::addLong(
			self::multiplyLong(self::multiplyLong($mixed, $mixed), 42_317_861),
			self::multiplyLong($mixed, 11)
		) >> 16;
		$source = new self($worldSeed);
		return new self($positionSeed ^ $source->nextLong());
	}

	public function nextSignedInt() : int{
		$value = $this->nextBits(32);
		return $value >= 0x80000000 ? $value - 0x100000000 : $value;
	}

	public function nextInt() : int{
		return $this->nextSignedInt();
	}

	public function nextBoundedInt(int $bound) : int{
		if($bound <= 0){
			throw new InvalidArgumentException("Bound must be positive");
		}
		if(($bound & ($bound - 1)) === 0){
			return intdiv($bound * $this->nextBits(31), 0x80000000);
		}
		do{
			$bits = $this->nextBits(31);
			$value = $bits % $bound;
		}while($bits - $value + $bound - 1 >= 0x80000000);
		return $value;
	}

	public function nextFloat() : float{
		return $this->nextBits(24) / 16777216.0;
	}

	public function nextSignedFloat() : float{
		return $this->nextFloat() * 2.0 - 1.0;
	}

	public function nextBoolean() : bool{
		return $this->nextBits(1) !== 0;
	}

	private function nextLong() : int{
		$high = $this->nextBits(32);
		$low = $this->nextBits(32);
		$high = ($high + ($low >= 0x80000000 ? -1 : 0)) & 0xFFFFFFFF;
		return ($high << 32) | $low;
	}

	private function nextBits(int $bits) : int{
		$lowState = $this->state & 0xFFFFFF;
		$highState = $this->state >> 24;
		$lowMultiplier = self::MULTIPLIER & 0xFFFFFF;
		$highMultiplier = self::MULTIPLIER >> 24;
		$lowProduct = $lowState * $lowMultiplier;
		$crossProduct = $lowState * $highMultiplier + $highState * $lowMultiplier;
		$this->state = ($lowProduct + (($crossProduct & 0xFFFFFF) << 24) + self::ADDEND) & self::MASK;
		return $this->state >> (48 - $bits);
	}

	private static function signedInt32(int $value) : int{
		$value &= 0xFFFFFFFF;
		return $value >= 0x80000000 ? $value - 0x100000000 : $value;
	}

	public static function addLong(int $a, int $b) : int{
		$low = ($a & 0xFFFFFFFF) + ($b & 0xFFFFFFFF);
		$high = (($a >> 32) & 0xFFFFFFFF) + (($b >> 32) & 0xFFFFFFFF) + ($low >> 32);
		return (($high & 0xFFFFFFFF) << 32) | ($low & 0xFFFFFFFF);
	}

	/** Multiplication modulo 2^64 without overflowing PHP's signed integer. */
	public static function multiplyLong(int $a, int $b) : int{
		$left = [($a & 0xFFFF), (($a >> 16) & 0xFFFF), (($a >> 32) & 0xFFFF), (($a >> 48) & 0xFFFF)];
		$right = [($b & 0xFFFF), (($b >> 16) & 0xFFFF), (($b >> 32) & 0xFFFF), (($b >> 48) & 0xFFFF)];
		$limbs = [0, 0, 0, 0];
		for($i = 0; $i < 4; ++$i){
			$carry = 0;
			for($j = 0; $j + $i < 4; ++$j){
				$index = $i + $j;
				$product = $limbs[$index] + $left[$i] * $right[$j] + $carry;
				$limbs[$index] = $product & 0xFFFF;
				$carry = $product >> 16;
			}
		}
		return ($limbs[3] << 48) | ($limbs[2] << 32) | ($limbs[1] << 16) | $limbs[0];
	}

	private static function multiplyLongByInt(int $value, int $factor) : int{
		$low = $value & 0xFFFFFFFF;
		$high = ($value >> 32) & 0xFFFFFFFF;
		$lowProduct = $low * $factor;
		$resultLow = $lowProduct & 0xFFFFFFFF;
		$resultHigh = ($high * $factor + ($lowProduct >> 32)) & 0xFFFFFFFF;
		return ($resultHigh << 32) | $resultLow;
	}
}
