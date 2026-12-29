<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\locate;

/** Immutable result of a biome or structure search. */
final class LocateResult{

	public function __construct(
		public readonly string $name,
		public readonly int $x,
		public readonly ?int $y,
		public readonly int $z,
		public readonly int $distance
	){}

	/** @return array{name: string, x: int, y: ?int, z: int, distance: int} */
	public function toArray() : array{
		return [
			"name" => $this->name,
			"x" => $this->x,
			"y" => $this->y,
			"z" => $this->z,
			"distance" => $this->distance,
		];
	}

	/** @param array{name: string, x: int, y: ?int, z: int, distance: int} $data */
	public static function fromArray(array $data) : self{
		return new self(
			$data["name"],
			$data["x"],
			$data["y"],
			$data["z"],
			$data["distance"]
		);
	}
}
