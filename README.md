<img src=".github/logo.png" align="right" width="128" alt="CubiomesGenerator logo">

# CubiomesGenerator

[![Build](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml/badge.svg)](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml)

PocketMine-MP 5.x world generator plugin backed by [`ext-cubiomes`](https://github.com/newlandpe/ext-cubiomes) (`xpple/cubiomes`) for Overworld, Nether, and End terrain, biomes, and structures.
Requires `ext-cubiomes` and `ext-chunkutils2` enabled in PHP.

## Features

- **Multi-Dimension World Generation:** Generates Overworld (Y = -64..319, 1.13–1.21+), Nether, and End worlds backed natively by [`ext-cubiomes`](https://github.com/newlandpe/ext-cubiomes) (`xpple/cubiomes`) with 3D Voronoi biomes, noise-based terrain, cave/canyon carvers, aquifers, and vanilla ore distribution.
- **Procedural Structures Out of the Box:** Builds Desert Pyramids, Jungle Temples, Ocean Monuments, Mineshafts, Strongholds, Nether Fortresses, Buried Treasure, Swamp Huts, Desert Wells, Amethyst Geodes, Coral Reefs, and End Gateways without requiring external templates.
- **Java Edition Datapack Structures:** Loads vanilla `.nbt` templates, jigsaw template pools, processors, and terrain adaptation (`beard_thin`, `beard_box`, `encapsulate`) directly from a Java Edition datapack for Villages, Woodland Mansions, Ancient Cities, Trial Chambers, Pillager Outposts, Bastion Remnants, End Cities, Trail Ruins, Igloos, Shipwrecks, Ocean Ruins, Ruined Portals, and Fossils.
- **Data-Driven Trees & Vegetation:** Generates Overworld trees (including 2×2 mega jungle, mega spruce, mega pine, fancy oak, cherry, and mangrove) and Overworld, Nether, and End flora directly from the datapack's `worldgen/biome/`, `worldgen/placed_feature/`, and `worldgen/configured_feature/` definitions.
- **Datapack Container Loot:** Populates structure chests, barrels, and dispensers deterministically from the world seed using Java Edition `loot_table/` JSON files (with enchantment, potion, and durability functions).
- **Async `/locate` Command:** Locates the nearest 3D biome or structure asynchronously across Overworld, Nether, and End with native Bedrock tab-completion and legacy/Bedrock name aliases.
- **Developer & Seed-Finding Helpers:** Exposes slime chunk queries, End gateway lookups, biome searches, and quad-structure helpers via `ext-cubiomes`.

## Quick start

Configure the default world in `server.properties`:

```ini
level-type=cubiomes
generator-settings=1.21
```

To enable template-based structures (villages, mansions, ancient cities, trial chambers, bastions, end cities, etc.), vanilla Java Edition trees (including 2×2 mega jungle, mega spruce, mega pine, fancy oak, cherry, and mangrove trees), and vegetation across Overworld, Nether, and End (flowers, tall grasses, pink petals, bamboo, huge mushrooms, Nether fungi, and chorus plants), place a vanilla Java Edition datapack inside `plugin_data/CubiomesGenerator/datapack/` (so `data/minecraft/structure/`, `data/minecraft/loot_table/`, and `data/minecraft/worldgen/` exist). Trees and vegetation are generated directly from the datapack's `worldgen/configured_feature/` definitions. Procedural structures (pyramids, temples, monuments, mineshafts, strongholds, fortresses, buried treasure, geodes, coral reefs, and more) work out of the box without a datapack.

## Commands & Permissions

| Command | Permission | Default | Description |
| --- | --- | --- | --- |
| `/locate biome <biome>` | `cubiomesgenerator.command.locate` | `op` | Find the nearest matching biome (including 3D cave, Nether, and End biomes) asynchronously using `ext-cubiomes`. |
| `/locate structure <structure>` | `cubiomesgenerator.command.locate` | `op` | Find the nearest matching structure supported by the generator asynchronously using `ext-cubiomes`. |

Both subcommands accept optional `minecraft:` prefixes and legacy/Bedrock aliases, and provide native Bedrock tab-completion.

## Documentation

- [Configuration & Presets](docs/configuration.md) — generators (`cubiomes`, `cubiomes_nether`, `cubiomes_end`), version/flag presets, and creating Nether/End worlds.
- [Structures & Templates](docs/structures.md) — full structure matrix, container loot, and installing a Java Edition datapack.
- [Developer API](docs/api.md) — recipes for slime chunks, biome queries, End gateways, and seed-finding helpers.

## Plugin tests

The CLI test needs PocketMine-MP source (`PM_SRC`) and the native extension loaded:

```bash
PM_SRC=/path/to/PocketMine-MP php -d extension=/path/to/cubiomes.so tests/test_plugin.php [structures-directory]
```

The real-server test loads the plugin and probe from source folders through DevTools, then launches PocketMine-MP:

```bash
DEVTOOLS_PHAR=/path/to/DevTools.phar tests/server/run.sh /path/to/php /path/to/PocketMine-MP.phar [work-directory]
```

Set `CB_PHP_ARGS` to override the default `-n` PHP arguments. Set `CB_DATAPACK` to a Java Edition datapack directory to include the structure checks. DevTools must be compatible with the PocketMine-MP build under test.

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
