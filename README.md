# CubiomesGenerator

[![Build](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml/badge.svg)](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml)

PocketMine-MP 5.x world generator plugin backed by the `ext-cubiomes` PHP extension.
The server must have `ext-cubiomes` and `ext-chunkutils2` enabled.

## Features

- **Multi-Dimension Vanilla Generation:** Generates Overworld, Nether, and End terrain, biomes, caves, canyons, and ores via `ext-cubiomes`.
- **Version & World Presets:** Supports Minecraft 1.13 through 1.21.11 and 26.1 through 26.4, including Large Biomes mode.
- **Structures & Loot:** Places vanilla Overworld, Nether, and End structures with deterministic chest, barrel, and dispenser loot.
- **Vanilla Spawn & Slime Chunks:** Finds the vanilla spawn point for each seed and exposes slime chunk checks.
- **Async-Safe Generation:** Uses an independent native generator instance per worker thread.

## Generators and presets

| Generator name | Dimension |
|---|---|
| `cubiomes` | Overworld |
| `cubiomes_nether` | Nether |
| `cubiomes_end` | End |

Preset format: `[version][:flag1,flag2]`

- **Versions:** `1.13`, `1.14`, `1.15`, `1.16.1`, `1.16`, `1.17`, `1.18`, `1.19.2`, `1.19`, `1.20`, `1.21.1`, `1.21.3`, `1.21.4`, `1.21.5`, `1.21.6`, `1.21.9`, `1.21.11`, `1.21`, `26.1`, `26.2`, `26.3`, `26.4`, `newest` (or empty for the default `1.21`).
- **Flags:** `large_biomes`, `force_ocean_variants`.

Examples:

- `""` — default (`1.21`, normal biomes)
- `"1.20"` — Minecraft 1.20
- `"large_biomes"` — default version with Large Biomes
- `"1.21:large_biomes"` — Minecraft 1.21 with Large Biomes
- `"1.16:large_biomes,force_ocean_variants"` — Minecraft 1.16 with both flags

## Structures

### Procedural structures (always enabled)

These structures are generated without external template files:

- **Overworld:** buried treasure, desert wells, geodes, desert pyramids (with TNT trap and towers), jungle temples (with tripwire trap, lever puzzle wall, 2 arrow dispensers, and 2 chests), swamp huts, ocean monuments, mineshafts, strongholds (with archways, library mezzanine, prison cells, lava troughs, and portal eye bitmasks), and abandoned camps.
- **Nether:** fortresses (with foundation pillars, spawner platforms, and nether wart planters).
- **End:** inner and outer end gateways, and outer end islands.

### Template-based structures (require downloaded templates)

These structures require template files in `plugin_data/CubiomesGenerator/structures/`:

- **Overworld:** villages (including abandoned variants), pillager outposts, trail ruins, ancient cities, trial chambers, igloos, shipwrecks, ocean ruin clusters, ruined portals, woodland mansions, overworld fossils, and coral reefs.
- **Nether:** bastions, ruined portals, and nether fossils.
- **End:** end cities.

Container loot (chests, barrels, jungle temple dispensers, and trial chambers rewards) is generated deterministically from the world seed.

## Structure templates

Structure templates are not included with the plugin. To enable structure generation, place the `.nbt` and `.mcstructure` files in the plugin data directory:

```text
plugin_data/CubiomesGenerator/structures/
```

You can copy the templates there from a Bedrock Dedicated Server installation, preserving their paths below `behavior_packs/vanilla/structures/`. Or use `bin/fetch-structures.php` from the [ext-cubiomes repository](https://github.com/newlandpe/cubiomes) to extract them. For example, with a local BDS archive:

```bash
php /path/to/ext-cubiomes/bin/fetch-structures.php \
  --source=/path/to/bedrock-server.zip \
  --out=/path/to/PocketMine-MP/plugin_data/CubiomesGenerator/structures
```

The script can also download the current Linux BDS archive. This requires accepting the Minecraft EULA and Privacy Policy:

```bash
php /path/to/ext-cubiomes/bin/fetch-structures.php \
  --accept-eula \
  --out=/path/to/PocketMine-MP/plugin_data/CubiomesGenerator/structures
```

The script is a separate download from the extension repository; it is not part of the plugin PHAR. Without templates, the plugin starts normally, disables template-based structures, and keeps all procedural structures enabled.

## Developer API

Plugin entry point (`Newlandpe\CubiomesGenerator\Main`):

```php
$plugin->isSlimeChunk(World $world, int $chunkX, int $chunkZ) : bool;
```

Generator base class (`Newlandpe\CubiomesGenerator\AbstractCubiomesGenerator`, extended by `CubiomesWorldGenerator`, `CubiomesNetherGenerator`, and `CubiomesEndGenerator`):

```php
getMcVersion() : int
getDimension() : int
getFlags() : int
isSlimeChunk(int $chunkX, int $chunkZ) : bool
getFixedEndGateways() : array
getLinkedEndGateway(int $srcX, int $srcZ) : array
getVillageHouseList(int $chunkX, int $chunkZ) : array
checkForBiomes(int $x, int $z, int $w, int $h, array $required, array $excluded = [], array $matchAny = [], int $scale = 4, int $y = 0) : bool
getBiomeCenters(int $x, int $z, int $w, int $h, int $biomeId, int $minSize = 1, int $tolerance = 1, int $limit = 64) : array
monteCarloBiomes(int $x, int $z, int $w, int $h, array $targetBiomes, float $coverage, float $confidence = 0.95, int $scale = 4, int $y = 0) : bool
```

## Plugin tests

The CLI test needs PocketMine-MP source (`PM_SRC`) and the native extension loaded:

```bash
PM_SRC=/path/to/PocketMine-MP php -d extension=/path/to/cubiomes.so tests/test_plugin.php [structures-directory]
```

The real-server test loads the plugin and probe from source folders through DevTools, then launches PocketMine-MP:

```bash
DEVTOOLS_PHAR=/path/to/DevTools.phar tests/server/run.sh /path/to/php /path/to/PocketMine-MP.phar [work-directory]
```

Set `CB_PHP_ARGS` to override the default `-n` PHP arguments. Set `CB_STRUCTURES` to a directory of downloaded structure templates to include the structure checks. DevTools must be compatible with the PocketMine-MP build under test.

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). Please note that this is a custom license. See the [LICENSE](LICENSE) file for details.
