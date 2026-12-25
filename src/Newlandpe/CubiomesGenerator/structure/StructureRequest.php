<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

/** A structure which the planner has to turn into pieces. */
final class StructureRequest{

	/** @param array<string, mixed> $data the raw entry, including type specific fields */
	public function __construct(
		public readonly string $type,
		public readonly int $x,
		public readonly int $z,
		public readonly array $data = []
	){}
}
