# CubiomesGenerator

[![Build](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml/badge.svg)](https://github.com/newlandpe/CubiomesGenerator/actions/workflows/build.yml)

PocketMine-MP 5.x world generator plugin backed by the `ext-cubiomes` PHP extension.
The server must have `ext-cubiomes` and `ext-chunkutils2` enabled.

## Features

- **Cubiomes Terrain and Biomes:** Generates terrain and biome maps with `ext-cubiomes`, with presets for Minecraft 1.18 through 1.21 and the newest supported version.
- **Seed-Based Spawn Search:** Finds a dry-land spawn position near the world origin.
- **Structure Generation:** Places villages, pillager outposts, trail ruins, ancient cities, igloos, shipwrecks, ocean ruins, ruined portals, mansions, fossils, and coral reefs from downloaded structure templates.
- **Async-Safe Generation:** Uses an independent native generator instance per worker for chunk generation.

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
