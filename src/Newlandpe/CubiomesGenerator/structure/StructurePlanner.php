<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure;

use Cubiomes\WorldGenerator;
use Newlandpe\CubiomesGenerator\structure\builder\AbandonedCampBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\AncientCityBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\BastionBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\BuriedTreasureBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\CoralBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\DesertPyramidBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\DesertWellBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\EndCityBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\EndGatewayBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\EndIslandBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\FortressBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\FossilBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\GeodeBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\IglooBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\JungleTempleBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\MansionBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\MineshaftBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\MonumentBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\NetherFossilBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\OceanRuinBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\PillagerOutpostBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\RuinedPortalBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\RuinedPortalNetherBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\ShipwreckBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\StrongholdBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\StructureBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\SwampHutBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\TrailRuinsBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\TrialChambersBuilder;
use Newlandpe\CubiomesGenerator\structure\builder\VillageBuilder;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\source\Features;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\utils\Random;
use function array_key_first;
use function count;
use function hash;
use function hexdec;
use function substr;

/**
 * Decides which pieces make up a structure and where they go. The result is a
 * pure function of (seed, type, position), so every chunk which a structure
 * touches arrives at the same plan on its own.
 */
final class StructurePlanner{

	private const CACHE_SIZE = 64;

	/** @var array<string, list<PlacedPiece>> */
	private array $cache = [];

	/** @var array<string, StructureBuilder> */
	private readonly array $builders;

	public function __construct(
		?StructureLibrary $library,
		WorldGenerator $native,
		private readonly int $seed
	){
		$args = [$library, $native, $seed];
		$this->builders = [
			"village" => new VillageBuilder(...$args),
			"pillager_outpost" => new PillagerOutpostBuilder(...$args),
			"trail_ruins" => new TrailRuinsBuilder(...$args),
			"ancient_city" => new AncientCityBuilder(...$args),
			"trial_chambers" => new TrialChambersBuilder(...$args),
			"igloo" => new IglooBuilder(...$args),
			"shipwreck" => new ShipwreckBuilder(...$args),
			"ocean_ruin" => new OceanRuinBuilder(...$args),
			"ruined_portal" => new RuinedPortalBuilder(...$args),
			"ruined_portal_n" => new RuinedPortalNetherBuilder(...$args),
			"mansion" => new MansionBuilder(...$args),
			"bastion" => new BastionBuilder(...$args),
			"nether_fossil" => new NetherFossilBuilder(...$args),
			"end_city" => new EndCityBuilder(...$args),
			"coral" => new CoralBuilder($native),
			"fossil" => new FossilBuilder($library, $native, $seed, false),
			"deep_fossil" => new FossilBuilder($library, $native, $seed, true),
			"buried_treasure" => new BuriedTreasureBuilder($native),
			"desert_well" => new DesertWellBuilder($native),
			"geode" => new GeodeBuilder($native),
			"desert_pyramid" => new DesertPyramidBuilder($native),
			"jungle_temple" => new JungleTempleBuilder($native),
			"swamp_hut" => new SwampHutBuilder($native),
			"monument" => new MonumentBuilder($native),
			"mineshaft" => new MineshaftBuilder($native),
			"stronghold" => new StrongholdBuilder($native),
			"abandoned_camp" => new AbandonedCampBuilder($native),
			"fortress" => new FortressBuilder($native),
			"end_gateway" => new EndGatewayBuilder($native),
			"end_island" => new EndIslandBuilder($native),
		];
	}

	/**
	 * @param array{type: string, x: int, z: int, y?: int, rotation?: int, fossilIndex?: int, sx?: int, sy?: int, sz?: int, numOreBlocks?: int, fixed?: bool, coralCount?: int} $structure an entry of getStructuresForChunk() or Features::near()
	 * @return list<PlacedPiece> empty for structures without templates
	 */
	public function plan(array $structure) : array{
		["type" => $type, "x" => $x, "z" => $z] = $structure;
		$key = "$type:$x:$z";
		if(!isset($this->cache[$key])){
			if(count($this->cache) >= self::CACHE_SIZE){
				unset($this->cache[array_key_first($this->cache)]);
			}
			$random = new Random((int) hexdec(substr(hash("xxh64", "$this->seed:$key"), 0, 8)) & 0x7fffffff);
			$builder = $this->builders[$type] ?? null;
			$this->cache[$key] = $builder?->build(new StructureRequest($type, $x, $z, $structure), $random) ?? [];
		}
		return $this->cache[$key];
	}
}
