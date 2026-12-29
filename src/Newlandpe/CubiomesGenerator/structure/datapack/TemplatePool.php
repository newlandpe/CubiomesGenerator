<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\datapack;

/** Parsed vanilla Java worldgen template_pool definition. */
final class TemplatePool{

	/** @param list<TemplatePoolEntry> $elements */
	public function __construct(
		public readonly string $name,
		public readonly string $fallback,
		public readonly array $elements
	){}

	public function isEmpty() : bool{
		return $this->elements === [];
	}
}
