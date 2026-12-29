<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\vegetation;

/**
 * Parsed Java Edition worldgen/configured_feature vegetation definition with
 * block state providers already resolved to PocketMine runtime state IDs.
 */
final readonly class VegetationFeature{

	/**
	 * @param array<string, mixed> $config
	 */
	public function __construct(
		public string $id,
		public string $type,
		public array $config
	){}
}
