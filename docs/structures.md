# Structures & Templates

Procedural structures are **always enabled**, even when `plugin_data/CubiomesGenerator/structures/` is empty. Template-based structures are enabled automatically once template files are present in that directory.

Container loot (chests, barrels, and jungle temple dispensers) is generated deterministically from the world seed using `ext-cubiomes` loot tables.

## Structure matrix

| Dimension | Structure | Source | Container loot | Notes |
|---|---|---|---|---|
| Overworld | Desert Pyramid | Procedural | Yes | 4 treasure chests, cut/chiseled trim, tower stairs, TNT trap |
| Overworld | Jungle Temple | Procedural | Yes | 2 chests + 2 arrow dispensers, tripwire trap, lever puzzle wall |
| Overworld | Mineshaft | Procedural | Yes | Corridors, crossings, stairs, rooms, rails, torches, cobwebs, spawners |
| Overworld | Stronghold | Procedural | Yes | Archways, prison cells, library mezzanine, lava troughs, 12-bit portal eye mask |
| Overworld | Buried Treasure | Procedural | Yes | Exact cubiomes chest coordinates and potion effect loot |
| Overworld | Abandoned Camp | Procedural | Yes | Campfire, tent, chests and barrels (MC 26.3+) |
| Overworld | Ocean Monument | Procedural | No | Twin wings, interior chambers, sea-lantern colonnade, gold vault |
| Overworld | Swamp Hut | Procedural | No | Stilts, cauldron, crafting table, flower pot |
| Overworld | Desert Well | Procedural | No | Sandstone well with water pool |
| Overworld | Amethyst Geode | Procedural | No | Smooth basalt, calcite, and amethyst layers |
| Overworld | Pillager Outpost | Template | Yes | Watchtower rotation from `cubiomes` + surrounding attachments |
| Overworld | Igloo | Template | Yes | Exact basement flag, shaft length, and orientation |
| Overworld | Shipwreck | Template | Yes | Exact piece variant and rotation from `cubiomes` |
| Overworld | Ocean Ruin | Template | Yes | Full cluster layout (deduplicated cold variants) |
| Overworld | Ruined Portal | Template | Yes | Exact giant/underground/rotation/mirror variant |
| Overworld | Trial Chambers | Template | Yes | Exact `end_1`/`end_2`, rotation, Y level, and reward loot |
| Overworld | Village | Template | No | Exact town center `start`, rotation, and `abandoned` zombie variant |
| Overworld | Woodland Mansion | Template | No | Vanilla layout rules with BDS room templates |
| Overworld | Ancient City | Template | No | Exact `city_center_1..3`, rotation, and Y anchor |
| Overworld | Trail Ruins | Template | No | Underground jigsaw assembly |
| Overworld | Overworld Fossil | Template | No | Exact `cubiomes` coal/diamond fossil positions, rotation, and ore count |
| Overworld | Coral Reef | Template | No | Seed-based placement in warm oceans (not provided by `cubiomes`) |
| Nether | Nether Fortress | Procedural | Yes | Foundation pillars on bridges, spawner platforms, nether wart planters, loot chests |
| Nether | Bastion Remnant | Template | Yes | Exact start variant and rotation with loot attachment |
| Nether | Ruined Portal (Nether) | Template | Yes | Exact variant and orientation |
| Nether | Nether Fossil | Template | No | Terrain-validated placement via `cubiomes` |
| End | End City | Template | Yes | Terrain-validated placement and full piece layout |
| End | End Gateway (inner & outer) | Procedural | No | 20 fixed inner gateways at `Y = 75` plus outer return gateways |
| End | Outer End Island | Procedural | No | Small floating end-stone islands over the void |

## Installing structure templates

Structure templates belong to Mojang and are not bundled with the plugin. Place `.nbt` and `.mcstructure` files in:

```text
plugin_data/CubiomesGenerator/structures/
```

Copy them from a Bedrock Dedicated Server installation (preserving paths under `behavior_packs/vanilla/structures/`), or extract them using `bin/fetch-structures.php` from the [`ext-cubiomes`](https://github.com/newlandpe/ext-cubiomes) repository.

From a local BDS archive:

```bash
php /path/to/ext-cubiomes/bin/fetch-structures.php \
  --source=/path/to/bedrock-server.zip \
  --out=/path/to/PocketMine-MP/plugin_data/CubiomesGenerator
```

Or download the latest Linux BDS archive (requires accepting the Minecraft EULA and Privacy Policy):

```bash
php /path/to/ext-cubiomes/bin/fetch-structures.php \
  --accept-eula \
  --out=/path/to/PocketMine-MP/plugin_data/CubiomesGenerator
```

Restart the server after extracting templates. The same `fetch-structures.php` command also extracts `features/` (including `.brarchive` packs), which replaces the built-in C trees with authentic BDS `minecraft:tree_feature` definitions when `ext-cubiomes` supports `Cubiomes\NO_TREES`.
