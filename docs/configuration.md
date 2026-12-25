# Configuration & Presets

## Registered generators

| Generator name | Dimension | Y range | Spawn provider |
|---|---|---|---|
| `cubiomes` | Overworld | `-64..319` (`0..255` for `< 1.18`) | `WorldGenerator::getSpawn()` |
| `cubiomes_nether` | Nether | `0..127` | `WorldGenerator::getSpawn()` |
| `cubiomes_end` | End | `0..127` | `WorldGenerator::getSpawn()` |

Every AsyncWorker thread owns an independent native generator instance, so chunk generation is async-safe across worker pools.

## Configuring the default world

Set `level-type` and optionally `generator-settings` in `server.properties`:

```ini
# Default (Minecraft 1.21, standard biomes)
level-type=cubiomes
generator-settings=

# Specific Minecraft version
level-type=cubiomes
generator-settings=1.20

# Large Biomes world
level-type=cubiomes
generator-settings=1.21:large_biomes

# Standalone flag (uses default 1.21)
level-type=cubiomes
generator-settings=large_biomes
```

## Creating Nether and End worlds

Use PocketMine-MP's `WorldManager::generateWorld()` with `WorldCreationOptions`:

```php
use Newlandpe\CubiomesGenerator\generator\CubiomesEndGenerator;
use Newlandpe\CubiomesGenerator\generator\CubiomesNetherGenerator;
use pocketmine\world\WorldCreationOptions;

$worldManager = $server->getWorldManager();

$worldManager->generateWorld(
	"nether",
	WorldCreationOptions::create()
		->setGeneratorClass(CubiomesNetherGenerator::class)
		->setGeneratorOptions("1.21")
		->setSeed($seed)
);

$worldManager->generateWorld(
	"end",
	WorldCreationOptions::create()
		->setGeneratorClass(CubiomesEndGenerator::class)
		->setGeneratorOptions("1.21")
		->setSeed($seed)
);
```

## Preset reference

Format:

```text
[version][:flag[,flag]]
```

- **Supported versions:** `1.13`–`1.21.11` (`1.13`, `1.14`, `1.15`, `1.16.1`, `1.16`, `1.17`, `1.18`, `1.19.2`, `1.19`, `1.20`, `1.21.1`, `1.21.3`, `1.21.4`, `1.21.5`, `1.21.6`, `1.21.9`, `1.21.11`, `1.21`), `26.1`–`26.4`, `newest`, or empty (`1.21`).
- Unknown versions or flags fail validation with `InvalidGeneratorOptionsException`.

| Flag | Effect | Example |
|---|---|---|
| `large_biomes` | Enables Large Biomes scale | `1.21:large_biomes` or `large_biomes` |
| `force_ocean_variants` | Forces ocean temperature variants on legacy versions | `1.16:large_biomes,force_ocean_variants` |
