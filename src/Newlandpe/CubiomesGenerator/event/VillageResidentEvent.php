<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\event;

use pocketmine\event\Event;
use pocketmine\world\Position;

/** A new village has a resident slot. Entity plugins handle spawning on the main thread. */
final class VillageResidentEvent extends Event{

	public function __construct(
		public readonly Position $position,
		public readonly string $biome,
		public readonly string $profession,
		public readonly int $age,
		public readonly bool $zombie
	){}
}
