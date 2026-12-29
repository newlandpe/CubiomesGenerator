<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use pocketmine\utils\Random;
use InvalidArgumentException;

/** Minecraft 1.21 Xoroshiro streams used by decoration and structure post-processing. */
final class VanillaDecorationRandom extends Random{
	private const GOLDEN_RATIO = -7046029254386353131;
	private const SILVER_RATIO = 7640891576956012809;
	private const STAFFORD_13_A = -4658895280553007687;
	private const STAFFORD_13_B = -7723592293110705685;

	private int $lo = 0;
	private int $hi = 0;
	private bool $chunkRandomSemantics = true;

	public function __construct(int $worldSeed, int $chunkX, int $chunkZ, int $featureIndex, int $step){
		parent::__construct(0);
		$this->setSeed($worldSeed);
		$a = $this->nextChunkLong() | 1;
		$b = $this->nextChunkLong() | 1;
		$blockX = $chunkX << 4;
		$blockZ = $chunkZ << 4;
		$decorationSeed = VanillaStructureRandom::addLong(
			VanillaStructureRandom::multiplyLong($blockX, $a),
			VanillaStructureRandom::multiplyLong($blockZ, $b)
		) ^ $worldSeed;
		$this->setSeed(VanillaStructureRandom::addLong($decorationSeed, $featureIndex + $step * 10000));
	}

	/** Minecraft 1.21 RandomState#getOrCreateRandomFactory("worldgen_region_random").at(chunk origin). */
	public static function forWorldGenRegion(int $worldSeed, int $chunkX, int $chunkZ) : self{
		$root = new self(0, 0, 0, 0, 0);
		$root->chunkRandomSemantics = false;
		$root->setSeed($worldSeed);
		$factoryLo = $root->nextRawLong();
		$factoryHi = $root->nextRawLong();

		$hash = hash("md5", "minecraft:worldgen_region_random", true);
		$keyRandom = new self(0, 0, 0, 0, 0);
		$keyRandom->chunkRandomSemantics = false;
		$keyRandom->setState($factoryLo ^ self::readLongBigEndian($hash, 0), $factoryHi ^ self::readLongBigEndian($hash, 8));
		$regionFactoryLo = $keyRandom->nextRawLong();
		$regionFactoryHi = $keyRandom->nextRawLong();

		$positionSeed = self::positionSeed($chunkX << 4, 0, $chunkZ << 4);
		$region = new self(0, 0, 0, 0, 0);
		$region->chunkRandomSemantics = false;
		$region->setState($regionFactoryLo ^ $positionSeed, $regionFactoryHi);
		return $region;
	}

	public function setSeed(int $seed) : void{
		parent::setSeed($seed);
		$value = $seed ^ self::SILVER_RATIO;
		$this->lo = self::mixStafford13($value);
		$this->hi = self::mixStafford13(VanillaStructureRandom::addLong($value, self::GOLDEN_RATIO));
		if(($this->lo | $this->hi) === 0){
			$this->lo = self::GOLDEN_RATIO;
			$this->hi = self::SILVER_RATIO;
		}
	}

	public function nextInt() : int{
		return $this->chunkRandomSemantics
			? self::signedInt32($this->nextBits(32))
			: self::signedInt32($this->nextRawLong() & 0xFFFFFFFF);
	}

	public function nextBoundedInt(int $bound) : int{
		if($bound <= 0){
			throw new InvalidArgumentException("Bound must be positive");
		}
		if($this->chunkRandomSemantics){
			if(($bound & ($bound - 1)) === 0){
				return intdiv($bound * $this->nextBits(31), 0x80000000);
			}
			do{
				$bits = $this->nextBits(31);
				$value = $bits % $bound;
			}while($bits - $value + $bound - 1 >= 0x80000000);
			return $value;
		}
		$threshold = ((-$bound) & 0xFFFFFFFF) % $bound;
		do{
			$product = ($this->nextInt() & 0xFFFFFFFF) * $bound;
			$low = $product & 0xFFFFFFFF;
		}while($low < $threshold);
		return ($product >> 32) & 0xFFFFFFFF;
	}

	public function nextFloat() : float{
		return $this->nextBits(24) / 16777216.0;
	}

	public function nextSignedFloat() : float{
		return $this->nextFloat() * 2.0 - 1.0;
	}

	public function nextBoolean() : bool{
		return $this->chunkRandomSemantics ? $this->nextBits(1) !== 0 : ($this->nextRawLong() & 1) !== 0;
	}

	/** One signed 64-bit worldgen draw, used by structure entity loot seeds. */
	public function nextLongValue() : int{
		return $this->chunkRandomSemantics ? $this->nextChunkLong() : $this->nextRawLong();
	}

	private function nextChunkLong() : int{
		$high = self::signedInt32($this->nextBits(32));
		$low = self::signedInt32($this->nextBits(32));
		return VanillaStructureRandom::addLong($high << 32, $low);
	}

	private function nextBits(int $bits) : int{
		return ($this->nextRawLong() >> (64 - $bits)) & ((1 << $bits) - 1);
	}

	private function nextRawLong() : int{
		$lo = $this->lo;
		$hi = $this->hi;
		$hiXor = $hi ^ $lo;
		$result = VanillaStructureRandom::addLong(self::rotateLeft(VanillaStructureRandom::addLong($lo, $hi), 17), $lo);
		$this->lo = self::rotateLeft($lo, 49) ^ $hiXor ^ ($hiXor << 21);
		$this->hi = self::rotateLeft($hiXor, 28);
		return $result;
	}

	private function setState(int $lo, int $hi) : void{
		$this->lo = $lo;
		$this->hi = $hi;
		if(($lo | $hi) === 0){
			$this->lo = self::GOLDEN_RATIO;
			$this->hi = self::SILVER_RATIO;
		}
	}

	private static function positionSeed(int $x, int $y, int $z) : int{
		$xProduct = $x * 3_129_871;
		$xSeed = self::signedInt32($xProduct);
		$zSeed = VanillaStructureRandom::multiplyLong($z, 116_129_781);
		$mixed = $xSeed ^ $zSeed ^ $y;
		return VanillaStructureRandom::addLong(
			VanillaStructureRandom::multiplyLong(VanillaStructureRandom::multiplyLong($mixed, $mixed), 42_317_861),
			VanillaStructureRandom::multiplyLong($mixed, 11)
		) >> 16;
	}

	private static function readLongBigEndian(string $bytes, int $offset) : int{
		$value = 0;
		for($i = 0; $i < 8; ++$i){
			$value = ($value << 8) | ord($bytes[$offset + $i]);
		}
		return $value;
	}

	private static function mixStafford13(int $value) : int{
		$value = VanillaStructureRandom::multiplyLong($value ^ self::unsignedShiftRight($value, 30), self::STAFFORD_13_A);
		$value = VanillaStructureRandom::multiplyLong($value ^ self::unsignedShiftRight($value, 27), self::STAFFORD_13_B);
		return $value ^ self::unsignedShiftRight($value, 31);
	}

	private static function rotateLeft(int $value, int $distance) : int{
		return ($value << $distance) | (($value >> (64 - $distance)) & ((1 << $distance) - 1));
	}

	private static function unsignedShiftRight(int $value, int $distance) : int{
		return ($value >> $distance) & ((1 << (64 - $distance)) - 1);
	}

	private static function signedInt32(int $value) : int{
		$value &= 0xFFFFFFFF;
		return $value >= 0x80000000 ? $value - 0x100000000 : $value;
	}
}
