# Structures & Templates

Procedural structures are **always enabled**, even when no datapack is installed. Template-based structures, trees, vegetation, and container loot tables are enabled automatically once a vanilla Java Edition datapack is present in `plugin_data/CubiomesGenerator/datapack/`.

Container loot (chests, barrels, and jungle temple dispensers) is generated deterministically from the world seed using Java Edition datapack loot tables (`datapack/data/minecraft/loot_table/`).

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
| Overworld | Pillager Outpost | Template | Yes | Jigsaw assembly driven by Java datapack with watchtower rotation from `cubiomes` |
| Overworld | Igloo | Template | Yes | Exact basement flag, shaft length, and orientation |
| Overworld | Shipwreck | Template | Yes | Exact piece variant and rotation from `cubiomes` |
| Overworld | Ocean Ruin | Template | Yes | Full cluster layout (deduplicated cold variants) |
| Overworld | Ruined Portal | Template | Yes | Exact giant/underground/rotation/mirror variant |
| Overworld | Trial Chambers | Template | Yes | Exact `end_1`/`end_2`, rotation, Y level, and reward loot |
| Overworld | Village | Template | Yes | Jigsaw assembly with exact town center `start`, rotation, `abandoned` variant, and chest loot |
| Overworld | Woodland Mansion | Template | Yes | Vanilla layout rules with Java datapack room templates and chest loot |
| Overworld | Ancient City | Template | Yes | Jigsaw assembly with exact `city_center_1..3`, rotation, Y anchor, and chest loot |
| Overworld | Trail Ruins | Template | No | Underground jigsaw assembly |
| Overworld | Overworld Fossil | Template | No | Exact `cubiomes` coal/diamond fossil positions, rotation, and processors |
| Overworld | Coral Reef | Procedural | No | Seed-based placement in warm oceans driven by `warm_ocean_vegetation` placed feature |
| Nether | Nether Fortress | Procedural | Yes | Foundation pillars on bridges, spawner platforms, nether wart planters, loot chests |
| Nether | Bastion Remnant | Template | Yes | Exact start variant and rotation with loot attachment |
| Nether | Ruined Portal (Nether) | Template | Yes | Exact variant and orientation |
| Nether | Nether Fossil | Template | No | Terrain-validated placement via `cubiomes` |
| End | End City | Template | Yes | Terrain-validated placement and full piece layout |
| End | End Gateway (inner & outer) | Procedural | No | 20 fixed inner gateways at `Y = 75` plus outer return gateways |
| End | Outer End Island | Procedural | No | Small floating end-stone islands over the void |

## Installing a Java Edition datapack

Minecraft data files belong to Mojang and are not bundled with the plugin. Place an extracted vanilla Java Edition datapack (`.nbt` templates, loot tables, tags, and worldgen JSON) in:

```text
plugin_data/CubiomesGenerator/datapack/
```

Expected layout:

```text
plugin_data/CubiomesGenerator/datapack/
└── data/
    └── minecraft/
        ├── loot_table/
        ├── structure/
        ├── tags/
        └── worldgen/
            ├── biome/
            ├── configured_feature/
            ├── placed_feature/
            ├── processor_list/
            ├── structure/
            └── template_pool/
```

Restart the server after installing the datapack.
