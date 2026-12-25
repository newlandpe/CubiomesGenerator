# Developer API

Other PocketMine-MP plugins can query slime chunks, biome filters, End gateways, and generator metadata directly from `CubiomesGenerator`.

## Recipes

### Check if a chunk is a slime chunk

```php
use Newlandpe\CubiomesGenerator\Main;

/** @var Main $cubiomes */
$cubiomes = $server->getPluginManager()->getPlugin("CubiomesGenerator");
$isSlime = $cubiomes->isSlimeChunk($world, $chunkX, $chunkZ);
```

Returns `false` if `$world` does not use one of the `cubiomes*` generators.

### Query biomes and biome centers

```php
use Newlandpe\CubiomesGenerator\generator\CubiomesWorldGenerator;

$generator = new CubiomesWorldGenerator($world->getSeed(), "1.21");

// Note: at scale 4, y = 16 corresponds to world Y = 64
$hasDesert = $generator->checkForBiomes(
	x: -128,
	z: -128,
	w: 256,
	h: 256,
	required: [2], // desert
	scale: 4,
	y: 16
);

$centers = $generator->getBiomeCenters(
	x: -128,
	z: -128,
	w: 256,
	h: 256,
	biomeId: 2,
	minSize: 4,
	tolerance: 1,
	limit: 16
);

$mostlyOcean = $generator->monteCarloBiomes(
	x: -256,
	z: -256,
	w: 512,
	h: 512,
	targetBiomes: [0, 24], // ocean, deep_ocean
	coverage: 0.4,
	confidence: 0.95,
	scale: 4,
	y: 16
);
```

### Resolve inner and linked outer End gateways

```php
use Newlandpe\CubiomesGenerator\generator\CubiomesEndGenerator;

$end = new CubiomesEndGenerator($world->getSeed(), "1.21");
$gateways = $end->getFixedEndGateways(); // 20 inner gateways in spawn order
$destination = $end->getLinkedEndGateway($gateways[0]["x"], $gateways[0]["z"]);
// ['chunkX' => int, 'chunkZ' => int, 'x' => int, 'z' => int]
```

### Inspect generator configuration and legacy village houses

```php
$version = $generator->getMcVersion();
$dimension = $generator->getDimension();
$flags = $generator->getFlags();

// Pre-1.14 village house counts for a village start chunk
$houses = $generator->getVillageHouseList($chunkX, $chunkZ);
```

## Method reference

| Class | Method | Returns |
|---|---|---|
| `Main` | `isSlimeChunk(World $world, int $chunkX, int $chunkZ)` | `bool` |
| `AbstractCubiomesGenerator` | `getMcVersion()` | `int` |
| `AbstractCubiomesGenerator` | `getDimension()` | `int` |
| `AbstractCubiomesGenerator` | `getFlags()` | `int` |
| `AbstractCubiomesGenerator` | `isSlimeChunk(int $chunkX, int $chunkZ)` | `bool` |
| `AbstractCubiomesGenerator` | `getFixedEndGateways()` | `list<array{x: int, z: int}>` |
| `AbstractCubiomesGenerator` | `getLinkedEndGateway(int $srcX, int $srcZ)` | `array{chunkX: int, chunkZ: int, x: int, z: int}` |
| `AbstractCubiomesGenerator` | `getVillageHouseList(int $chunkX, int $chunkZ)` | `array{small: int, church: int, library: int, woodHut: int, butcher: int, farmLarge: int, farmSmall: int, blacksmith: int, large: int}` |
| `AbstractCubiomesGenerator` | `checkForBiomes(int $x, int $z, int $w, int $h, array $required, array $excluded = [], array $matchAny = [], int $scale = 4, int $y = 0)` | `bool` |
| `AbstractCubiomesGenerator` | `getBiomeCenters(int $x, int $z, int $w, int $h, int $biomeId, int $minSize = 1, int $tolerance = 1, int $limit = 64)` | `list<array{x: int, z: int, size: int}>` |
| `AbstractCubiomesGenerator` | `monteCarloBiomes(int $x, int $z, int $w, int $h, array $targetBiomes, float $coverage, float $confidence = 0.95, int $scale = 4, int $y = 0)` | `bool` |
