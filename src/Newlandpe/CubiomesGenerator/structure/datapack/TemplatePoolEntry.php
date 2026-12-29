<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

/** One weighted entry in a vanilla Java worldgen template_pool JSON. */
final class TemplatePoolEntry{

	public function __construct(
		public readonly string $location,
		public readonly int $weight,
		public readonly string $projection = "rigid",
		public readonly ?string $processors = null,
		public readonly bool $isEmpty = false
	){}
}
