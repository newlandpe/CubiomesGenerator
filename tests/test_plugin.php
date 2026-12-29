<?php
/**
 * The plugin's structure code against real PocketMine classes.
 *
 *   PM_SRC=/path/to/PocketMine-MP php -d extension=./modules/cubiomes.so \
 *       tests/test_plugin.php [templates directory, default ./structures]
 */
declare(strict_types=1);

require getenv("PM_SRC") . "/vendor/autoload.php";
require __DIR__ . "/common.php";
$namespacePrefix = "Newlandpe\\CubiomesGenerator\\";
spl_autoload_register(static function(string $class) use ($namespacePrefix) : void{
	if(str_starts_with($class, $namespacePrefix)){
		require __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
	}
});

use Newlandpe\CubiomesGenerator\generator\CubiomesEndGenerator;
use Newlandpe\CubiomesGenerator\generator\CubiomesNetherGenerator;
use Newlandpe\CubiomesGenerator\generator\CubiomesWorldGenerator;
use Newlandpe\CubiomesGenerator\structure\template\BlockRotator;
use Newlandpe\CubiomesGenerator\block\JavaBlockTranslator;
use Newlandpe\CubiomesGenerator\loot\JavaLootTable;
use Newlandpe\CubiomesGenerator\loot\LootPopulator;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use Newlandpe\CubiomesGenerator\structure\placement\StructurePlacer;
use Newlandpe\CubiomesGenerator\structure\StructurePlanner;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use Newlandpe\CubiomesGenerator\structure\template\TemplateException;
use Newlandpe\CubiomesGenerator\structure\template\TemplateLoader;
use Newlandpe\CubiomesGenerator\generator\GeneratorPreset;
use Newlandpe\CubiomesGenerator\structure\placement\TileQuery;
use Newlandpe\CubiomesGenerator\tree\JavaTreeGenerator;
use Newlandpe\CubiomesGenerator\tree\JavaTreeLoader;
use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use Newlandpe\CubiomesGenerator\tree\TreePlacer;
use Newlandpe\CubiomesGenerator\vegetation\JavaVegetationLoader;
use Newlandpe\CubiomesGenerator\vegetation\VegetationLibrary;
use Newlandpe\CubiomesGenerator\worldgen\WorldgenFeatureLibrary;
use pocketmine\block\Block;
use pocketmine\block\Rail;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Stair;
use pocketmine\block\utils\CopperMaterial;
use pocketmine\block\utils\CopperOxidation;
use pocketmine\block\utils\StairShape;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockLegacyMetadata;
use pocketmine\item\SplashPotion;
use pocketmine\math\Facing;
use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\TreeRoot;

echo "-- Java .nbt parser\n";

$stairs = VanillaBlocks::OAK_STAIRS()->setFacing(Facing::NORTH);
// 2x2x3: stone, north-facing oak stairs, and chest
function javaTemplateNbt(array $palette, array $blocks, array $size = [2, 2, 3], bool $gzip = false) : string{
	$be = new BigEndianNbtSerializer();
	$root = CompoundTag::create()
		->setInt("DataVersion", 3953)
		->setTag("size", new ListTag(array_map(static fn(int $v) : IntTag => new IntTag($v), $size), NBT::TAG_Int))
		->setTag("palette", new ListTag($palette, NBT::TAG_Compound))
		->setTag("blocks", new ListTag($blocks, NBT::TAG_Compound));
	$raw = $be->write(new TreeRoot($root));
	return $gzip ? gzencode($raw) : $raw;
}

$javaPalette = [
	CompoundTag::create()->setString("Name", "minecraft:stone"),
	CompoundTag::create()->setString("Name", "minecraft:oak_stairs")
		->setTag("Properties", CompoundTag::create()->setString("facing", "north")),
	CompoundTag::create()->setString("Name", "minecraft:chest"),
];
$javaBlocks = [
	CompoundTag::create()->setInt("state", 0)
		->setTag("pos", new ListTag([new IntTag(0), new IntTag(0), new IntTag(0)], NBT::TAG_Int)),
	CompoundTag::create()->setInt("state", 1)
		->setTag("pos", new ListTag([new IntTag(0), new IntTag(0), new IntTag(2)], NBT::TAG_Int)),
	CompoundTag::create()->setInt("state", 2)
		->setTag("pos", new ListTag([new IntTag(0), new IntTag(1), new IntTag(0)], NBT::TAG_Int)),
];

$v1 = TemplateLoader::parseJava(javaTemplateNbt($javaPalette, $javaBlocks));
check([$v1->sizeX, $v1->sizeY, $v1->sizeZ] === [2, 2, 3], "java nbt: size");
check(count($v1->blocks) === 3 && $v1->blocks[$v1->index(0, 0, 0)] === VanillaBlocks::STONE()->getStateId()
	&& $v1->blocks[$v1->index(0, 0, 2)] === $stairs->getStateId(), "java nbt: blocks and palette properties");
check(array_keys($v1->tileBlocks) === [$v1->index(0, 1, 0)], "chest is recorded as a tile block");
check(TemplateLoader::parseJava(javaTemplateNbt($javaPalette, $javaBlocks, gzip: true))->blocks === $v1->blocks, "gzipped java nbt matches raw");
foreach(["invalid size" => javaTemplateNbt($javaPalette, $javaBlocks, [0, 2, 3]), "truncated" => substr(javaTemplateNbt($javaPalette, $javaBlocks), 0, 20),
	"garbage" => "not nbt at all"] as $label => $data){
	$tmp = tempnam(sys_get_temp_dir(), "cb") . ".nbt";
	file_put_contents($tmp, $data);
	try{
		TemplateLoader::load($tmp);
		check(false, "$label is rejected");
	}catch(TemplateException $e){
		check(true, "$label is rejected");
	}
	unlink($tmp);
}

echo "-- Rotation\n";
$r = $v1->rotated(1);
check([$r->sizeX, $r->sizeY, $r->sizeZ] === [3, 2, 2], "size is swapped");
//(x, z) -> (sizeZ - 1 - z, x): the north-facing stairs at (0,0,2) end up at (0,0,0) facing east
check($r->blocks[$r->index(0, 0, 0)] === VanillaBlocks::OAK_STAIRS()->setFacing(Facing::EAST)->getStateId(), "positions and facing turn together");
$back = $v1->rotated(1)->rotated(1)->rotated(1)->rotated(1)->blocks;
$original = $v1->blocks;
ksort($back);
ksort($original);
check($back === $original, "four quarter turns are the identity");
$log = VanillaBlocks::OAK_LOG()->setAxis(\pocketmine\math\Axis::X);
check(BlockRotator::rotate($log, 1)->getAxis() === \pocketmine\math\Axis::Z, "log axis");
check(BlockRotator::rotate(VanillaBlocks::OAK_SIGN()->setRotation(14), 1)->getRotation() === 2, "sign rotation");
$fence = VanillaBlocks::OAK_FENCE();
$fence->setConnectedAt(Facing::NORTH, true);
$turned = BlockRotator::rotate($fence, 1);
check($turned->isConnectedAt(Facing::EAST) && !$turned->isConnectedAt(Facing::NORTH), "fence connections");

echo "-- Java blocks\n";
$t = JavaBlockTranslator::fromString("minecraft:oak_stairs[facing=east,half=top,shape=outer_left]");
check($t->getFacing() === Facing::EAST && $t->isUpsideDown(), "final_state string");
check(JavaBlockTranslator::translate("minecraft:grass", [])->getTypeId() === VanillaBlocks::TALL_GRASS()->getTypeId()
	&& JavaBlockTranslator::translate("minecraft:snow_block", [])->getTypeId() === VanillaBlocks::SNOW()->getTypeId()
	&& JavaBlockTranslator::translate("minecraft:cyan_bed", ["part" => "head", "facing" => "west"])->isHeadPart(), "renamed and coloured blocks");

$waxedCopper = JavaBlockTranslator::translate("minecraft:waxed_copper_block", []);
check($waxedCopper instanceof CopperMaterial && $waxedCopper->isWaxed() && $waxedCopper->getOxidation() === CopperOxidation::NONE,
	"waxed_copper_block translates as waxed CopperMaterial");
$oxStairs = JavaBlockTranslator::translate("minecraft:waxed_oxidized_cut_copper_stairs", ["facing" => "east", "half" => "top"]);
check($oxStairs instanceof CopperMaterial && $oxStairs->isWaxed() && $oxStairs->getOxidation() === CopperOxidation::OXIDIZED && $oxStairs instanceof Stair && $oxStairs->isUpsideDown(),
	"waxed_oxidized_cut_copper_stairs preserves oxidation, waxing and facing");
$expGrate = JavaBlockTranslator::translate("minecraft:exposed_copper_grate", []);
check($expGrate instanceof CopperMaterial && !$expGrate->isWaxed() && $expGrate->getOxidation() === CopperOxidation::EXPOSED,
	"exposed_copper_grate translates with exposed oxidation");
$wBulb = JavaBlockTranslator::translate("minecraft:weathered_copper_bulb", ["lit" => "true"]);
check($wBulb instanceof CopperMaterial && !$wBulb->isWaxed() && $wBulb->getOxidation() === CopperOxidation::WEATHERED,
	"weathered_copper_bulb translates with weathered oxidation");
$smoothAndesite = JavaBlockTranslator::translate("minecraft:stone", ["variant" => "smooth_andesite"]);
check($smoothAndesite !== null && $smoothAndesite->getTypeId() === VanillaBlocks::POLISHED_ANDESITE()->getTypeId(),
	"legacy stone[variant=smooth_andesite] translates to polished_andesite");

$railNS = JavaBlockTranslator::translate("minecraft:rail", ["shape" => "north_south"]);
$railEW = JavaBlockTranslator::translate("minecraft:rail", ["shape" => "east_west"]);
$railAsc = JavaBlockTranslator::translate("minecraft:rail", ["shape" => "ascending_north"]);
$railCurve = JavaBlockTranslator::translate("minecraft:rail", ["shape" => "south_east"]);
check($railNS instanceof Rail && $railNS->getShape() === BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH
	&& $railEW instanceof Rail && $railEW->getShape() === BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST
	&& $railAsc instanceof Rail && $railAsc->getShape() === BlockLegacyMetadata::RAIL_ASCENDING_NORTH
	&& $railCurve instanceof Rail && $railCurve->getShape() === BlockLegacyMetadata::RAIL_CURVE_SOUTHEAST,
	"rail shape properties translate accurately");
$rotRail = BlockRotator::rotate($railNS, 1);
$rotCurve = BlockRotator::rotate($railCurve, 1);
$mirCurveX = BlockRotator::mirror($railCurve, true);
$mirAscZ = BlockRotator::mirror($railAsc, false);
check($rotRail instanceof Rail && $rotRail->getShape() === BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST
	&& $rotCurve instanceof Rail && $rotCurve->getShape() === BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST
	&& $mirCurveX instanceof Rail && $mirCurveX->getShape() === BlockLegacyMetadata::RAIL_CURVE_SOUTHWEST
	&& $mirAscZ instanceof Rail && $mirAscZ->getShape() === BlockLegacyMetadata::RAIL_ASCENDING_SOUTH,
	"BlockRotator rotates and mirrors rails");
$poweredRail = JavaBlockTranslator::translate("minecraft:powered_rail", ["shape" => "east_west"]);
$rotPowered = BlockRotator::rotate($poweredRail, 1);
check($poweredRail instanceof pocketmine\block\StraightOnlyRail && $poweredRail->getShape() === BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST
	&& $rotPowered instanceof pocketmine\block\StraightOnlyRail && $rotPowered->getShape() === BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH,
	"powered rail translates and rotates");

$legacyStairRoot = CompoundTag::create()
	->setInt("DataVersion", 0)
	->setTag("size", new ListTag([new IntTag(1), new IntTag(1), new IntTag(1)], NBT::TAG_Int))
	->setTag("palette", new ListTag([
		CompoundTag::create()
			->setString("Name", "minecraft:dark_oak_stairs")
			->setTag("Properties", CompoundTag::create()
				->setString("facing", "north")
				->setString("half", "bottom")
				->setString("shape", "outer_right")),
	], NBT::TAG_Compound))
	->setTag("blocks", new ListTag([
		CompoundTag::create()
			->setTag("pos", new ListTag([new IntTag(0), new IntTag(0), new IntTag(0)], NBT::TAG_Int))
			->setInt("state", 0),
	], NBT::TAG_Compound));
$legacyStairTpl = TemplateLoader::parseJava((new BigEndianNbtSerializer())->write(new TreeRoot($legacyStairRoot)));
$legacyStairBlock = RuntimeBlockStateRegistry::getInstance()->fromStateId($legacyStairTpl->blocks[0]);
check($legacyStairBlock instanceof Stair && $legacyStairBlock->getShape() === StairShape::STRAIGHT,
	"legacy pre-1.13 stair ignores bogus outer_right shape");

echo "-- Slime chunks\n";
$slimeGen = new CubiomesWorldGenerator(12345, "");
$slimeTrue = $slimeFalse = 0;
$slimeMismatch = 0;
for($sx = -5; $sx < 5; ++$sx){
	for($sz = -5; $sz < 5; ++$sz){
		$val = $slimeGen->isSlimeChunk($sx, $sz);
		if($val !== $slimeGen->isSlimeChunk($sx, $sz)){
			++$slimeMismatch;
		}
		$val ? ++$slimeTrue : ++$slimeFalse;
	}
}
check($slimeMismatch === 0, "slime chunks are deterministic across 10x10 grid");
check($slimeTrue > 0 && $slimeFalse > 0, "slime chunks mix true ($slimeTrue) and false ($slimeFalse)");

echo "-- LootPopulator\n";
check(LootPopulator::generateItems("chests/does_not_exist", 12345) === [], "unknown loot table returns empty list");
check(LootPopulator::generateItems("chests/desert_pyramid", 123456789) === [], "returns empty list without datapack");
$inlineTable = [
	"pools" => [[
		"rolls" => 1,
		"entries" => [[
			"type" => "minecraft:item",
			"name" => "minecraft:emerald",
			"functions" => [[
				"function" => "minecraft:set_count",
				"count" => ["type" => "minecraft:uniform", "min" => 2, "max" => 5],
			]],
		]],
	]],
];
$inlineA = JavaLootTable::generate($inlineTable, new \pocketmine\utils\Random(12345));
$inlineB = JavaLootTable::generate($inlineTable, new \pocketmine\utils\Random(12345));
check(count($inlineA) === 1 && $inlineA[0] instanceof pocketmine\item\Item && $inlineA[0]->getCount() >= 2 && $inlineA[0]->getCount() <= 5,
	"JavaLootTable rolls inline table with set_count");
check(count($inlineB) === 1 && $inlineA[0]->equalsExact($inlineB[0]),
	"JavaLootTable generation is deterministic");

echo "-- Preset container items\n";
$brewRoot = CompoundTag::create()
	->setTag("size", new ListTag([new IntTag(3), new IntTag(2), new IntTag(4)], NBT::TAG_Int))
	->setTag("palette", new ListTag([
		CompoundTag::create()->setString("Name", "minecraft:brewing_stand"),
		CompoundTag::create()->setString("Name", "minecraft:stone"),
	], NBT::TAG_Compound))
	->setTag("blocks", new ListTag([
		CompoundTag::create()
			->setTag("pos", new ListTag([new IntTag(0), new IntTag(0), new IntTag(2)], NBT::TAG_Int))
			->setInt("state", 0)
			->setTag("nbt", CompoundTag::create()
				->setString("id", "minecraft:brewing_stand")
				->setTag("Items", new ListTag([
					CompoundTag::create()
						->setTag("Slot", new ByteTag(1))
						->setString("id", "minecraft:splash_potion")
						->setTag("Count", new ByteTag(1))
						->setTag("tag", CompoundTag::create()->setString("Potion", "minecraft:weakness")),
				], NBT::TAG_Compound))),
		CompoundTag::create()
			->setTag("pos", new ListTag([new IntTag(0), new IntTag(0), new IntTag(0)], NBT::TAG_Int))
			->setInt("state", 1),
	], NBT::TAG_Compound));
$brewTpl = TemplateLoader::parseJava((new BigEndianNbtSerializer())->write(new TreeRoot($brewRoot)));
$brewIdx = $brewTpl->index(0, 0, 2);
check(isset($brewTpl->tileItems[$brewIdx][2]) && $brewTpl->tileItems[$brewIdx][2] instanceof SplashPotion,
	"Java brewing stand weakness splash potion maps to PocketMine slot 2");
$rotTpl = $brewTpl->rotated(1);
$rotIdx = $rotTpl->index(1, 0, 0);
check(isset($rotTpl->tileItems[$rotIdx][2]) && $rotTpl->tileItems[$rotIdx][2] instanceof SplashPotion,
	"rotated template preserves brewing stand tileItems");
$mirTpl = $brewTpl->mirrored(true);
$mirIdx = $mirTpl->index(2, 0, 2);
check(isset($mirTpl->tileItems[$mirIdx][2]) && $mirTpl->tileItems[$mirIdx][2] instanceof SplashPotion,
	"mirrored template preserves brewing stand tileItems");
$mergedTpl = StructureTemplate::merge([[$brewTpl, 0, 0, 0], [$brewTpl, 5, 10, 20]]);
$mergedIdx = $mergedTpl->index(5, 10, 22);
check(isset($mergedTpl->tileItems[$mergedIdx][2]) && $mergedTpl->tileItems[$mergedIdx][2] instanceof SplashPotion,
	"merged template preserves brewing stand tileItems");
$placedBrew = [new PlacedPiece($brewTpl, 100, 64, 200)];
$foundItems = TileQuery::tileItemsAt(100, 64, 202, $placedBrew);
check(isset($foundItems[2]) && $foundItems[2] instanceof SplashPotion,
	"TileQuery::tileItemsAt returns preset SplashPotion at world coords");
check(TileQuery::tileItemsAt(100, 64, 200, $placedBrew) === [],
	"TileQuery::tileItemsAt returns empty array for non-preset block");

echo "-- Nether & End generators\n";
$chunkHash = static function(pocketmine\world\SimpleChunkManager $world, int $cx, int $cz) : string{
	$data = "";
	foreach($world->getChunk($cx, $cz)->getSubChunks() as $sub){
		foreach($sub->getBlockLayers() as $layer){
			$data .= implode(",", $layer->getPalette()) . ":" . $layer->getWordArray() . ";";
		}
	}
	return hash("xxh64", $data);
};
foreach(["nether" => new CubiomesNetherGenerator(12345, ""), "end" => new CubiomesEndGenerator(12345, "")] as $label => $dimGen){
	$w1 = new pocketmine\world\SimpleChunkManager(0, 128);
	$w2 = new pocketmine\world\SimpleChunkManager(0, 128);
	$coordsDim = [[0, 0], [1, 0], [0, 1], [1, 1]];
	foreach($coordsDim as [$cx, $cz]){
		$dimGen->generateChunk($w1, $cx, $cz);
		$dimGen->populateChunk($w1, $cx, $cz);
	}
	foreach(array_reverse($coordsDim) as [$cx, $cz]){
		$dimGen->generateChunk($w2, $cx, $cz);
		$dimGen->populateChunk($w2, $cx, $cz);
	}
	$same = true;
	foreach($coordsDim as [$cx, $cz]){
		if($chunkHash($w1, $cx, $cz) !== $chunkHash($w2, $cx, $cz)){
			$same = false;
		}
	}
	check($same, "$label chunks generate and populate deterministically");
}

echo "-- Procedural structures (no templates)\n";
$owNative = new Cubiomes\WorldGenerator(12345, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
$owProc = new StructurePlanner(null, $owNative, 12345);
$procFound = [];
for($cx = -200; $cx <= 200; $cx += 8){
	for($cz = -200; $cz <= 200; $cz += 8){
		foreach($owNative->getStructuresForChunk($cx, $cz) as $s){
			$procFound[$s["type"]] ??= $s;
		}
	}
}
foreach(["buried_treasure", "desert_well", "geode", "desert_pyramid", "jungle_temple", "swamp_hut", "monument", "mineshaft"] as $type){
	if(!isset($procFound[$type])){
		check(false, "procedural $type found");
		continue;
	}
	$pieces = $owProc->plan($procFound[$type]);
	check($pieces !== [], "procedural $type plans " . count($pieces) . " piece(s)");
	if($type === "desert_pyramid" && $pieces !== []){
		check(count($pieces[0]->chestLoot) === 4, "desert_pyramid has 4 chest loot entries");
	}elseif($type === "jungle_temple" && $pieces !== []){
		check(count($pieces[0]->chestLoot) === 4, "jungle_temple has 4 container loot entries (2 dispensers + 2 chests)");
	}elseif($type === "mineshaft" && $pieces !== []){
		$corridor = null;
		foreach($pieces as $piece){
			$t = $piece->template;
			if($t->sizeY === 4 && (($t->sizeX === 3 && $t->sizeZ >= 10) || ($t->sizeZ === 3 && $t->sizeX >= 10))){
				$corridor = $t;
				break;
			}
		}
		check($corridor !== null, "mineshaft has a 4-block-tall corridor template");
		if($corridor !== null){
			$alongX = $corridor->sizeX >= $corridor->sizeZ;
			$len = $alongX ? $corridor->sizeX : $corridor->sizeZ;
			$clearanceOk = true;
			for($offset = 2; $offset < $len; $offset += 5){
				$cx = $alongX ? $offset : ($corridor->sizeX >> 1);
				$cz = $alongX ? ($corridor->sizeZ >> 1) : $offset;
				$floor = $corridor->blocks[$corridor->index($cx, 0, $cz)] ?? Block::EMPTY_STATE_ID;
				$head = $corridor->blocks[$corridor->index($cx, 2, $cz)] ?? -1;
				$beam = $corridor->blocks[$corridor->index($cx, 3, $cz)] ?? Block::EMPTY_STATE_ID;
				if($floor === Block::EMPTY_STATE_ID || $head !== Block::EMPTY_STATE_ID || $beam === Block::EMPTY_STATE_ID){
					$clearanceOk = false;
					break;
				}
			}
			check($clearanceOk, "mineshaft corridor beams keep 2-block-tall clearance above floor");
		}
		$railMismatch = 0;
		$railsChecked = 0;
		$registry = RuntimeBlockStateRegistry::getInstance();
		foreach($pieces as $piece){
			$t = $piece->template;
			if($t->sizeY !== 4 || !(($t->sizeX === 3 && $t->sizeZ >= 10) || ($t->sizeZ === 3 && $t->sizeX >= 10))){
				continue;
			}
			$expectedShape = $t->sizeX >= $t->sizeZ
				? BlockLegacyMetadata::RAIL_STRAIGHT_EAST_WEST
				: BlockLegacyMetadata::RAIL_STRAIGHT_NORTH_SOUTH;
			foreach($t->blocks as $id){
				$b = $registry->fromStateId($id);
				if($b instanceof Rail){
					++$railsChecked;
					if($b->getShape() !== $expectedShape){
						++$railMismatch;
					}
				}
			}
		}
		check($railMismatch === 0, "mineshaft rails align with corridor axis ($railsChecked checked, $railMismatch mismatched)");
	}
}
$shs = $owNative->getStrongholds(3);
check($shs !== [], "getStrongholds(3) returns positions");
if($shs !== []){
	$shPieces = $owProc->plan(["type" => "stronghold", "x" => $shs[0]["x"], "z" => $shs[0]["z"]]);
	check($shPieces !== [], "procedural stronghold plans " . count($shPieces) . " piece(s)");
}
$netherNative = new Cubiomes\WorldGenerator(12345, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_NETHER);
$netherProc = new StructurePlanner(null, $netherNative, 12345);
$fortress = null;
for($cx = -100; $cx <= 100 && $fortress === null; $cx += 4){
	for($cz = -100; $cz <= 100 && $fortress === null; $cz += 4){
		foreach($netherNative->getStructuresForChunk($cx, $cz) as $s){
			if($s["type"] === "fortress"){
				$fortress = $s;
				break;
			}
		}
	}
}
check($fortress !== null && $netherProc->plan($fortress) !== [], "procedural nether fortress plans pieces");

$endNative = new Cubiomes\WorldGenerator(12345, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_END);
$endProc = new StructurePlanner(null, $endNative, 12345);
$endSample = ["type" => "end_gateway", "x" => 1024, "z" => 0];
$endPieces = $endProc->plan($endSample);
check(is_array($endPieces), "procedural end_gateway plans without errors");
$endIslandPieces = $endProc->plan(["type" => "end_island", "x" => 512, "z" => 0]);
check(is_array($endIslandPieces), "procedural end_island plans without errors");

echo "-- Flags, End gateways, village houses and seed finders\n";
check(GeneratorPreset::parseVersion("1.21:large_biomes") === \Cubiomes\MC_1_21
	&& GeneratorPreset::parseFlags("1.21:large_biomes") === \Cubiomes\LARGE_BIOMES, "parse version:flag preset");
check(GeneratorPreset::parseVersion("large_biomes") === \Cubiomes\MC_1_21
	&& GeneratorPreset::parseFlags("large_biomes") === \Cubiomes\LARGE_BIOMES, "parse standalone flag preset");
check(GeneratorPreset::parseFlags("1.16:large_biomes,force_ocean_variants") === (\Cubiomes\LARGE_BIOMES | \Cubiomes\FORCE_OCEAN_VARIANTS), "parse combined flags");
try{
	GeneratorPreset::parseVersion("1.21:invalid_flag");
	check(false, "invalid flag rejected");
}catch(\pocketmine\world\generator\InvalidGeneratorOptionsException){
	check(true, "invalid flag rejected");
}
$endGen = new CubiomesEndGenerator(12345, "");
$gws = $endGen->getFixedEndGateways();
check(count($gws) === 20, "getFixedEndGateways returns 20 gateways");
$linked = $endGen->getLinkedEndGateway($gws[0]["x"], $gws[0]["z"]);
check(is_int($linked["x"]) && is_int($linked["z"]), "getLinkedEndGateway returns target");
check($endNative->isViableEndCityTerrain(0, 0) === true || $endNative->isViableEndCityTerrain(0, 0) === false, "isViableEndCityTerrain returns bool");
$fixedGwPiece = $endProc->plan(["type" => "end_gateway", "x" => $gws[0]["x"], "z" => $gws[0]["z"], "fixed" => true]);
check(count($fixedGwPiece) === 1 && $fixedGwPiece[0]->y === 75, "fixed inner end gateway placed at y=75");
$houses = $slimeGen->getVillageHouseList(0, 0);
check(count($houses) === 9, "getVillageHouseList returns 9 counts");
$originBiome = $owNative->getJavaBiomeAt(0, 64, 0);
check($slimeGen->checkForBiomes(-32, -32, 64, 64, [$originBiome], [], [], 4, 16), "checkForBiomes finds origin biome");
check($slimeGen->getBiomeCenters(-64, -64, 128, 128, $originBiome, 1, 1, 8) !== [], "getBiomeCenters returns centers");
check(is_float(\Cubiomes\WorldGenerator::isQuadBase("swamp_hut", 12345)), "isQuadBase returns float");

echo "-- Java datapack tree features\n";
$syntheticTreeJson = <<<'JSON'
{
  "type": "minecraft:tree",
  "config": {
    "decorators": [],
    "dirt_provider": {
      "type": "minecraft:simple_state_provider",
      "state": { "Name": "minecraft:dirt" }
    },
    "foliage_placer": {
      "type": "minecraft:blob_foliage_placer",
      "height": 3,
      "offset": 0,
      "radius": 2
    },
    "foliage_provider": {
      "type": "minecraft:simple_state_provider",
      "state": {
        "Name": "minecraft:oak_leaves",
        "Properties": { "distance": "7", "persistent": "false", "waterlogged": "false" }
      }
    },
    "force_dirt": false,
    "ignore_vines": true,
    "trunk_placer": {
      "type": "minecraft:straight_trunk_placer",
      "base_height": 4,
      "height_rand_a": 2,
      "height_rand_b": 0
    },
    "trunk_provider": {
      "type": "minecraft:simple_state_provider",
      "state": {
        "Name": "minecraft:oak_log",
        "Properties": { "axis": "y" }
      }
    }
  }
}
JSON;
$syntheticTree = JavaTreeLoader::parse($syntheticTreeJson, "oak");
check($syntheticTree !== null && $syntheticTree->id === "oak"
	&& $syntheticTree->trunkType === "straight_trunk_placer" && $syntheticTree->foliageType === "blob_foliage_placer"
	&& $syntheticTree->foliageStates !== [] && $syntheticTree->dirtState !== null,
	"JavaTreeLoader parses minecraft:tree configured_feature");

check(\Newlandpe\CubiomesGenerator\locate\BiomeCatalog::nameForId(1) === "plains"
	&& \Newlandpe\CubiomesGenerator\locate\BiomeCatalog::nameForId(184) === "mangrove_swamp"
	&& \Newlandpe\CubiomesGenerator\locate\BiomeCatalog::nameForId(185) === "cherry_grove",
	"BiomeCatalog::nameForId maps Java biome IDs to canonical datapack names");

$makeEmptyChunk = static function() : pocketmine\world\format\Chunk{
	$subs = [];
	for($sy = -4; $sy < 20; ++$sy){
		$subs[$sy] = new pocketmine\world\format\SubChunk(Block::EMPTY_STATE_ID, [], new pocketmine\world\format\PalettedBlockArray(0));
	}
	return new pocketmine\world\format\Chunk($subs, false);
};
$countNonEmpty = static function(pocketmine\world\format\Chunk $chunk) : int{
	$n = 0;
	for($x = 0; $x < 16; ++$x){
		for($z = 0; $z < 16; ++$z){
			for($y = -64; $y < 320; ++$y){
				if($chunk->getBlockStateId($x, $y, $z) !== Block::EMPTY_STATE_ID){
					++$n;
				}
			}
		}
	}
	return $n;
};
if($syntheticTree !== null){
	$treeGen = new JavaTreeGenerator();
	$cA = $makeEmptyChunk();
	$cB = $makeEmptyChunk();
	$treeGen->generate($syntheticTree, new pocketmine\utils\Random(42), $cA, 0, 0, 15, 63, 8, -64, 319);
	$treeGen->generate($syntheticTree, new pocketmine\utils\Random(42), $cB, 1, 0, 15, 63, 8, -64, 319);
	check($countNonEmpty($cA) > 0 && $countNonEmpty($cB) > 0, "synthetic Java tree crosses chunk border cleanly");
	$cARepeat = $makeEmptyChunk();
	$treeGen->generate($syntheticTree, new pocketmine\utils\Random(42), $cARepeat, 0, 0, 15, 63, 8, -64, 319);
	check($countNonEmpty($cA) === $countNonEmpty($cARepeat), "Java tree generation is deterministic");
}

$cfCandidates = [];
if(isset($argv[2]) && is_dir($argv[2])){
	$cfCandidates[] = $argv[2];
}
if(isset($argv[1]) && is_dir($argv[1])){
	$cfCandidates[] = dirname($argv[1]) . "/worldgen/configured_feature";
}
$cfCandidates[] = "/home/serhii/Development/Minecraft/mcmeta-1.21-data/data/minecraft/worldgen/configured_feature";
$cfDir = null;
foreach($cfCandidates as $cand){
	if(is_dir($cand)){
		$cfDir = $cand;
		break;
	}
}
if($cfDir !== null){
	$treeGen = new JavaTreeGenerator();
	$treeCount = $treeFail = $treeZero = 0;
	$parsedByName = [];
	$reg = RuntimeBlockStateRegistry::getInstance();
	foreach(glob("$cfDir/*.json") ?: [] as $fPath){
		$raw = file_get_contents($fPath);
		if($raw === false){
			continue;
		}
		$decoded = json_decode($raw, true);
		if(!is_array($decoded) || ($decoded["type"] ?? null) !== "minecraft:tree"){
			continue;
		}
		$name = basename($fPath, ".json");
		$feat = JavaTreeLoader::parse($raw, $name);
		if($feat === null){
			++$treeFail;
			continue;
		}
		++$treeCount;
		$parsedByName[$name] = $feat;
		$tc = $makeEmptyChunk();
		$tc->setBlockStateId(8, 63, 8, VanillaBlocks::GRASS()->getStateId());
		$treeGen->generate($feat, new pocketmine\utils\Random(12345), $tc, 0, 0, 8, 63, 8, -64, 319);
		if($countNonEmpty($tc) <= 1){
			++$treeZero;
		}
	}
	check($treeCount === 31 && $treeFail === 0 && $treeZero === 0, "Java configured_feature generated $treeCount/31 tree features (fail=$treeFail empty=$treeZero)");

	// Mega jungle tree: tall 2x2 jungle trunk (>= 10), leaves, and vines
	if(isset($parsedByName["mega_jungle_tree"])){
		$mc = $makeEmptyChunk();
		$treeGen->generate($parsedByName["mega_jungle_tree"], new pocketmine\utils\Random(7), $mc, 0, 0, 8, 63, 8, -64, 319);
		$jungleLogType = VanillaBlocks::JUNGLE_LOG()->getTypeId();
		$jungleLeafType = VanillaBlocks::JUNGLE_LEAVES()->getTypeId();
		$vineType = VanillaBlocks::VINES()->getTypeId();
		$trunkH = 0;
		$leaves = $vines = 0;
		for($y = 64; $y < 120; ++$y){
			$allFour = true;
			foreach([[8, 8], [9, 8], [8, 9], [9, 9]] as [$tx, $tz]){
				if($reg->fromStateId($mc->getBlockStateId($tx, $y, $tz))->getTypeId() !== $jungleLogType){
					$allFour = false;
					break;
				}
			}
			if($allFour){
				++$trunkH;
			}
		}
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				for($y = 60; $y < 120; ++$y){
					$tid = $reg->fromStateId($mc->getBlockStateId($x, $y, $z))->getTypeId();
					if($tid === $jungleLeafType) ++$leaves;
					elseif($tid === $vineType) ++$vines;
				}
			}
		}
		check($trunkH >= 10 && $leaves > 20 && $vines > 0, "mega_jungle_tree has 2x2 trunk height=$trunkH leaves=$leaves vines=$vines");
	}

	// Mega spruce: 2x2 spruce trunk + podzol alter_ground
	if(isset($parsedByName["mega_spruce"])){
		$sc = $makeEmptyChunk();
		$grassId = VanillaBlocks::GRASS()->getStateId();
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$sc->setBlockStateId($x, 63, $z, $grassId);
			}
		}
		$treeGen->generate($parsedByName["mega_spruce"], new pocketmine\utils\Random(9), $sc, 0, 0, 8, 63, 8, -64, 319);
		$spruceLogType = VanillaBlocks::SPRUCE_LOG()->getTypeId();
		$podzolType = VanillaBlocks::PODZOL()->getTypeId();
		$spruceH = $podzolCount = 0;
		for($y = 64; $y < 120; ++$y){
			$allFour = true;
			foreach([[8, 8], [9, 8], [8, 9], [9, 9]] as [$tx, $tz]){
				if($reg->fromStateId($sc->getBlockStateId($tx, $y, $tz))->getTypeId() !== $spruceLogType){
					$allFour = false;
					break;
				}
			}
			if($allFour) ++$spruceH;
		}
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				if($reg->fromStateId($sc->getBlockStateId($x, 63, $z))->getTypeId() === $podzolType){
					++$podzolCount;
				}
			}
		}
		check($spruceH >= 10 && $podzolCount > 0, "mega_spruce has 2x2 trunk height=$spruceH podzol=$podzolCount");
	}

	// Jungle tree: cocoa pods attached to jungle logs
	if(isset($parsedByName["jungle_tree"])){
		$cocoaType = VanillaBlocks::COCOA_POD()->getTypeId();
		$jungleLogType = VanillaBlocks::JUNGLE_LOG()->getTypeId();
		$cocoaTotal = $cocoaAttached = 0;
		for($seedTry = 1; $seedTry <= 20; ++$seedTry){
			$jc = $makeEmptyChunk();
			$treeGen->generate($parsedByName["jungle_tree"], new pocketmine\utils\Random($seedTry), $jc, 0, 0, 8, 63, 8, -64, 319);
			for($x = 1; $x < 15; ++$x){
				for($z = 1; $z < 15; ++$z){
					for($y = 64; $y < 80; ++$y){
						$blk = $reg->fromStateId($jc->getBlockStateId($x, $y, $z));
						if($blk->getTypeId() === $cocoaType && $blk instanceof pocketmine\block\CocoaBlock){
							++$cocoaTotal;
							$opp = pocketmine\math\Facing::opposite($blk->getFacing());
							[$odx, $odz] = match($opp){
								pocketmine\math\Facing::NORTH => [0, -1],
								pocketmine\math\Facing::EAST => [1, 0],
								pocketmine\math\Facing::SOUTH => [0, 1],
								pocketmine\math\Facing::WEST => [-1, 0],
								default => [0, 0],
							};
							if($reg->fromStateId($jc->getBlockStateId($x + $odx, $y, $z + $odz))->getTypeId() === $jungleLogType){
								++$cocoaAttached;
							}
						}
					}
				}
			}
		}
		check($cocoaTotal > 0 && $cocoaTotal === $cocoaAttached, "jungle_tree cocoa pods are attached ($cocoaAttached/$cocoaTotal)");
	}

	// Real jungle 3x3 determinism + 2x2 mega jungle check + C vs Java ms/chunk benchmark
	$jungleNative = new \Cubiomes\WorldGenerator(913997947, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
	$jungleLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($jungleNative, \Cubiomes\DIM_OVERWORLD, "jungle", 0, 0);
	if($jungleLoc !== null){
		$jcx0 = $jungleLoc->x >> 4;
		$jcz0 = $jungleLoc->z >> 4;
		$jCoords = [];
		for($dx = -2; $dx <= 2; ++$dx){
			for($dz = -2; $dz <= 2; ++$dz){
				$jCoords[] = [$jcx0 + $dx, $jcz0 + $dz];
			}
		}
		$runJungle = static function(array $coords, ?string $treeDir) : array{
			TreeLibrary::setDirectory($treeDir);
			$gen = new CubiomesWorldGenerator(913997947, "");
			$w = new pocketmine\world\SimpleChunkManager(-64, 320);
			$t0 = hrtime(true);
			foreach($coords as [$cx, $cz]){
				$gen->generateChunk($w, $cx, $cz);
				$gen->populateChunk($w, $cx, $cz);
			}
			$ms = (hrtime(true) - $t0) / 1e6;
			$hashes = [];
			$megaLogs = 0;
			$jLogType = VanillaBlocks::JUNGLE_LOG()->getTypeId();
			$r = RuntimeBlockStateRegistry::getInstance();
			foreach($coords as [$cx, $cz]){
				$c = $w->getChunk($cx, $cz);
				$buf = "";
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 50; $y < 140; ++$y){
							$sid = $c->getBlockStateId($x, $y, $z);
							$buf .= $sid . ",";
						}
					}
				}
				$hashes["$cx:$cz"] = hash("xxh64", $buf);
				for($x = 0; $x < 15; ++$x){
					for($z = 0; $z < 15; ++$z){
						for($y = 75; $y < 110; ++$y){
							if($r->fromStateId($c->getBlockStateId($x, $y, $z))->getTypeId() === $jLogType
								&& $r->fromStateId($c->getBlockStateId($x + 1, $y, $z))->getTypeId() === $jLogType
								&& $r->fromStateId($c->getBlockStateId($x, $y, $z + 1))->getTypeId() === $jLogType
								&& $r->fromStateId($c->getBlockStateId($x + 1, $y, $z + 1))->getTypeId() === $jLogType){
								++$megaLogs;
							}
						}
					}
				}
			}
			ksort($hashes);
			return [$hashes, $megaLogs, $ms];
		};

		[, $cMega, $cMs] = $runJungle($jCoords, null);
		[$jFwd, $jMega, $jMs] = $runJungle($jCoords, $cfDir);
		[$jRev] = $runJungle(array_reverse($jCoords), $cfDir);
		TreeLibrary::setDirectory(null);
		$nChunks = count($jCoords);
		echo sprintf("  info jungle benchmark (%d chunks): terrain=%.2f ms/chunk (mega=%d), Java=%.2f ms/chunk (mega=%d)\n",
			$nChunks, $cMs / $nChunks, $cMega, $jMs / $nChunks, $jMega);
		check($jFwd === $jRev, "Java datapack jungle trees do not depend on chunk order");
		check($jMega > 0, "Java datapack jungle generates 2x2 mega jungle logs ($jMega found, terrain-only had $cMega)");
	}

	// Isolation connectivity: no ungrounded logs or detached leaves (Wood-only BFS) across 11 tree types
	$connTypes = ["fancy_oak", "mangrove", "tall_mangrove", "oak", "birch", "dark_oak", "spruce", "pine", "mega_jungle_tree", "cherry", "acacia"];
	$connGrassId = VanillaBlocks::GRASS()->getStateId();
	$connRootsId = VanillaBlocks::MANGROVE_ROOTS()->getStateId();
	$connMuddyId = VanillaBlocks::MUDDY_MANGROVE_ROOTS()->getStateId();
	$connBad = [];
	foreach($connTypes as $cType){
		if(!isset($parsedByName[$cType])){
			continue;
		}
		$cFeat = $parsedByName[$cType];
		for($t = 0; $t < 10; ++$t){
			$cw = new pocketmine\world\SimpleChunkManager(-64, 320);
			for($cx = -1; $cx <= 1; ++$cx){
				for($cz = -1; $cz <= 1; ++$cz){
					$cc = $makeEmptyChunk();
					for($lx = 0; $lx < 16; ++$lx){
						for($lz = 0; $lz < 16; ++$lz){
							$cc->setBlockStateId($lx, 64, $lz, $connGrassId);
						}
					}
					$cw->setChunk($cx, $cz, $cc);
					$treeGen->generate($cFeat, new pocketmine\utils\Random(1000 + $t * 7919), $cc, $cx, $cz, 8, 64, 8, -64, 319);
				}
			}
			$logs = $leaves = $supports = [];
			for($x = -12; $x <= 28; ++$x){
				for($z = -12; $z <= 28; ++$z){
					for($y = 63; $y <= 120; ++$y){
						$blk = $cw->getBlockAt($x, $y, $z);
						$sid = $blk->getStateId();
						if($blk instanceof pocketmine\block\Wood){
							$logs["$x:$y:$z"] = [$x, $y, $z];
							$supports["$x:$y:$z"] = [$x, $y, $z];
						}elseif($sid === $connRootsId || $sid === $connMuddyId){
							$supports["$x:$y:$z"] = [$x, $y, $z];
						}elseif($blk instanceof pocketmine\block\Leaves){
							$leaves["$x:$y:$z"] = [$x, $y, $z];
						}
					}
				}
			}
			$grounded = [];
			$gq = [];
			foreach($supports as $k => [$x, $y, $z]){
				if($y <= 65){
					$grounded[$k] = true;
					$gq[] = [$x, $y, $z];
				}
			}
			$head = 0;
			while($head < count($gq)){
				[$x, $y, $z] = $gq[$head++];
				for($dx = -1; $dx <= 1; ++$dx){
					for($dy = -1; $dy <= 1; ++$dy){
						for($dz = -1; $dz <= 1; ++$dz){
							if($dx === 0 && $dy === 0 && $dz === 0) continue;
							$nk = ($x + $dx) . ":" . ($y + $dy) . ":" . ($z + $dz);
							if(isset($supports[$nk]) && !isset($grounded[$nk])){
								$grounded[$nk] = true;
								$gq[] = [$x + $dx, $y + $dy, $z + $dz];
							}
						}
					}
				}
			}
			$ungrounded = count($logs) - count(array_intersect_key($logs, $grounded));
			$leafOk = [];
			$lq = [];
			foreach($leaves as $k => [$x, $y, $z]){
				foreach([[1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, 1], [0, 0, -1]] as [$dx, $dy, $dz]){
					if(isset($logs[($x + $dx) . ":" . ($y + $dy) . ":" . ($z + $dz)])){
						$leafOk[$k] = true;
						$lq[] = [$x, $y, $z];
						break;
					}
				}
			}
			$head = 0;
			while($head < count($lq)){
				[$x, $y, $z] = $lq[$head++];
				foreach([[1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, 1], [0, 0, -1]] as [$dx, $dy, $dz]){
					$nk = ($x + $dx) . ":" . ($y + $dy) . ":" . ($z + $dz);
					if(isset($leaves[$nk]) && !isset($leafOk[$nk])){
						$leafOk[$nk] = true;
						$lq[] = [$x + $dx, $y + $dy, $z + $dz];
					}
				}
			}
			$unconn = count($leaves) - count($leafOk);
			if($ungrounded > 0 || $unconn > 0){
				$connBad[] = "$cType#$t(logs=$ungrounded,leaves=$unconn)";
				break;
			}
		}
	}
	check($connBad === [], "all 11 Java tree types have grounded trunks and connected leaves" . ($connBad !== [] ? " (" . implode(",", $connBad) . ")" : ""));
}

echo "-- Java datapack vegetation\n";
$ppTest = JavaBlockTranslator::translate("minecraft:pink_petals", ["facing" => "east", "flower_amount" => "4"]);
check($ppTest instanceof pocketmine\block\PinkPetals && $ppTest->getCount() === 4, "BlockStateApplier applies flower_amount=4 on PinkPetals");

if($cfDir !== null){
	$vegNames = [
		"flower_plain", "flower_default", "flower_flower_forest", "flower_meadow", "flower_swamp", "flower_cherry",
		"forest_flowers", "patch_grass", "patch_grass_jungle", "patch_tall_grass", "patch_large_fern",
		"patch_sunflower", "patch_sugar_cane", "patch_cactus", "patch_dead_bush", "patch_pumpkin",
		"patch_melon", "patch_berry_bush", "patch_waterlily", "patch_brown_mushroom", "patch_red_mushroom",
		"bamboo_no_podzol", "bamboo_some_podzol", "huge_brown_mushroom", "huge_red_mushroom",
		"crimson_fungus", "warped_fungus", "crimson_forest_vegetation", "warped_forest_vegetation",
		"nether_sprouts", "chorus_plant",
	];
	$vegOk = 0;
	$vegBad = [];
	foreach($vegNames as $vn){
		$vf = JavaVegetationLoader::loadFile("$cfDir/$vn.json", $vn);
		if($vf !== null){
			++$vegOk;
		}else{
			$vegBad[] = $vn;
		}
	}
	check($vegBad === [], "JavaVegetationLoader parsed $vegOk/" . count($vegNames) . " vegetation features" . ($vegBad !== [] ? " (bad: " . implode(",", $vegBad) . ")" : ""));

	$vegNative = new \Cubiomes\WorldGenerator(913997947, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
	VegetationLibrary::setDirectory($cfDir);
	TreeLibrary::setDirectory(null);
	$owVegGen = new CubiomesWorldGenerator(913997947, "");
	$vReg = RuntimeBlockStateRegistry::getInstance();

	$scanBiome = static function(string $biome, int $radiusChunks = 1) use ($vegNative, $owVegGen, $vReg) : array{
		$loc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($vegNative, \Cubiomes\DIM_OVERWORLD, $biome, 0, 0);
		if($loc === null){
			return [];
		}
		$cx0 = $loc->x >> 4;
		$cz0 = $loc->z >> 4;
		$w = new pocketmine\world\SimpleChunkManager(-64, 320);
		$counts = [];
		$badDouble = 0;
		for($dx = -$radiusChunks; $dx <= $radiusChunks; ++$dx){
			for($dz = -$radiusChunks; $dz <= $radiusChunks; ++$dz){
				$owVegGen->generateChunk($w, $cx0 + $dx, $cz0 + $dz);
				$owVegGen->populateChunk($w, $cx0 + $dx, $cz0 + $dz);
			}
		}
		for($dx = -$radiusChunks; $dx <= $radiusChunks; ++$dx){
			for($dz = -$radiusChunks; $dz <= $radiusChunks; ++$dz){
				$c = $w->getChunk($cx0 + $dx, $cz0 + $dz);
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 55; $y < 180; ++$y){
							$sid = $c->getBlockStateId($x, $y, $z);
							if($sid === Block::EMPTY_STATE_ID){
								continue;
							}
							$blk = $vReg->fromStateId($sid);
							$name = $blk->getName();
							$counts[$name] = ($counts[$name] ?? 0) + 1;
							if($blk instanceof pocketmine\block\DoublePlant && !$blk->isTop()){
								$above = $vReg->fromStateId($c->getBlockStateId($x, $y + 1, $z));
								if(!($above instanceof pocketmine\block\DoublePlant && $above->isTop())){
									++$badDouble;
								}
							}
						}
					}
				}
			}
		}
		return ["counts" => $counts, "badDouble" => $badDouble];
	};

	// Flower forest: multiple distinct flower types and intact DoublePlant halves
	$ff = $scanBiome("flower_forest", 1);
	$ffFlowers = 0;
	foreach($ff["counts"] ?? [] as $bn => $cnt){
		if(preg_match('/(Poppy|Dandelion|Allium|Azure Bluet|Tulip|Oxeye Daisy|Cornflower|Lily of the Valley|Lilac|Rose Bush|Peony)/', $bn) === 1){
			++$ffFlowers;
		}
	}
	check($ffFlowers >= 3 && ($ff["badDouble"] ?? 1) === 0, "flower_forest has $ffFlowers distinct flower types and " . ($ff["badDouble"] ?? -1) . " broken double plants");

	// Cherry grove: PinkPetals
	$cg = $scanBiome("cherry_grove", 1);
	$cgPetals = $cg["counts"]["Pink Petals"] ?? 0;
	check($cgPetals > 0, "cherry_grove generates Pink Petals ($cgPetals)");

	// Bamboo jungle: Bamboo (scan radius 3 so we include actual bamboo groves beyond noise clearings)
	$bj = $scanBiome("bamboo_jungle", 3);
	$bjBamboo = $bj["counts"]["Bamboo"] ?? 0;
	check($bjBamboo > 0, "bamboo_jungle generates Bamboo ($bjBamboo)");

	// Dark forest / mushroom_fields: huge mushroom blocks + mushrooms must not overwrite tree trunks
	$df = $scanBiome("dark_forest", 2);
	$hugeMush = ($df["counts"]["Red Mushroom Block"] ?? 0) + ($df["counts"]["Brown Mushroom Block"] ?? 0) + ($df["counts"]["Mushroom Stem"] ?? 0);
	check($hugeMush > 0, "dark_forest generates huge mushrooms ($hugeMush blocks)");

	$dfLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($vegNative, \Cubiomes\DIM_OVERWORLD, "dark_forest", 0, 0);
	if($dfLoc !== null){
		$dfcx = $dfLoc->x >> 4;
		$dfcz = $dfLoc->z >> 4;
		$runDf = static function(bool $withVeg) use ($cfDir, $dfcx, $dfcz) : pocketmine\world\SimpleChunkManager{
			TreeLibrary::setDirectory($cfDir);
			VegetationLibrary::setDirectory($withVeg ? $cfDir : null);
			$g = new CubiomesWorldGenerator(913997947, "");
			$w = new pocketmine\world\SimpleChunkManager(-64, 320);
			for($dx = -1; $dx <= 1; ++$dx){
				for($dz = -1; $dz <= 1; ++$dz){
					$g->generateChunk($w, $dfcx + $dx, $dfcz + $dz);
					$g->populateChunk($w, $dfcx + $dx, $dfcz + $dz);
				}
			}
			return $w;
		};
		$dfTreesOnly = $runDf(false);
		$dfWithVeg = $runDf(true);
		$woodTotal = $woodOverwritten = 0;
		for($x = ($dfcx - 1) << 4; $x <= (($dfcx + 1) << 4) + 15; ++$x){
			for($z = ($dfcz - 1) << 4; $z <= (($dfcz + 1) << 4) + 15; ++$z){
				for($y = 60; $y <= 140; ++$y){
					if($dfTreesOnly->getBlockAt($x, $y, $z) instanceof pocketmine\block\Wood){
						++$woodTotal;
						if(!($dfWithVeg->getBlockAt($x, $y, $z) instanceof pocketmine\block\Wood)){
							++$woodOverwritten;
						}
					}
				}
			}
		}
		TreeLibrary::setDirectory(null);
		VegetationLibrary::setDirectory($cfDir);
		check($woodTotal > 0 && $woodOverwritten === 0, "dark_forest huge mushrooms do not overwrite tree trunks ($woodOverwritten/$woodTotal overwritten)");
	}

	// Desert: Cactus & Dead Bush
	$ds = $scanBiome("desert", 2);
	check(($ds["counts"]["Cactus"] ?? 0) > 0 && ($ds["counts"]["Dead Bush"] ?? 0) > 0,
		"desert generates Cactus=" . ($ds["counts"]["Cactus"] ?? 0) . " Dead Bush=" . ($ds["counts"]["Dead Bush"] ?? 0));

	// Swamp: Lily Pad near swamp center + Blue Orchid on a passing flower_swamp (rarity=1/32) roll
	$sw = $scanBiome("swamp", 1);
	$swOrchids = 0;
	$swLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($vegNative, \Cubiomes\DIM_OVERWORLD, "swamp", 0, 0);
	$swPf = WorldgenFeatureLibrary::get()?->placedFeature("flower_swamp");
	if($swLoc !== null && $swPf !== null){
		$swW = new pocketmine\world\SimpleChunkManager(-64, 320);
		for($dx = -20; $dx <= 20 && $swOrchids === 0; ++$dx){
			for($dz = -20; $dz <= 20 && $swOrchids === 0; ++$dz){
				$scx = ($swLoc->x >> 4) + $dx;
				$scz = ($swLoc->z >> 4) + $dz;
				$srng = new pocketmine\utils\Random((int) hexdec(substr(hash("xxh64", "913997947:java_veg_pf:flower_swamp:$scx:$scz"), 0, 8)) & 0x7fffffff);
				if($swPf->evaluateCount($srng, $scx << 4, $scz << 4) <= 0){
					continue;
				}
				$sh = $vegNative->getSurfaceHeight(($scx << 4) + 8, ($scz << 4) + 8);
				if($vegNative->getJavaBiomeAt(($scx << 4) + 8, $sh, ($scz << 4) + 8) !== 6){
					continue;
				}
				$owVegGen->generateChunk($swW, $scx, $scz);
				$owVegGen->populateChunk($swW, $scx, $scz);
				$sc = $swW->getChunk($scx, $scz);
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 55; $y < 100; ++$y){
							if($vReg->fromStateId($sc->getBlockStateId($x, $y, $z))->getName() === "Blue Orchid"){
								++$swOrchids;
							}
						}
					}
				}
			}
		}
	}
	check($swOrchids > 0 && ($sw["counts"]["Lily Pad"] ?? 0) > 0,
		"swamp generates Blue Orchid=$swOrchids Lily Pad=" . ($sw["counts"]["Lily Pad"] ?? 0));

	// Nether: Crimson/Warped roots & huge fungi
	$nVegNative = new \Cubiomes\WorldGenerator(913997947, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_NETHER);
	$nVegGen = new CubiomesNetherGenerator(913997947, "");
	$nLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($nVegNative, \Cubiomes\DIM_NETHER, "crimson_forest", 0, 0);
	$nRoots = $nWart = 0;
	if($nLoc !== null){
		$nw = new pocketmine\world\SimpleChunkManager(0, 128);
		for($dx = -1; $dx <= 1; ++$dx){
			for($dz = -1; $dz <= 1; ++$dz){
				$nVegGen->generateChunk($nw, ($nLoc->x >> 4) + $dx, ($nLoc->z >> 4) + $dz);
				$nVegGen->populateChunk($nw, ($nLoc->x >> 4) + $dx, ($nLoc->z >> 4) + $dz);
				$nc = $nw->getChunk(($nLoc->x >> 4) + $dx, ($nLoc->z >> 4) + $dz);
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 32; $y < 118; ++$y){
							$tid = $vReg->fromStateId($nc->getBlockStateId($x, $y, $z))->getTypeId();
							if($tid === VanillaBlocks::CRIMSON_ROOTS()->getTypeId() || $tid === VanillaBlocks::CRIMSON_FUNGUS()->getTypeId()) ++$nRoots;
							if($tid === VanillaBlocks::NETHER_WART_BLOCK()->getTypeId() || $tid === VanillaBlocks::CRIMSON_STEM()->getTypeId()) ++$nWart;
						}
					}
				}
			}
		}
	}
	check($nRoots > 0 && $nWart > 0, "crimson_forest generates roots/fungi=$nRoots hugeFungus=$nWart");

	// End: Chorus Plant in end_highlands
	$eVegNative = new \Cubiomes\WorldGenerator(913997947, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_END);
	$eVegGen = new CubiomesEndGenerator(913997947, "");
	$eLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($eVegNative, \Cubiomes\DIM_END, "end_highlands", 0, 0);
	$chorusBlocks = 0;
	if($eLoc !== null){
		$ew = new pocketmine\world\SimpleChunkManager(0, 128);
		for($dx = -2; $dx <= 2; ++$dx){
			for($dz = -2; $dz <= 2; ++$dz){
				$eVegGen->generateChunk($ew, ($eLoc->x >> 4) + $dx, ($eLoc->z >> 4) + $dz);
				$eVegGen->populateChunk($ew, ($eLoc->x >> 4) + $dx, ($eLoc->z >> 4) + $dz);
				$ec = $ew->getChunk(($eLoc->x >> 4) + $dx, ($eLoc->z >> 4) + $dz);
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 50; $y < 110; ++$y){
							$tid = $vReg->fromStateId($ec->getBlockStateId($x, $y, $z))->getTypeId();
							if($tid === VanillaBlocks::CHORUS_PLANT()->getTypeId() || $tid === VanillaBlocks::CHORUS_FLOWER()->getTypeId()) ++$chorusBlocks;
						}
					}
				}
			}
		}
	}
	check($chorusBlocks > 0, "end_highlands generates chorus blocks ($chorusBlocks)");

	// Worldgen placed_feature modifiers, random_selector chances, and statistical rarity in plains
	$wgLib = WorldgenFeatureLibrary::get();
	if($wgLib !== null){
		$pfPumpkin = $wgLib->placedFeature("patch_pumpkin");
		$pfBerryCommon = $wgLib->placedFeature("patch_berry_common");
		$pfBerryRare = $wgLib->placedFeature("patch_berry_rare");
		$pfFlowerDef = $wgLib->placedFeature("flower_default");
		$pfTreesMeadow = $wgLib->placedFeature("trees_meadow");
		$pfWarmOcean = $wgLib->placedFeature("warm_ocean_vegetation");
		$pfChorus = $wgLib->placedFeature("chorus_plant");
		$pfTreesSwamp = $wgLib->placedFeature("trees_swamp");
		$pfTreesMangrove = $wgLib->placedFeature("trees_mangrove");
		check($pfPumpkin !== null && ($pfPumpkin->modifiers[0]["chance"] ?? 0) === 300
			&& $pfBerryCommon !== null && ($pfBerryCommon->modifiers[0]["chance"] ?? 0) === 32
			&& $pfBerryRare !== null && ($pfBerryRare->modifiers[0]["chance"] ?? 0) === 384
			&& $pfFlowerDef !== null && ($pfFlowerDef->modifiers[0]["chance"] ?? 0) === 32
			&& $pfTreesMeadow !== null && ($pfTreesMeadow->modifiers[0]["chance"] ?? 0) === 100
			&& $pfWarmOcean !== null && ($pfWarmOcean->modifiers[0]["type"] ?? "") === "noise_based_count"
			&& ($pfWarmOcean->modifiers[0]["ratio"] ?? 0) === 20 && ($pfWarmOcean->modifiers[0]["factor"] ?? 0.0) === 400.0
			&& $pfChorus !== null && ($pfChorus->modifiers[0]["count"]["min_inclusive"] ?? -1) === 0
			&& ($pfChorus->modifiers[0]["count"]["max_inclusive"] ?? -1) === 4
			&& $pfTreesSwamp !== null && $pfTreesSwamp->maxWaterDepth === 2
			&& $pfTreesMangrove !== null && $pfTreesMangrove->maxWaterDepth === 5,
			"placed_feature modifiers and water depths match vanilla datapack");

		$selPlains = $wgLib->selector("trees_plains");
		$selJungle = $wgLib->selector("trees_jungle");
		$selMangrove = $wgLib->selector("mangrove_vegetation");
		$selDark = $wgLib->selector("dark_forest_vegetation");
		$selMush = $wgLib->selector("mushroom_island_vegetation");
		check($selPlains !== null && $selPlains->kind === "random_selector" && abs($selPlains->entries[0]["chance"] - 0.33333334) < 1e-5
			&& $selJungle !== null && count($selJungle->entries) === 3 && abs($selJungle->entries[2]["chance"] - 0.33333334) < 1e-5
			&& $selMangrove !== null && abs($selMangrove->entries[0]["chance"] - 0.85) < 1e-5
			&& $selDark !== null && count($selDark->entries) === 5 && abs($selDark->entries[0]["chance"] - 0.025) < 1e-5
			&& $selMush !== null && $selMush->kind === "random_boolean_selector",
			"configured_feature tree and mushroom selectors match vanilla datapack");

		// Statistical rarity over 200 plains placed_feature rolls (avoids full terrain cost)
		$pumpkinHits = $plainsTreeCount = 0;
		$pfTreesPlains = $wgLib->placedFeature("trees_plains");
		for($i = 0; $i < 200; ++$i){
			$pRng = new pocketmine\utils\Random((int) hexdec(substr(hash("xxh64", "stat:pumpkin:$i"), 0, 8)) & 0x7fffffff);
			if($pfPumpkin->evaluateCount($pRng, $i * 16, 0) > 0){
				++$pumpkinHits;
			}
			$tRng = new pocketmine\utils\Random((int) hexdec(substr(hash("xxh64", "stat:trees:$i"), 0, 8)) & 0x7fffffff);
			$plainsTreeCount += $pfTreesPlains !== null ? $pfTreesPlains->evaluateCount($tRng, $i * 16, 0) : 0;
		}
		check($pumpkinHits <= 5, "patch_pumpkin rarity 1/300 yields $pumpkinHits/200 plains chunks (<=5)");
		check($plainsTreeCount >= 1 && $plainsTreeCount <= 30, "trees_plains yields $plainsTreeCount trees in 200 chunks (1..30)");

		// minimum_size parsing from vanilla configured_feature JSON
		TreeLibrary::setDirectory($cfDir);
		VegetationLibrary::setDirectory($cfDir);
		$treeLib = TreeLibrary::get();
		if($treeLib !== null){
			$megaJungle = $treeLib->feature("mega_jungle_tree");
			$darkOak = $treeLib->feature("dark_oak");
			$jungleBush = $treeLib->feature("jungle_bush");
			$oak = $treeLib->feature("oak");
			check($megaJungle !== null && $megaJungle->minLowerRadius === 1 && $megaJungle->minUpperRadius === 2,
				"mega_jungle_tree minimum_size is lower=1 upper=2");
			check($darkOak !== null && $darkOak->minLowerRadius === 0 && $darkOak->minUpperRadius === 2,
				"dark_oak minimum_size is lower=0 upper=2");
			check($jungleBush !== null && $jungleBush->minLowerRadius === 0 && $jungleBush->minUpperRadius === 0,
				"jungle_bush minimum_size is lower=0 upper=0");
			check($oak !== null && $oak->minLowerRadius === 0 && $oak->minUpperRadius === 1,
				"oak minimum_size is lower=0 upper=1");
		}

		// 2D Simplex noise range and bamboo noise_based_count distribution
		$pfBamboo = $wgLib->placedFeature("bamboo");
		if($pfBamboo !== null){
			$noiseOk = true;
			$bambooTotal = 0;
			$zeroChunks = 0;
			for($i = 0; $i < 200; ++$i){
				$x = ($i % 20) * 64 - 640;
				$z = intdiv($i, 20) * 64 - 320;
				$n = \Newlandpe\CubiomesGenerator\worldgen\PlacedFeature::smoothNoise($x / 80.0, $z / 80.0, 2345);
				if($n < -1.0 || $n > 1.0){
					$noiseOk = false;
				}
				$bRng = new pocketmine\utils\Random(12345 + $i);
				$c = $pfBamboo->evaluateCount($bRng, $x, $z);
				$bambooTotal += $c;
				if($c === 0){
					++$zeroChunks;
				}
			}
			$bambooAvg = $bambooTotal / 200.0;
			check($noiseOk, "PlacedFeature::smoothNoise stays within [-1, 1]");
			check($bambooAvg >= 20.0 && $bambooAvg <= 85.0 && $zeroChunks > 0,
				sprintf("bamboo noise_based_count avg=%.1f/chunk with %d clearings (expected 20..85)", $bambooAvg, $zeroChunks));
		}

		// Verify real bamboo_jungle mega_jungle_tree density and chunk-border determinism
		$bjLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($vegNative, \Cubiomes\DIM_OVERWORLD, "bamboo_jungle", 0, 0);
		if($bjLoc !== null && $treeLib !== null){
			$bjGen = new CubiomesWorldGenerator(913997947, "");
			$bjNative = (new ReflectionProperty(\Newlandpe\CubiomesGenerator\generator\AbstractCubiomesGenerator::class, "native"))->getValue($bjGen);
			$bjPlacer = new TreePlacer($bjNative, 913997947, -64, 320);
			$bjRef = new ReflectionMethod(TreePlacer::class, "planChunkTrees");
			$bjChunks = 0;
			$megaCount = 0;
			$bushCount = 0;
			$cx0 = $bjLoc->x >> 4;
			$cz0 = $bjLoc->z >> 4;
			for($dx = -3; $dx <= 3; ++$dx){
				for($dz = -3; $dz <= 3; ++$dz){
					$tcx = $cx0 + $dx;
					$tcz = $cz0 + $dz;
					++$bjChunks;
					$entries = $bjRef->invoke($bjPlacer, $tcx, $tcz, $treeLib, $wgLib, null);
					foreach($entries as $e){
						if($e["feature"] === "mega_jungle_tree"){
							++$megaCount;
						}elseif($e["feature"] === "jungle_bush"){
							++$bushCount;
						}
					}
				}
			}
			$megaAvg = $bjChunks > 0 ? $megaCount / $bjChunks : 0.0;
			check($bjChunks > 0 && $megaAvg <= 4.0,
				sprintf("bamboo_jungle mega_jungle_tree avg=%.2f/chunk across %d chunks (<=4.0, bushes=%d)", $megaAvg, $bjChunks, $bushCount));
			check($megaCount > 0 || $bushCount > 0,
				"bamboo_jungle still spawns trees or bushes (mega=$megaCount, bush=$bushCount)");

			// Chunk-border determinism on bamboo_jungle pair
			$pair = [[$cx0, $cz0], [$cx0 + 1, $cz0]];
			$runPair = static function(array $coords) : array{
				$g = new CubiomesWorldGenerator(913997947, "");
				$w = new pocketmine\world\SimpleChunkManager(-64, 320);
				foreach($coords as [$cx, $cz]){
					$g->generateChunk($w, $cx, $cz);
					$g->populateChunk($w, $cx, $cz);
				}
				$h = [];
				foreach($coords as [$cx, $cz]){
					$c = $w->getChunk($cx, $cz);
					$buf = "";
					for($x = 0; $x < 16; ++$x){
						for($z = 0; $z < 16; ++$z){
							for($y = 55; $y < 140; ++$y){
								$buf .= $c->getBlockStateId($x, $y, $z) . ",";
							}
						}
					}
					$h["$cx:$cz"] = hash("xxh64", $buf);
				}
				ksort($h);
				return $h;
			};
			check($runPair($pair) === $runPair(array_reverse($pair)), "bamboo_jungle chunk generation is order-independent");
		}
	}

	// Chunk-order determinism with both TreeLibrary + VegetationLibrary active + benchmark
	$plLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($vegNative, \Cubiomes\DIM_OVERWORLD, "plains", 0, 0);
	if($plLoc !== null){
		$pCoords = [];
		for($dx = -2; $dx <= 2; ++$dx){
			for($dz = -2; $dz <= 2; ++$dz){
				$pCoords[] = [($plLoc->x >> 4) + $dx, ($plLoc->z >> 4) + $dz];
			}
		}
		$runPlains = static function(array $coords, bool $withVeg) use ($cfDir) : array{
			TreeLibrary::setDirectory($withVeg ? $cfDir : null);
			VegetationLibrary::setDirectory($withVeg ? $cfDir : null);
			$g = new CubiomesWorldGenerator(913997947, "");
			$w = new pocketmine\world\SimpleChunkManager(-64, 320);
			$t0 = hrtime(true);
			foreach($coords as [$cx, $cz]){
				$g->generateChunk($w, $cx, $cz);
				$g->populateChunk($w, $cx, $cz);
			}
			$ms = (hrtime(true) - $t0) / 1e6;
			$h = [];
			foreach($coords as [$cx, $cz]){
				$c = $w->getChunk($cx, $cz);
				$buf = "";
				for($x = 0; $x < 16; ++$x){
					for($z = 0; $z < 16; ++$z){
						for($y = 55; $y < 140; ++$y){
							$buf .= $c->getBlockStateId($x, $y, $z) . ",";
						}
					}
				}
				$h["$cx:$cz"] = hash("xxh64", $buf);
			}
			ksort($h);
			return [$h, $ms];
		};
		[, $tOnlyMs] = $runPlains($pCoords, false);
		[$vFwd, $vMs] = $runPlains($pCoords, true);
		[$vRev] = $runPlains(array_reverse($pCoords), true);
		echo sprintf("  info plains benchmark (%d chunks): terrain=%.2f ms/chunk, trees+veg=%.2f ms/chunk\n",
			count($pCoords), $tOnlyMs / count($pCoords), $vMs / count($pCoords));
		check($vFwd === $vRev, "Java datapack trees+vegetation do not depend on chunk order");
	}

	TreeLibrary::setDirectory(null);
	VegetationLibrary::setDirectory(null);
}

echo "-- PlacedPiece::KEEP_AIR\n";
$stoneId = VanillaBlocks::STONE()->getStateId();
$obsidianId = VanillaBlocks::OBSIDIAN()->getStateId();
$waterId = VanillaBlocks::WATER()->getStateId();
$keepAirTpl = new StructureTemplate(2, 1, 2, [
	$obsidianId,
	Block::EMPTY_STATE_ID,
	Block::EMPTY_STATE_ID,
	$obsidianId,
]);
$keepAirPlacer = new StructurePlacer($owNative);
$fillChunk = static function(int $fillId) use ($makeEmptyChunk) : pocketmine\world\format\Chunk{
	$chunk = $makeEmptyChunk();
	for($x = 0; $x < 2; ++$x){
		for($z = 0; $z < 2; ++$z){
			$chunk->setBlockStateId($x, 60, $z, $fillId);
		}
	}
	return $chunk;
};
$keptChunk = $fillChunk($stoneId);
$keepAirPlacer->place($keptChunk, 0, 0, [new PlacedPiece($keepAirTpl, 0, 60, 0, PlacedPiece::KEEP_AIR)]);
check($keptChunk->getBlockStateId(0, 60, 0) === $obsidianId
	&& $keptChunk->getBlockStateId(1, 60, 1) === $obsidianId
	&& $keptChunk->getBlockStateId(0, 60, 1) === $stoneId
	&& $keptChunk->getBlockStateId(1, 60, 0) === $stoneId,
	"KEEP_AIR places solid blocks while preserving existing terrain");
$keptWaterChunk = $fillChunk($waterId);
$keepAirPlacer->place($keptWaterChunk, 0, 0, [new PlacedPiece($keepAirTpl, 0, 60, 0, PlacedPiece::KEEP_AIR)]);
check($keptWaterChunk->getBlockStateId(0, 60, 1) === $waterId
	&& $keptWaterChunk->getBlockStateId(1, 60, 0) === $waterId,
	"KEEP_AIR preserves existing water");
$overwrittenChunk = $fillChunk($stoneId);
$keepAirPlacer->place($overwrittenChunk, 0, 0, [new PlacedPiece($keepAirTpl, 0, 60, 0, 0)]);
check($overwrittenChunk->getBlockStateId(0, 60, 1) === Block::EMPTY_STATE_ID
	&& $overwrittenChunk->getBlockStateId(1, 60, 0) === Block::EMPTY_STATE_ID,
	"without KEEP_AIR template air overwrites existing terrain");

echo "-- Locate (biomes & structures)\n";
$locBiome = \Newlandpe\CubiomesGenerator\locate\BiomeCatalog::class;
$locStruct = \Newlandpe\CubiomesGenerator\locate\StructureCatalog::class;
check($locBiome::resolve("minecraft:cherry_grove")["id"] === 185, "BiomeCatalog strips minecraft: prefix");
check($locBiome::resolve("snowy_tundra")["name"] === "snowy_plains", "BiomeCatalog resolves legacy alias");
check($locBiome::resolve("no_such_biome") === null, "BiomeCatalog rejects unknown biome");
check(in_array("cherry_grove", $locBiome::suggest("chery_grove", \Cubiomes\DIM_OVERWORLD), true), "BiomeCatalog suggests close Overworld match");

check($locStruct::resolve("minecraft:woodland_mansion", \Cubiomes\DIM_OVERWORLD)["name"] === "mansion", "StructureCatalog resolves woodland_mansion alias");
check($locStruct::resolve("ocean_monument", \Cubiomes\DIM_OVERWORLD)["name"] === "monument", "StructureCatalog resolves ocean_monument alias");
check($locStruct::resolve("ruined_portal", \Cubiomes\DIM_NETHER)["name"] === "ruined_portal_n", "StructureCatalog maps ruined_portal in Nether");
check($locStruct::resolve("village", \Cubiomes\DIM_NETHER) === null, "StructureCatalog rejects Overworld structure in Nether");
check(in_array("village", $locStruct::suggest("vilage", \Cubiomes\DIM_OVERWORLD), true), "StructureCatalog suggests close match");

$locMap = \Newlandpe\CubiomesGenerator\generator\BlockStateMap::create();
$owNative = new \Cubiomes\WorldGenerator(913997947, $locMap, \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
$netherNative = new \Cubiomes\WorldGenerator(913997947, $locMap, \Cubiomes\MC_1_21, \Cubiomes\DIM_NETHER);
$endNative = new \Cubiomes\WorldGenerator(913997947, $locMap, \Cubiomes\MC_1_21, \Cubiomes\DIM_END);

foreach([
	["plains", $owNative, \Cubiomes\DIM_OVERWORLD, 1, [64, 96]],
	["cherry_grove", $owNative, \Cubiomes\DIM_OVERWORLD, 185, [96, 128, 64]],
	["deep_dark", $owNative, \Cubiomes\DIM_OVERWORLD, 183, [-48, -32]],
	["crimson_forest", $netherNative, \Cubiomes\DIM_NETHER, 171, [64, 32, 96]],
	["end_highlands", $endNative, \Cubiomes\DIM_END, 42, [64]],
] as [$bName, $bNative, $bDim, $bId, $bYs]){
	$res = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($bNative, $bDim, $bName, 0, 0);
	$matched = false;
	if($res !== null){
		foreach($bYs as $sy){
			if($bNative->getJavaBiomeAt($res->x, $sy, $res->z) === $bId){
				$matched = true;
				break;
			}
		}
	}
	check($res !== null && $matched, "BiomeLocator finds $bName" . ($res !== null ? " at ({$res->x}, " . ($res->y ?? "~") . ", {$res->z}) dist={$res->distance}" : ""));
}

foreach([
	["village", $owNative, \Cubiomes\DIM_OVERWORLD],
	["stronghold", $owNative, \Cubiomes\DIM_OVERWORLD],
	["mansion", $owNative, \Cubiomes\DIM_OVERWORLD],
	["fossil", $owNative, \Cubiomes\DIM_OVERWORLD],
	["coral", $owNative, \Cubiomes\DIM_OVERWORLD],
	["fortress", $netherNative, \Cubiomes\DIM_NETHER],
	["end_city", $endNative, \Cubiomes\DIM_END],
	["end_gateway", $endNative, \Cubiomes\DIM_END],
] as [$sName, $sNative, $sDim]){
	$res = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($sNative, 913997947, $sDim, $sName, 0, 0);
	check($res !== null, "StructureLocator finds $sName" . ($res !== null ? " at ({$res->x}, " . ($res->y ?? "~") . ", {$res->z}) dist={$res->distance}" : ""));
}

$pkt = \pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketAssembler::assemble([
	new \pocketmine\network\mcpe\protocol\types\command\CommandData(
		"locate",
		"Locate",
		0,
		\pocketmine\network\mcpe\protocol\types\command\CommandPermissions::NORMAL,
		null,
		[],
		[]
	),
], [], []);
$ev = new \pocketmine\event\server\DataPacketSendEvent([], [$pkt]);
(new \Newlandpe\CubiomesGenerator\listener\LocateCommandPacketListener())->onDataPacketSend($ev);
$updated = $ev->getPackets()[0];
$dis = \pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketDisassembler::disassemble($updated);
check(count($dis->commandData) === 1 && count($dis->commandData[0]->overloads) === 2, "LocateCommandPacketListener adds 2 Bedrock overloads");

echo "-- Vanilla procedural structure builders\n";
$canvas = new \Newlandpe\CubiomesGenerator\structure\builder\PieceCanvas(3, 3, 3);
$canvas->fillHollow(0, 0, 0, 2, 2, 2, VanillaBlocks::STONE()->getStateId(), Block::EMPTY_STATE_ID);
$canvas->set(1, 0, 1, VanillaBlocks::DIRT()->getStateId());
$canvasTpl = $canvas->toTemplate(1);
check($canvas->get(1, 1, 1) === Block::EMPTY_STATE_ID && $canvasTpl->sizeX === 3 && count($canvasTpl->blocks) === 27,
	"PieceCanvas fillHollow and rotate");

$hutRes = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($owNative, 913997947, \Cubiomes\DIM_OVERWORLD, "swamp_hut", 0, 0);
$hutPieces = $hutRes !== null ? (new \Newlandpe\CubiomesGenerator\structure\builder\SwampHutBuilder($owNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("swamp_hut", $hutRes->x, $hutRes->z, []),
	new \pocketmine\utils\Random(123)
) : [];
$hutHasStairs = $hutHasCauldron = $hutHasTable = $hutHasPot = false;
if($hutPieces !== []){
	$reg = RuntimeBlockStateRegistry::getInstance();
	foreach($hutPieces[0]->template->blocks as $id){
		$b = $reg->fromStateId($id);
		if($b instanceof Stair && $b->getTypeId() === VanillaBlocks::SPRUCE_STAIRS()->getTypeId()) $hutHasStairs = true;
		if($b->getTypeId() === VanillaBlocks::CAULDRON()->getTypeId()) $hutHasCauldron = true;
		if($b->getTypeId() === VanillaBlocks::CRAFTING_TABLE()->getTypeId()) $hutHasTable = true;
	}
	foreach($hutPieces[0]->template->tileBlocks as $tb){
		if($tb instanceof \pocketmine\block\FlowerPot && $tb->getPlant()?->getTypeId() === VanillaBlocks::RED_MUSHROOM()->getTypeId()){
			$hutHasPot = true;
		}
	}
}
check($hutHasStairs && $hutHasCauldron && $hutHasTable && $hutHasPot,
	"SwampHutBuilder has spruce stair roof, cauldron, crafting table, and potted red mushroom");

$wellRes = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($owNative, 913997947, \Cubiomes\DIM_OVERWORLD, "desert_well", 0, 0, 12800);
$wellPieces = [];
if($wellRes !== null){
	$wellPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\DesertWellBuilder($owNative))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("desert_well", $wellRes->x, $wellRes->z, []),
		new \pocketmine\utils\Random(456)
	);
}
if($wellPieces === []){
	// fallback to any dry spot for geometry verification
	$wellRes = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($owNative, \Cubiomes\DIM_OVERWORLD, "desert", 0, 0);
	if($wellRes !== null){
		$wellPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\DesertWellBuilder($owNative))->build(
			new \Newlandpe\CubiomesGenerator\structure\StructureRequest("desert_well", $wellRes->x, $wellRes->z, []),
			new \pocketmine\utils\Random(456)
		);
	}
}
$wellWaterY2 = 0;
$wellSlabs = 0;
if($wellPieces !== []){
	$wt = $wellPieces[0]->template;
	$reg = RuntimeBlockStateRegistry::getInstance();
	foreach($wt->blocks as $idx => $id){
		[, $ly, ] = $wt->position($idx);
		if($ly === 2 && $id === VanillaBlocks::WATER()->getStateId()) ++$wellWaterY2;
		if($reg->fromStateId($id) instanceof \pocketmine\block\Slab) ++$wellSlabs;
	}
}
check($wellWaterY2 === 5 && $wellSlabs >= 12, "DesertWellBuilder has cross water basin ($wellWaterY2) and sandstone slabs ($wellSlabs)");

$dpRes = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($owNative, 913997947, \Cubiomes\DIM_OVERWORLD, "desert_pyramid", 0, 0, 12800);
$dpPieces = $dpRes !== null ? (new \Newlandpe\CubiomesGenerator\structure\builder\DesertPyramidBuilder($owNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("desert_pyramid", $dpRes->x, $dpRes->z, []),
	new \pocketmine\utils\Random(789)
) : [];
$dpTnt = $dpStairs = $dpOrange = $dpBlue = $dpPlate = 0;
if($dpPieces !== []){
	$reg = RuntimeBlockStateRegistry::getInstance();
	$tntId = JavaBlockTranslator::fromString("minecraft:tnt")?->getStateId();
	$plateId = JavaBlockTranslator::fromString("minecraft:stone_pressure_plate")?->getStateId();
	$orangeId = VanillaBlocks::STAINED_CLAY()->setColor(\pocketmine\block\utils\DyeColor::ORANGE)->getStateId();
	$blueId = VanillaBlocks::STAINED_CLAY()->setColor(\pocketmine\block\utils\DyeColor::BLUE)->getStateId();
	foreach($dpPieces[0]->template->blocks as $id){
		if($id === $tntId) ++$dpTnt;
		if($id === $plateId) ++$dpPlate;
		if($id === $orangeId) ++$dpOrange;
		if($id === $blueId) ++$dpBlue;
		if($reg->fromStateId($id) instanceof Stair) ++$dpStairs;
	}
}
check($dpPieces !== [] && count($dpPieces[0]->template->tileBlocks) === 4 && $dpTnt === 9 && $dpPlate === 1 && $dpStairs > 0 && $dpOrange > 0 && $dpBlue === 1,
	"DesertPyramidBuilder has 4 chests, 9 TNT, pressure plate, stairs, and terracotta emblem");

$jtRes = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($owNative, 913997947, \Cubiomes\DIM_OVERWORLD, "jungle_temple", 0, 0, 12800);
$jtPieces = $jtRes !== null ? (new \Newlandpe\CubiomesGenerator\structure\builder\JungleTempleBuilder($owNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("jungle_temple", $jtRes->x, $jtRes->z, []),
	new \pocketmine\utils\Random(101)
) : [];
$jtCobble = $jtMossy = $jtHooks = $jtLevers = $jtRepeaters = 0;
if($jtPieces !== []){
	$cobbleId = VanillaBlocks::COBBLESTONE()->getStateId();
	$mossyId = JavaBlockTranslator::fromString("minecraft:mossy_cobblestone")?->getStateId();
	$reg = RuntimeBlockStateRegistry::getInstance();
	foreach($jtPieces[0]->template->blocks as $id){
		if($id === $cobbleId) ++$jtCobble;
		if($id === $mossyId) ++$jtMossy;
		$b = $reg->fromStateId($id);
		if($b instanceof \pocketmine\block\TripwireHook) ++$jtHooks;
		if($b instanceof \pocketmine\block\Lever) ++$jtLevers;
		if($b instanceof \pocketmine\block\RedstoneRepeater) ++$jtRepeaters;
	}
}
check($jtPieces !== [] && $jtCobble > 0 && $jtMossy > 0 && $jtHooks === 4 && $jtLevers === 3 && $jtRepeaters === 1 && count($jtPieces[0]->template->tileBlocks) === 4,
	"JungleTempleBuilder has mossy cobble, 4 tripwire hooks, 3 levers, repeater, and 4 containers");

$geodeFoundCrystal = false;
$geodeHasAll = false;
for($seed = 1; $seed <= 20 && !$geodeFoundCrystal; ++$seed){
	$gp = (new \Newlandpe\CubiomesGenerator\structure\builder\GeodeBuilder($owNative))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("geode", 0, 0, []),
		new \pocketmine\utils\Random($seed)
	);
	$gBasalt = $gCalcite = $gBudding = $gCrystal = 0;
	$basaltId = JavaBlockTranslator::fromString("minecraft:smooth_basalt")?->getStateId();
	$calciteId = VanillaBlocks::CALCITE()->getStateId();
	$buddingId = VanillaBlocks::BUDDING_AMETHYST()->getStateId();
	$reg = RuntimeBlockStateRegistry::getInstance();
	foreach($gp[0]->template->blocks as $id){
		if($id === $basaltId) ++$gBasalt;
		if($id === $calciteId) ++$gCalcite;
		if($id === $buddingId) ++$gBudding;
		if($reg->fromStateId($id) instanceof \pocketmine\block\AmethystCluster) ++$gCrystal;
	}
	if($gBasalt > 0 && $gCalcite > 0 && $gBudding > 0){
		$geodeHasAll = true;
	}
	if($gCrystal > 0){
		$geodeFoundCrystal = true;
	}
}
check($geodeHasAll && $geodeFoundCrystal, "GeodeBuilder produces smooth basalt, calcite, budding amethyst, and crystals");

$islandCountTop = 0;
$islandCountBot = 0;
for($ex = 300; $ex <= 900 && $islandCountTop === 0; $ex += 32){
	if($endNative->getSurfaceHeight($ex + 8, 8) >= 20){
		continue;
	}
	$ip = (new \Newlandpe\CubiomesGenerator\structure\builder\EndIslandBuilder($endNative))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("end_island", $ex, 0, []),
		new \pocketmine\utils\Random(1)
	);
	if($ip === []){
		continue;
	}
	$it = $ip[0]->template;
	foreach($it->blocks as $idx => $_){
		[, $ly, ] = $it->position($idx);
		if($ly === $it->sizeY - 1) ++$islandCountTop;
		if($ly === 0) ++$islandCountBot;
	}
}
check($islandCountTop > $islandCountBot && $islandCountBot > 0, "EndIslandBuilder forms inverted cone (top=$islandCountTop, bottom=$islandCountBot)");

$btPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\BuriedTreasureBuilder($owNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("buried_treasure", 0, 0, []),
	new \pocketmine\utils\Random(1)
);
check($btPieces !== [] && $btPieces[0]->template->sizeX === 3 && count($btPieces[0]->template->tileBlocks) === 1,
	"BuriedTreasureBuilder encases chest in 3x3x3 shell");

// Wave 2 checks
$orientOk = true;
$expectedFacings = [
	0 => \pocketmine\math\Facing::NORTH, // SOUTH mirrored across Z -> NORTH
	1 => \pocketmine\math\Facing::EAST,  // SOUTH mirrored(false) -> NORTH, rotated(1) -> EAST
	2 => \pocketmine\math\Facing::SOUTH, // identity
	3 => \pocketmine\math\Facing::WEST,  // SOUTH rotated(1) -> WEST
];
$reg = RuntimeBlockStateRegistry::getInstance();
$southStair = VanillaBlocks::STONE_BRICK_STAIRS()->setFacing(\pocketmine\math\Facing::SOUTH)->getStateId();
foreach([0, 1, 2, 3] as $rot){
	$oc = new \Newlandpe\CubiomesGenerator\structure\builder\PieceCanvas(5, 3, 9);
	$oc->set(1, 1, 2, $southStair);
	$ot = $oc->toOrientedTemplate($rot);
	$foundPos = null;
	$foundFacing = null;
	foreach($ot->blocks as $idx => $id){
		[$wx, $wy, $wz] = $ot->position($idx);
		$foundPos = [$wx, $wy, $wz];
		$b = $reg->fromStateId($id);
		if($b instanceof \pocketmine\block\Stair){
			$foundFacing = $b->getFacing();
		}
	}
	if($foundPos === null){
		$orientOk = false;
		break;
	}
	[$backX, $backZ] = \Newlandpe\CubiomesGenerator\structure\builder\PieceCanvas::worldOffsetToLocal($foundPos[0], $foundPos[2], 5, 9, $rot);
	if($backX !== 1 || $backZ !== 2 || $foundFacing !== $expectedFacings[$rot]){
		$orientOk = false;
	}
}
check($orientOk, "PieceCanvas toOrientedTemplate and worldOffsetToLocal round-trip across 4 rotations");

$gwPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\EndGatewayBuilder($endNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("end_gateway", 0, 0, ["fixed" => true]),
	new \pocketmine\utils\Random(1)
);
$gwBedrock = 0;
$gwHasCaps = false;
if($gwPieces !== []){
	$bedrockId = VanillaBlocks::BEDROCK()->getStateId();
	$gt = $gwPieces[0]->template;
	foreach($gt->blocks as $id){
		if($id === $bedrockId) ++$gwBedrock;
	}
	$gwHasCaps = ($gt->blocks[$gt->index(1, 1, 1)] ?? null) === $bedrockId
		&& ($gt->blocks[$gt->index(1, 3, 1)] ?? null) === $bedrockId
		&& !isset($gt->blocks[$gt->index(1, 2, 1)]);
}
check($gwBedrock === 12 && $gwHasCaps, "EndGatewayBuilder fixed gateway has 12 bedrock blocks including inner caps");

$monPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\MonumentBuilder($owNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("monument", 0, 0, []),
	new \pocketmine\utils\Random(42)
);
$monGold = $monWet = $monLantern = $monBricks = $monFloorY0 = 0;
$monFlagsOk = false;
if($monPieces !== []){
	$mp = $monPieces[0];
	$mt = $mp->template;
	$monFlagsOk = $mt->sizeX === 58 && $mt->sizeY === 23 && $mt->sizeZ === 58
		&& ($mp->flags & PlacedPiece::FLOOD) !== 0
		&& ($mp->flags & PlacedPiece::FOUNDATION) !== 0;
	$goldId = VanillaBlocks::GOLD()->getStateId();
	$wetSpongeId = VanillaBlocks::SPONGE()->setWet(true)->getStateId();
	$lanternId = VanillaBlocks::SEA_LANTERN()->getStateId();
	$bricksId = VanillaBlocks::PRISMARINE_BRICKS()->getStateId();
	foreach($mt->blocks as $idx => $id){
		[, $ly, ] = $mt->position($idx);
		if($ly === 0) ++$monFloorY0;
		if($id === $goldId) ++$monGold;
		if($id === $wetSpongeId) ++$monWet;
		if($id === $lanternId) ++$monLantern;
		if($id === $bricksId) ++$monBricks;
	}
}
check($monFlagsOk && $monGold === 8 && $monWet >= 20 && $monLantern >= 20 && $monBricks > 0 && $monFloorY0 > 0 && $monFloorY0 < (58 * 58 / 2),
	"MonumentBuilder has 58x23x58 layout, stilts (y0=$monFloorY0), 8 gold, $monWet wet sponges, and $monLantern lanterns");

$fortHasStairs = $fortHasFence = $fortHasSpawner = $fortHasSoul = $fortHasWart = $fortHasFoundation = false;
$nbFenceId = VanillaBlocks::NETHER_BRICK_FENCE()->getStateId();
$soulId = VanillaBlocks::SOUL_SAND()->getStateId();
$wartId = VanillaBlocks::NETHER_WART()->getStateId();
for($fcx = -60; $fcx <= 60; $fcx += 4){
	for($fcz = -60; $fcz <= 60; $fcz += 4){
		foreach($netherNative->getStructuresForChunk($fcx, $fcz) as $fs){
			if($fs["type"] !== "fortress"){
				continue;
			}
			$fortPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\FortressBuilder($netherNative))->build(
				new \Newlandpe\CubiomesGenerator\structure\StructureRequest("fortress", $fs["x"], $fs["z"], []),
				new \pocketmine\utils\Random(1)
			);
			foreach($fortPieces as $fp){
				if(($fp->flags & PlacedPiece::FOUNDATION) !== 0) $fortHasFoundation = true;
				foreach($fp->template->tileBlocks as $tb){
					if($tb->getTypeId() === VanillaBlocks::MONSTER_SPAWNER()->getTypeId()) $fortHasSpawner = true;
				}
				foreach($fp->template->blocks as $id){
					if($id === $nbFenceId) $fortHasFence = true;
					if($id === $soulId) $fortHasSoul = true;
					if($id === $wartId) $fortHasWart = true;
					$b = $reg->fromStateId($id);
					if($b instanceof \pocketmine\block\Stair && $b->getTypeId() === VanillaBlocks::NETHER_BRICK_STAIRS()->getTypeId()){
						$fortHasStairs = true;
					}
				}
			}
			if($fortHasStairs && $fortHasFence && $fortHasSpawner && $fortHasSoul && $fortHasWart && $fortHasFoundation){
				break 3;
			}
		}
	}
}
check($fortHasStairs && $fortHasFence && $fortHasSpawner && $fortHasSoul && $fortHasWart && $fortHasFoundation,
	"FortressBuilder has stairs=$fortHasStairs fence=$fortHasFence spawner=$fortHasSpawner soul=$fortHasSoul wart=$fortHasWart found=$fortHasFoundation");

$shPortalFrames = 0;
$shHasSpawner = $shHasLava = $shHasBookshelf = $shHasLadder = $shHasCobweb = $shHasBars = $shHasIronDoor = false;
$shList = $owNative->getStrongholds(3);
foreach($shList as $shPos){
	$shBuilt = (new \Newlandpe\CubiomesGenerator\structure\builder\StrongholdBuilder($owNative))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("stronghold", $shPos["x"], $shPos["z"], []),
		new \pocketmine\utils\Random(1)
	);
	$bookshelfId = VanillaBlocks::BOOKSHELF()->getStateId();
	$cobwebId = VanillaBlocks::COBWEB()->getStateId();
	$barsId = VanillaBlocks::IRON_BARS()->getStateId();
	$lavaId = VanillaBlocks::LAVA()->getStateId();
	$ironDoorType = VanillaBlocks::IRON_DOOR()->getTypeId();
	$spawnerType = VanillaBlocks::MONSTER_SPAWNER()->getTypeId();
	foreach($shBuilt as $sp){
		$pFrames = 0;
		$pHasSpawner = false;
		$pHasLava = false;
		foreach($sp->template->tileBlocks as $tb){
			if($tb->getTypeId() === $spawnerType){
				$pHasSpawner = true;
				$shHasSpawner = true;
			}
		}
		foreach($sp->template->blocks as $id){
			if($id === $bookshelfId) $shHasBookshelf = true;
			if($id === $cobwebId) $shHasCobweb = true;
			if($id === $barsId) $shHasBars = true;
			if($id === $lavaId){
				$pHasLava = true;
				$shHasLava = true;
			}
			$b = $reg->fromStateId($id);
			if($b instanceof \pocketmine\block\EndPortalFrame) ++$pFrames;
			if($b instanceof \pocketmine\block\Ladder) $shHasLadder = true;
			if($b->getTypeId() === $ironDoorType) $shHasIronDoor = true;
		}
		if($pFrames === 12 && $pHasSpawner && $pHasLava){
			$shPortalFrames = 12;
		}
	}
	if($shPortalFrames === 12 && $shHasBookshelf && $shHasLadder && $shHasCobweb && $shHasBars && $shHasIronDoor){
		break;
	}
}
check($shPortalFrames === 12 && $shHasSpawner && $shHasLava && $shHasBookshelf && $shHasLadder && $shHasCobweb && $shHasBars && $shHasIronDoor,
	"StrongholdBuilder has portal room (12 frames+spawner+lava), library (bookshelves+ladder+cobwebs), and prison hall (bars+iron door)");

$msHasDomeRoom = $msHasCrossingTorches = $msHasCobwebs = $msHasBeams = false;
$msChestCount = 0;
$msDirtId = VanillaBlocks::DIRT()->getStateId();
$msCobwebId = VanillaBlocks::COBWEB()->getStateId();
$msOakFenceId = VanillaBlocks::OAK_FENCE()->getStateId();
$msDarkFenceId = VanillaBlocks::DARK_OAK_FENCE()->getStateId();
$msChestType = VanillaBlocks::CHEST()->getTypeId();
$msTorchType = VanillaBlocks::TORCH()->getTypeId();
for($mcx = -40; $mcx <= 40; $mcx += 4){
	for($mcz = -40; $mcz <= 40; $mcz += 4){
		foreach($owNative->getStructuresForChunk($mcx, $mcz) as $ms){
			if($ms["type"] !== "mineshaft"){
				continue;
			}
			$msPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\MineshaftBuilder($owNative))->build(
				new \Newlandpe\CubiomesGenerator\structure\StructureRequest("mineshaft", $ms["x"], $ms["z"], []),
				new \pocketmine\utils\Random(1)
			);
			foreach($msPieces as $mp){
				$mt = $mp->template;
				foreach($mt->tileBlocks as $tb){
					if($tb->getTypeId() === $msChestType) ++$msChestCount;
				}
				// MS_ROOM check: dirt floor with fewer blocks on top layer (domed ceiling)
				if($mt->sizeX >= 7 && $mt->sizeZ >= 7 && $mt->sizeY >= 5){
					$y0Dirt = $topCount = 0;
					foreach($mt->blocks as $idx => $id){
						[, $ly, ] = $mt->position($idx);
						if($ly === 0 && $id === $msDirtId) ++$y0Dirt;
						if($ly === $mt->sizeY - 1) ++$topCount;
					}
					if($y0Dirt === $mt->sizeX * $mt->sizeZ && $topCount > 0 && $topCount < $y0Dirt){
						$msHasDomeRoom = true;
					}
				}
				// MS_CROSSING check: 5x5 (or wider) with >= 4 wall torches and corner columns
				if($mt->sizeX === 5 && $mt->sizeZ === 5 && $mt->sizeY >= 4){
					$torches = 0;
					foreach($mt->blocks as $id){
						if($reg->fromStateId($id)->getTypeId() === $msTorchType) ++$torches;
					}
					$hasCorners = isset($mt->blocks[$mt->index(0, 1, 0)])
						&& isset($mt->blocks[$mt->index(4, 1, 0)])
						&& isset($mt->blocks[$mt->index(0, 1, 4)])
						&& isset($mt->blocks[$mt->index(4, 1, 4)]);
					if($torches >= 4 && $hasCorners){
						$msHasCrossingTorches = true;
					}
				}
				// Corridor cobwebs & fence beams
				foreach($mt->blocks as $id){
					if($id === $msCobwebId) $msHasCobwebs = true;
					if($id === $msOakFenceId || $id === $msDarkFenceId) $msHasBeams = true;
				}
			}
			if($msHasDomeRoom && $msHasCrossingTorches && $msHasCobwebs && $msHasBeams && $msChestCount >= 1){
				break 3;
			}
		}
	}
}
check($msHasDomeRoom && $msHasCrossingTorches && $msHasCobwebs && $msHasBeams && $msChestCount >= 1,
	"MineshaftBuilder has dome=$msHasDomeRoom crossTorches=$msHasCrossingTorches cobwebs=$msHasCobwebs beams=$msHasBeams chests=$msChestCount");

$coralPlanner = new StructurePlanner(null, $owNative, 913997947);
$coralPlacer = new StructurePlacer($owNative);
$coralPiecesFound = 0;
$coralBlocks = $coralPlants = $coralWallFans = $coralWallFansSupported = $coralPickles = $coralDry = $coralAboveSea = $coralOutOfRange = 0;
$coralReg = RuntimeBlockStateRegistry::getInstance();
$waterStateId = VanillaBlocks::WATER()->getStateId();
$seenCoralChunks = [];
$coralLoc = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($owNative, 913997947, \Cubiomes\DIM_OVERWORLD, "coral", 0, 0);
$coralBaseX = $coralLoc !== null ? ($coralLoc->x >> 4) : 0;
$coralBaseZ = $coralLoc !== null ? ($coralLoc->z >> 4) : 0;
for($cx = $coralBaseX - 24; $cx <= $coralBaseX + 24 && ($coralPiecesFound < 25 || $coralWallFans === 0 || $coralPickles === 0); $cx += 2){
	for($cz = $coralBaseZ - 24; $cz <= $coralBaseZ + 24 && ($coralPiecesFound < 25 || $coralWallFans === 0 || $coralPickles === 0); $cz += 2){
		foreach(\Newlandpe\CubiomesGenerator\structure\source\Features::near($owNative, 913997947, $cx, $cz) as $feat){
			if($feat["type"] !== "coral"){
				continue;
			}
			$fk = "{$feat["x"]}:{$feat["z"]}";
			if(isset($seenCoralChunks[$fk])){
				continue;
			}
			$seenCoralChunks[$fk] = true;
			$pieces = $coralPlanner->plan($feat);
			if($pieces === []){
				continue;
			}
			++$coralPiecesFound;
			$fx = $feat["x"];
			$fz = $feat["z"];
			$touched = [];
			foreach($pieces as $piece){
				$pt = $piece->template;
				foreach($pt->blocks as $idx => $sid){
					[$lx, $ly, $lz] = $pt->position($idx);
					$wx = $piece->x + $lx;
					$wy = $piece->y + $ly;
					$wz = $piece->z + $lz;
					if($wy > 62){
						++$coralAboveSea;
					}
					if($wx < $fx - 16 || $wx > $fx + 31 || $wz < $fz - 16 || $wz > $fz + 31){
						++$coralOutOfRange;
					}
					$touched[($wx >> 4) . ":" . ($wz >> 4)] = [$wx >> 4, $wz >> 4];
					$blk = $coralReg->fromStateId($sid);
					if($blk instanceof \pocketmine\block\CoralBlock && !$blk->isDead()){
						++$coralBlocks;
					}elseif(($blk instanceof \pocketmine\block\Coral || $blk instanceof \pocketmine\block\FloorCoralFan) && !$blk->isDead()){
						++$coralPlants;
					}elseif($blk instanceof \pocketmine\block\WallCoralFan && !$blk->isDead()){
						++$coralWallFans;
						$opp = \pocketmine\math\Facing::opposite($blk->getFacing());
						[$odx, $odz] = match($opp){
							\pocketmine\math\Facing::NORTH => [0, -1],
							\pocketmine\math\Facing::EAST => [1, 0],
							\pocketmine\math\Facing::SOUTH => [0, 1],
							\pocketmine\math\Facing::WEST => [-1, 0],
							default => [0, 0],
						};
						$sx = $lx + $odx;
						$sz = $lz + $odz;
						if($sx >= 0 && $sx < $pt->sizeX && $sz >= 0 && $sz < $pt->sizeZ){
							$supportSid = $pt->blocks[$pt->index($sx, $ly, $sz)] ?? null;
							if($supportSid !== null && $coralReg->fromStateId($supportSid) instanceof \pocketmine\block\CoralBlock){
								++$coralWallFansSupported;
							}
						}
					}elseif($blk instanceof \pocketmine\block\SeaPickle){
						++$coralPickles;
					}
				}
			}
			foreach($touched as [$tcx, $tcz]){
				$chunk = new \pocketmine\world\format\Chunk([], false);
				$coralPlacer->place($chunk, $tcx, $tcz, $pieces);
				for($bx = 0; $bx < 16; ++$bx){
					for($bz = 0; $bz < 16; ++$bz){
						for($y = -64; $y <= 62; ++$y){
							$sid = $chunk->getBlockStateId($bx, $y, $bz);
							$blk = $coralReg->fromStateId($sid);
							if($blk instanceof \pocketmine\block\BaseCoral || $blk instanceof \pocketmine\block\SeaPickle){
								$layers = $chunk->getSubChunk($y >> 4)->getBlockLayers();
								if(!isset($layers[1]) || $layers[1]->get($bx, $y & 15, $bz) !== $waterStateId){
									++$coralDry;
								}
							}
						}
					}
				}
			}
		}
	}
}
check($coralPiecesFound > 0 && $coralBlocks > 0, "procedural CoralBuilder generated $coralPiecesFound reefs with $coralBlocks coral blocks without templates");
check($coralPlants > 0 && $coralWallFans > 0 && $coralPickles > 0, "procedural CoralBuilder decorations: plants=$coralPlants wallFans=$coralWallFans pickles=$coralPickles");
check($coralWallFans === $coralWallFansSupported, "procedural CoralBuilder wall coral fans are all supported ($coralWallFansSupported/$coralWallFans)");
check($coralAboveSea === 0 && $coralOutOfRange === 0 && $coralDry === 0, "procedural CoralBuilder bounds and waterlogging: aboveSea=$coralAboveSea outOfRange=$coralOutOfRange dry=$coralDry");

echo "-- Java datapack & AncientCity cavern\n";
$tmpDp = sys_get_temp_dir() . "/cb_dp_test_" . bin2hex(random_bytes(4));
$dpBase = "$tmpDp/data/minecraft";
$dpDirs = [
	"$dpBase/worldgen/structure",
	"$dpBase/worldgen/template_pool/test",
	"$dpBase/worldgen/processor_list",
	"$dpBase/tags/block",
	"$dpBase/structure/end_city",
	"$dpBase/structure/woodland_mansion",
	"$dpBase/structure/igloo",
	"$dpBase/structure/fossil",
	"$dpBase/structure/pillager_outpost",
	"$dpBase/structure/underwater_ruin",
];
foreach($dpDirs as $d){
	@mkdir($d, 0777, true);
}
try{
	file_put_contents("$dpBase/worldgen/structure/ancient_city.json", json_encode([
		"type" => "minecraft:jigsaw",
		"terrain_adaptation" => "beard_box",
	]));
	file_put_contents("$dpBase/worldgen/template_pool/test/pool.json", json_encode([
		"fallback" => "minecraft:test/end",
		"elements" => [
			["weight" => 3, "element" => [
				"element_type" => "minecraft:single_pool_element",
				"location" => "minecraft:test/room",
				"projection" => "terrain_matching",
				"processors" => "minecraft:test_proc",
			]],
			["weight" => 1, "element" => ["element_type" => "minecraft:empty_pool_element"]],
		],
	]));
	file_put_contents("$dpBase/tags/block/inner.json", json_encode(["values" => ["minecraft:stone_bricks"]]));
	file_put_contents("$dpBase/tags/block/outer.json", json_encode(["values" => ["#minecraft:inner", "minecraft:obsidian"]]));
	file_put_contents("$dpBase/tags/block/protected.json", json_encode(["values" => ["minecraft:bedrock"]]));
	file_put_contents("$dpBase/worldgen/processor_list/test_proc.json", json_encode([
		"processors" => [
			["processor_type" => "minecraft:protected_blocks", "value" => "#minecraft:protected"],
			["processor_type" => "minecraft:block_rot", "integrity" => 0.0, "rottable_blocks" => "minecraft:dirt"],
			["processor_type" => "minecraft:rule", "rules" => [
				[
					"input_predicate" => ["predicate_type" => "minecraft:block_match", "block" => "minecraft:deepslate_bricks"],
					"location_predicate" => ["predicate_type" => "minecraft:always_true"],
					"output_state" => ["Name" => "minecraft:cracked_deepslate_bricks"],
				],
				[
					"input_predicate" => ["predicate_type" => "minecraft:random_block_match", "block" => "minecraft:deepslate_tiles", "probability" => 1.0],
					"location_predicate" => ["predicate_type" => "minecraft:always_true"],
					"output_state" => ["Name" => "minecraft:cracked_deepslate_tiles"],
				],
				[
					"input_predicate" => ["predicate_type" => "minecraft:block_match", "block" => "minecraft:bedrock"],
					"location_predicate" => ["predicate_type" => "minecraft:always_true"],
					"output_state" => ["Name" => "minecraft:air"],
				],
			]],
		],
	]));

	$dp = \Newlandpe\CubiomesGenerator\structure\datapack\JavaDatapack::discover("$dpBase/structure", $tmpDp);
	check($dp !== null && $dp->terrainAdaptation("ancient_city") === "beard_box", "JavaDatapack loads terrain_adaptation");

	$pool = $dp?->templatePool("minecraft:test/pool");
	check(
		$pool !== null
		&& $pool->fallback === "test/end"
		&& count($pool->elements) === 2
		&& $pool->elements[0]->weight === 3
		&& $pool->elements[0]->location === "test/room"
		&& $pool->elements[0]->projection === "terrain_matching"
		&& $pool->elements[0]->processors === "test_proc"
		&& $pool->elements[1]->isEmpty,
		"JavaDatapack parses TemplatePool weights, fallback, projection, processors, and empty element"
	);

	$tagResolver = new \Newlandpe\CubiomesGenerator\structure\datapack\BlockTagResolver("$dpBase/tags/block");
	$resolvedTags = $tagResolver->resolve("#minecraft:outer");
	check(isset($resolvedTags["stone_bricks"]) && isset($resolvedTags["obsidian"]), "BlockTagResolver resolves nested # tags");

	$dsBricks = VanillaBlocks::DEEPSLATE_BRICKS()->getStateId();
	$dsTiles = VanillaBlocks::DEEPSLATE_TILES()->getStateId();
	$crackedBricks = VanillaBlocks::CRACKED_DEEPSLATE_BRICKS()->getStateId();
	$crackedTiles = VanillaBlocks::CRACKED_DEEPSLATE_TILES()->getStateId();
	$dirtId = VanillaBlocks::DIRT()->getStateId();
	$bedrockId = VanillaBlocks::BEDROCK()->getStateId();
	$procIn = new StructureTemplate(4, 1, 1, [
		0 => $dsBricks,
		1 => $dsTiles,
		2 => $dirtId,
		3 => $bedrockId,
	]);
	$procOut = $dp?->applyProcessors($procIn, "test_proc", new \pocketmine\utils\Random(1));
	check(
		$procOut !== null
		&& ($procOut->blocks[0] ?? null) === $crackedBricks
		&& ($procOut->blocks[1] ?? null) === $crackedTiles
		&& !isset($procOut->blocks[2])
		&& ($procOut->blocks[3] ?? null) === $bedrockId,
		"StructureProcessor applies rule, block_rot, and protected_blocks"
	);

	// 1. JavaDatapack::processorFor() normal vs zombie vs unknown
	@mkdir("$dpBase/worldgen/template_pool/village/plains", 0777, true);
	file_put_contents("$dpBase/worldgen/template_pool/village/plains/town_centers.json", json_encode([
		"fallback" => "minecraft:empty",
		"elements" => [
			["weight" => 50, "element" => [
				"element_type" => "minecraft:legacy_single_pool_element",
				"location" => "minecraft:village/plains/town_centers/plains_fountain_01",
				"processors" => "minecraft:mossify_20_percent",
				"projection" => "rigid",
			]],
			["weight" => 1, "element" => [
				"element_type" => "minecraft:legacy_single_pool_element",
				"location" => "minecraft:village/plains/zombie/town_centers/plains_fountain_01",
				"processors" => "minecraft:zombie_plains",
				"projection" => "rigid",
			]],
		],
	]));
	$dp2 = \Newlandpe\CubiomesGenerator\structure\datapack\JavaDatapack::discover("$dpBase/structure", $tmpDp);
	check(
		$dp2 !== null
		&& $dp2->processorFor("village/plains/town_centers", "village/plains/town_centers/plains_fountain_01") === "mossify_20_percent"
		&& $dp2->processorFor("village/plains/town_centers", "village/plains/zombie/town_centers/plains_fountain_01") === "zombie_plains"
		&& $dp2->processorFor("village/plains/town_centers", "village/plains/town_centers/unknown") === null,
		"JavaDatapack::processorFor returns normal vs zombie processors and null for unknown"
	);

	// 2. IglooBuilder replaces Trapdoor with Snow on basementless Java igloo/top.nbt
	$iglooRoot = (new \pocketmine\nbt\tag\CompoundTag())
		->setTag("size", new \pocketmine\nbt\tag\ListTag([
			new \pocketmine\nbt\tag\IntTag(2),
			new \pocketmine\nbt\tag\IntTag(1),
			new \pocketmine\nbt\tag\IntTag(1),
		]))
		->setTag("palette", new \pocketmine\nbt\tag\ListTag([
			(new \pocketmine\nbt\tag\CompoundTag())->setString("Name", "minecraft:oak_trapdoor"),
			(new \pocketmine\nbt\tag\CompoundTag())->setString("Name", "minecraft:snow_block"),
		]))
		->setTag("blocks", new \pocketmine\nbt\tag\ListTag([
			(new \pocketmine\nbt\tag\CompoundTag())
				->setTag("pos", new \pocketmine\nbt\tag\ListTag([new \pocketmine\nbt\tag\IntTag(0), new \pocketmine\nbt\tag\IntTag(0), new \pocketmine\nbt\tag\IntTag(0)]))
				->setInt("state", 0),
			(new \pocketmine\nbt\tag\CompoundTag())
				->setTag("pos", new \pocketmine\nbt\tag\ListTag([new \pocketmine\nbt\tag\IntTag(1), new \pocketmine\nbt\tag\IntTag(0), new \pocketmine\nbt\tag\IntTag(0)]))
				->setInt("state", 1),
		]));
	file_put_contents("$dpBase/structure/igloo/top.nbt", gzencode((new \pocketmine\nbt\BigEndianNbtSerializer())->write(new \pocketmine\nbt\TreeRoot($iglooRoot))));
	$igLib = new \Newlandpe\CubiomesGenerator\structure\template\StructureLibrary("$dpBase/structure", $tmpDp);
	$igBuilder = new \Newlandpe\CubiomesGenerator\structure\builder\IglooBuilder($igLib, $owNative, 913997947);
	$igTested = false;
	$igOk = false;
	for($icx = -200; $icx <= 200 && !$igTested; $icx += 4){
		for($icz = -200; $icz <= 200 && !$igTested; $icz += 4){
			foreach($owNative->getStructuresForChunk($icx, $icz) as $is){
				if($is["type"] !== "igloo"){
					continue;
				}
				$iv = $owNative->getStructureVariant("igloo", $is["x"], $is["z"]);
				if($iv !== null && !$iv["basement"] && $owNative->getSurfaceHeight($is["x"] + 8, $is["z"] + 8) >= 63){
					$igPieces = $igBuilder->build(
						new \Newlandpe\CubiomesGenerator\structure\StructureRequest("igloo", $is["x"], $is["z"], []),
						new \pocketmine\utils\Random(1)
					);
					$igTested = true;
					$snowId = VanillaBlocks::SNOW()->getStateId();
					$traps = $snows = 0;
					foreach($igPieces[0]->template->blocks as $bid){
						if($reg->fromStateId($bid) instanceof \pocketmine\block\Trapdoor) ++$traps;
						if($bid === $snowId) ++$snows;
					}
					$igOk = $igPieces !== [] && $traps === 0 && $snows === 2;
					break 3;
				}
			}
		}
	}
	check($igTested && $igOk, "IglooBuilder strips Trapdoor and replaces with snow for basementless Java igloo/top.nbt");

	// 3. PillagerOutpostBuilder fallback overlay + datapack Jigsaw assembly with list_pool_element
	$mkSingleNbt = static function(string $blockName, int $sx = 1, int $sy = 1, int $sz = 1, int $bx = 0, int $by = 0, int $bz = 0) : string{
		$root = (new \pocketmine\nbt\tag\CompoundTag())
			->setTag("size", new \pocketmine\nbt\tag\ListTag([
				new \pocketmine\nbt\tag\IntTag($sx),
				new \pocketmine\nbt\tag\IntTag($sy),
				new \pocketmine\nbt\tag\IntTag($sz),
			]))
			->setTag("palette", new \pocketmine\nbt\tag\ListTag([
				(new \pocketmine\nbt\tag\CompoundTag())->setString("Name", $blockName),
			]))
			->setTag("blocks", new \pocketmine\nbt\tag\ListTag([
				(new \pocketmine\nbt\tag\CompoundTag())
					->setTag("pos", new \pocketmine\nbt\tag\ListTag([
						new \pocketmine\nbt\tag\IntTag($bx),
						new \pocketmine\nbt\tag\IntTag($by),
						new \pocketmine\nbt\tag\IntTag($bz),
					]))
					->setInt("state", 0),
			]));
		return gzencode((new \pocketmine\nbt\BigEndianNbtSerializer())->write(new \pocketmine\nbt\TreeRoot($root)));
	};
	$mkJigsawNbt = static function(int $sx, int $sy, int $sz, array $blocks, array $jigsaws) : string{
		$paletteNames = [];
		$paletteTags = [];
		$paletteIdx = static function(string $name, array $props = []) use (&$paletteNames, &$paletteTags) : int{
			$key = $name . json_encode($props);
			if(!isset($paletteNames[$key])){
				$tag = (new \pocketmine\nbt\tag\CompoundTag())->setString("Name", $name);
				if($props !== []){
					$pt = new \pocketmine\nbt\tag\CompoundTag();
					foreach($props as $k => $v){
						$pt->setString($k, $v);
					}
					$tag->setTag("Properties", $pt);
				}
				$paletteNames[$key] = count($paletteTags);
				$paletteTags[] = $tag;
			}
			return $paletteNames[$key];
		};
		$blockList = [];
		foreach($blocks as [$bx, $by, $bz, $bName]){
			$blockList[] = (new \pocketmine\nbt\tag\CompoundTag())
				->setTag("pos", new \pocketmine\nbt\tag\ListTag([new \pocketmine\nbt\tag\IntTag($bx), new \pocketmine\nbt\tag\IntTag($by), new \pocketmine\nbt\tag\IntTag($bz)]))
				->setInt("state", $paletteIdx($bName));
		}
		foreach($jigsaws as [$jx, $jy, $jz, $orient, $jName, $jTarget, $jPool]){
			$blockList[] = (new \pocketmine\nbt\tag\CompoundTag())
				->setTag("pos", new \pocketmine\nbt\tag\ListTag([new \pocketmine\nbt\tag\IntTag($jx), new \pocketmine\nbt\tag\IntTag($jy), new \pocketmine\nbt\tag\IntTag($jz)]))
				->setInt("state", $paletteIdx("minecraft:jigsaw", ["orientation" => $orient]))
				->setTag("nbt", (new \pocketmine\nbt\tag\CompoundTag())
					->setString("name", $jName)
					->setString("target", $jTarget)
					->setString("pool", $jPool)
					->setString("final_state", "minecraft:air"));
		}
		$root = (new \pocketmine\nbt\tag\CompoundTag())
			->setTag("size", new \pocketmine\nbt\tag\ListTag([new \pocketmine\nbt\tag\IntTag($sx), new \pocketmine\nbt\tag\IntTag($sy), new \pocketmine\nbt\tag\IntTag($sz)]))
			->setTag("palette", new \pocketmine\nbt\tag\ListTag($paletteTags))
			->setTag("blocks", new \pocketmine\nbt\tag\ListTag($blockList));
		return gzencode((new \pocketmine\nbt\BigEndianNbtSerializer())->write(new \pocketmine\nbt\TreeRoot($root)));
	};
	file_put_contents("$dpBase/structure/pillager_outpost/base_plate.nbt", $mkJigsawNbt(3, 3, 3, [], [
		[1, 0, 2, "north_up", "minecraft:entrance", "minecraft:entrance", "minecraft:pillager_outpost/towers"],
	]));
	file_put_contents("$dpBase/structure/pillager_outpost/watchtower.nbt", $mkJigsawNbt(3, 3, 3, [
		[0, 0, 0, "minecraft:stone"],
	], [
		[1, 0, 1, "south_up", "minecraft:entrance", "minecraft:entrance", "minecraft:empty"],
	]));
	file_put_contents("$dpBase/structure/pillager_outpost/watchtower_overgrown.nbt", $mkSingleNbt("minecraft:mossy_cobblestone", 3, 3, 3, 2, 1, 0));
	file_put_contents("$dpBase/worldgen/processor_list/outpost_rot.json", json_encode([
		"processors" => [["processor_type" => "minecraft:block_rot", "integrity" => 1.0]],
	]));
	@mkdir("$dpBase/worldgen/template_pool/pillager_outpost", 0777, true);
	file_put_contents("$dpBase/worldgen/template_pool/pillager_outpost/base_plates.json", json_encode([
		"fallback" => "minecraft:empty",
		"elements" => [["weight" => 1, "element" => [
			"element_type" => "minecraft:legacy_single_pool_element",
			"location" => "minecraft:pillager_outpost/base_plate",
			"projection" => "rigid",
		]]],
	]));
	file_put_contents("$dpBase/worldgen/template_pool/pillager_outpost/towers.json", json_encode([
		"fallback" => "minecraft:empty",
		"elements" => [["weight" => 1, "element" => [
			"element_type" => "minecraft:list_pool_element",
			"projection" => "rigid",
			"elements" => [
				["element_type" => "minecraft:legacy_single_pool_element", "location" => "minecraft:pillager_outpost/watchtower", "projection" => "rigid"],
				["element_type" => "minecraft:legacy_single_pool_element", "location" => "minecraft:pillager_outpost/watchtower_overgrown", "processors" => "minecraft:outpost_rot", "projection" => "rigid"],
			],
		]]],
	]));
	file_put_contents("$dpBase/worldgen/structure/pillager_outpost.json", json_encode([
		"type" => "minecraft:jigsaw",
		"start_pool" => "minecraft:pillager_outpost/base_plates",
		"size" => 7,
		"max_distance_from_center" => 80,
		"start_height" => ["absolute" => 0],
		"project_start_to_heightmap" => "WORLD_SURFACE_WG",
		"terrain_adaptation" => "beard_thin",
	]));
	$opLib = new \Newlandpe\CubiomesGenerator\structure\template\StructureLibrary("$dpBase/structure", $tmpDp);
	$opPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\PillagerOutpostBuilder($opLib, $owNative, 913997947))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("pillager_outpost", 0, 0, []),
		new \pocketmine\utils\Random(1)
	);
	$stoneId = VanillaBlocks::STONE()->getStateId();
	$mossyCobbleId = VanillaBlocks::MOSSY_COBBLESTONE()->getStateId();
	$opHasStone = $opHasMossy = false;
	if($opPieces !== []){
		foreach($opPieces[0]->template->blocks as $bid){
			if($bid === $stoneId) $opHasStone = true;
			if($bid === $mossyCobbleId) $opHasMossy = true;
		}
	}
	check(count($opPieces) === 1 && $opHasStone && $opHasMossy,
		"PillagerOutpostBuilder assembles via datapack Jigsaw, skips all-air base_plate, and applies list_pool_element overlay");

	// 4. StructureDefinition::fromArray() parses jigsaw and below_top height ranges
	$acDef = \Newlandpe\CubiomesGenerator\structure\datapack\StructureDefinition::fromArray("minecraft:ancient_city", [
		"type" => "minecraft:jigsaw",
		"start_pool" => "minecraft:ancient_city/city_center",
		"start_jigsaw_name" => "minecraft:city_anchor",
		"size" => 7,
		"max_distance_from_center" => 116,
		"start_height" => ["absolute" => -27],
		"terrain_adaptation" => "beard_box",
	]);
	$nfDef = \Newlandpe\CubiomesGenerator\structure\datapack\StructureDefinition::fromArray("nether_fossil", [
		"type" => "minecraft:nether_fossil",
		"height" => ["type" => "minecraft:uniform", "min_inclusive" => ["absolute" => 32], "max_inclusive" => ["below_top" => 2]],
		"terrain_adaptation" => "beard_thin",
	]);
	$nfY = $nfDef->resolveHeight(new \pocketmine\utils\Random(1), 128);
	check(
		$acDef->type === "jigsaw"
		&& $acDef->startPool === "ancient_city/city_center"
		&& $acDef->startJigsawName === "city_anchor"
		&& $acDef->size === 7
		&& $acDef->maxDistanceFromCenter === 116
		&& $acDef->startHeightMin === -27
		&& $acDef->terrainAdaptation === "beard_box"
		&& $nfDef->startHeightMaxBelowTop
		&& $nfY >= 32 && $nfY <= 126,
		"StructureDefinition parses jigsaw and uniform below_top height ranges"
	);

	// 5. StructureTemplate::overlayNonAir() and isAllAir()
	$airOnly = new StructureTemplate(2, 1, 1, [0 => Block::EMPTY_STATE_ID, 1 => Block::EMPTY_STATE_ID]);
	$ovBase = new StructureTemplate(2, 1, 1, [0 => $stoneId, 1 => $dirtId]);
	$ovTop = new StructureTemplate(2, 1, 1, [0 => Block::EMPTY_STATE_ID, 1 => $mossyCobbleId]);
	$ovMerged = $ovBase->overlayNonAir($ovTop);
	check(
		$airOnly->isAllAir()
		&& !$ovBase->isAllAir()
		&& ($ovMerged->blocks[0] ?? null) === $stoneId
		&& ($ovMerged->blocks[1] ?? null) === $mossyCobbleId,
		"StructureTemplate overlayNonAir preserves base under air and isAllAir detects empty plates"
	);

	// 6. RuinedPortalBuilder::applyPortalSetup() blackstone replacement
	$portalIn = new StructureTemplate(2, 1, 1, [
		0 => VanillaBlocks::STONE_BRICKS()->getStateId(),
		1 => VanillaBlocks::STONE_BRICK_STAIRS()->setFacing(\pocketmine\math\Facing::EAST)->getStateId(),
	]);
	$portalBs = \Newlandpe\CubiomesGenerator\structure\builder\RuinedPortalBuilder::applyPortalSetup(
		$portalIn,
		["replace_with_blackstone" => true, "mossiness" => 0.0],
		new \pocketmine\utils\Random(1)
	);
	$bsBlock0 = $portalBs->blocks[0] ?? null;
	$bsBlock1 = $reg->fromStateId($portalBs->blocks[1] ?? Block::EMPTY_STATE_ID);
	check(
		$bsBlock0 === VanillaBlocks::POLISHED_BLACKSTONE_BRICKS()->getStateId()
		&& $bsBlock1->getTypeId() === VanillaBlocks::POLISHED_BLACKSTONE_BRICK_STAIRS()->getTypeId()
		&& $bsBlock1 instanceof \pocketmine\block\Stair
		&& $bsBlock1->getFacing() === \pocketmine\math\Facing::EAST,
		"RuinedPortalBuilder::applyPortalSetup converts stone bricks/stairs to blackstone preserving facing"
	);

	// 7. FossilBuilder applies fossil_rot + fossil_diamonds / fossil_coal processors
	file_put_contents("$dpBase/worldgen/processor_list/fossil_rot.json", json_encode([
		"processors" => [["processor_type" => "minecraft:block_rot", "integrity" => 1.0]],
	]));
	file_put_contents("$dpBase/worldgen/processor_list/fossil_coal.json", json_encode([
		"processors" => [["processor_type" => "minecraft:block_rot", "integrity" => 1.0]],
	]));
	file_put_contents("$dpBase/worldgen/processor_list/fossil_diamonds.json", json_encode([
		"processors" => [
			["processor_type" => "minecraft:block_rot", "integrity" => 1.0],
			["processor_type" => "minecraft:rule", "rules" => [[
				"input_predicate" => ["predicate_type" => "minecraft:block_match", "block" => "minecraft:coal_ore"],
				"location_predicate" => ["predicate_type" => "minecraft:always_true"],
				"output_state" => ["Name" => "minecraft:deepslate_diamond_ore"],
			]]],
		],
	]));
	foreach(["skull", "spine"] as $fk){
		for($fn = 1; $fn <= 4; ++$fn){
			file_put_contents("$dpBase/structure/fossil/{$fk}_$fn.nbt", $mkSingleNbt("minecraft:bone_block", 2, 1, 1, 0, 0, 0));
			file_put_contents("$dpBase/structure/fossil/{$fk}_{$fn}_coal.nbt", $mkSingleNbt("minecraft:coal_ore", 2, 1, 1, 1, 0, 0));
		}
	}
	$fsLib = new \Newlandpe\CubiomesGenerator\structure\template\StructureLibrary("$dpBase/structure", $tmpDp);
	$deepFossil = (new \Newlandpe\CubiomesGenerator\structure\builder\FossilBuilder($fsLib, $owNative, 913997947, true))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("deep_fossil", 0, 0, []),
		new \pocketmine\utils\Random(1)
	);
	$shallowFossil = (new \Newlandpe\CubiomesGenerator\structure\builder\FossilBuilder($fsLib, $owNative, 913997947, false))->build(
		new \Newlandpe\CubiomesGenerator\structure\StructureRequest("fossil", 0, 0, []),
		new \pocketmine\utils\Random(1)
	);
	$boneId = VanillaBlocks::BONE_BLOCK()->getStateId();
	$diamondOreId = VanillaBlocks::DEEPSLATE_DIAMOND_ORE()->getStateId();
	$coalOreId = VanillaBlocks::COAL_ORE()->getStateId();
	$deepOk = $deepFossil !== []
		&& in_array($boneId, $deepFossil[0]->template->blocks, true)
		&& in_array($diamondOreId, $deepFossil[0]->template->blocks, true);
	$shallowOk = $shallowFossil !== []
		&& in_array($boneId, $shallowFossil[0]->template->blocks, true)
		&& in_array($coalOreId, $shallowFossil[0]->template->blocks, true);
	check($deepOk && $shallowOk, "FossilBuilder applies fossil_rot and fossil_diamonds/fossil_coal overlays");
}finally{
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpDp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach($it as $f){
		$f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
	}
	@rmdir($tmpDp);
}

// PlacedPiece::CARVE_CAVERN (beard_box) test
$cavChunk = new \pocketmine\world\format\Chunk([], false);
$dsId = VanillaBlocks::DEEPSLATE()->getStateId();
$bedrockId = VanillaBlocks::BEDROCK()->getStateId();
$polishId = VanillaBlocks::POLISHED_DEEPSLATE()->getStateId();
for($cx = 0; $cx < 16; ++$cx){
	for($cz = 0; $cz < 16; ++$cz){
		for($cy = -64; $cy <= -60; ++$cy){
			$cavChunk->setBlockStateId($cx, $cy, $cz, $bedrockId);
		}
		for($cy = -59; $cy <= 20; ++$cy){
			$cavChunk->setBlockStateId($cx, $cy, $cz, $dsId);
		}
	}
}
// Carve a small pocket underneath (y = -55..-52) to verify FOUNDATION fills deepslate below floor
$cavChunk->setBlockStateId(6, -52, 6, Block::EMPTY_STATE_ID);
$cavChunk->setBlockStateId(6, -53, 6, Block::EMPTY_STATE_ID);
$cavTpl = new StructureTemplate(5, 6, 5, [
	(2 * 6 + 0) * 5 + 2 => $polishId, // solid floor at (6, -51, 6)
	(2 * 6 + 1) * 5 + 2 => $polishId, // pillar at (6, -50, 6)
]);
$cavPlacer = new StructurePlacer($owNative);
$cavPlacer->place($cavChunk, 0, 0, [
	new PlacedPiece($cavTpl, 4, -51, 4, PlacedPiece::CARVE_CAVERN | PlacedPiece::FOUNDATION, $dsId),
]);
$cavAir = 0;
for($cx = 4; $cx <= 8; ++$cx){
	for($cz = 4; $cz <= 8; ++$cz){
		for($cy = -51; $cy <= -46; ++$cy){
			if($cavChunk->getBlockStateId($cx, $cy, $cz) === Block::EMPTY_STATE_ID){
				++$cavAir;
			}
		}
	}
}
$bedrockIntact = $cavChunk->getBlockStateId(6, -64, 6) === $bedrockId && $cavChunk->getBlockStateId(6, -60, 6) === $bedrockId;
$floorPreserved = $cavChunk->getBlockStateId(6, -51, 6) === $polishId && $cavChunk->getBlockStateId(6, -50, 6) === $polishId;
$foundationFilled = $cavChunk->getBlockStateId(6, -52, 6) === $dsId && $cavChunk->getBlockStateId(6, -53, 6) === $dsId;
check($cavAir > 100 && $bedrockIntact && $floorPreserved && $foundationFilled,
	"PlacedPiece::CARVE_CAVERN carves cavern (air=$cavAir), keeps solid pieces, fills foundation, and protects bedrock");

// PlacedPiece::BEARD_THIN (interior clearing, sloped bevel, tapered grassy mound, cliff cap)
$btDirtId = VanillaBlocks::DIRT()->getStateId();
$btGrassId = VanillaBlocks::GRASS()->getStateId();
$btStoneId = VanillaBlocks::STONE()->getStateId();
$btSlabId = VanillaBlocks::SANDSTONE()->getStateId();
$btTpl = new StructureTemplate(4, 4, 4, [
	(0 * 4 + 0) * 4 + 0 => $btSlabId,
	(1 * 4 + 0) * 4 + 0 => $btSlabId,
	(2 * 4 + 0) * 4 + 0 => $btSlabId,
	(3 * 4 + 0) * 4 + 0 => $btSlabId,
	(0 * 4 + 0) * 4 + 1 => $btSlabId,
	(1 * 4 + 0) * 4 + 1 => $btSlabId,
	(2 * 4 + 0) * 4 + 1 => $btSlabId,
	(3 * 4 + 0) * 4 + 1 => $btSlabId,
	(0 * 4 + 0) * 4 + 2 => $btSlabId,
	(1 * 4 + 0) * 4 + 2 => $btSlabId,
	(2 * 4 + 0) * 4 + 2 => $btSlabId,
	(3 * 4 + 0) * 4 + 2 => $btSlabId,
	(0 * 4 + 0) * 4 + 3 => $btSlabId,
	(1 * 4 + 0) * 4 + 3 => $btSlabId,
	(2 * 4 + 0) * 4 + 3 => $btSlabId,
	(3 * 4 + 0) * 4 + 3 => $btSlabId,
]);
// Find a column in seed 913997947 where surface height is tall (cliff test)
$btNative = new \Cubiomes\WorldGenerator(913997947, blockMap(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
$btCliffX = -3268;
$btCliffZ = 5583; // surface ~98
$btPieceY = 71; // piece y=71..74, top=75, surface=98 > top+14=89 -> tall cliff!
$btChunkX = $btCliffX >> 4;
$btChunkZ = $btCliffZ >> 4;
$btChunk = $makeEmptyChunk();
for($bx = 0; $bx < 16; ++$bx){
	for($bz = 0; $bz < 16; ++$bz){
		for($by = 64; $by <= 100; ++$by){
			$btChunk->setBlockStateId($bx, $by, $bz, $btStoneId);
		}
	}
}
$btPlacer = new StructurePlacer($btNative);
$btPiece = new PlacedPiece($btTpl, $btCliffX - 2, $btPieceY, $btCliffZ - 2, PlacedPiece::BEARD_THIN | PlacedPiece::FOUNDATION, $btDirtId);
$btPlacer->place($btChunk, $btChunkX, $btChunkZ, [$btPiece]);
$lx = $btCliffX & 15;
$lz = $btCliffZ & 15;
$btInteriorClear = $btChunk->getBlockStateId($lx, $btPieceY + 1, $lz) === Block::EMPTY_STATE_ID
	&& $btChunk->getBlockStateId($lx, $btPieceY + 2, $lz) === Block::EMPTY_STATE_ID
	&& $btChunk->getBlockStateId($lx, $btPieceY + 3, $lz) === Block::EMPTY_STATE_ID;
$btFloorPlaced = $btChunk->getBlockStateId($lx, $btPieceY, $lz) === $btSlabId;
$btCliffPreserved = $btChunk->getBlockStateId($lx, $btPieceY + 4 + 8, $lz) === $btStoneId
	&& $btChunk->getBlockStateId($lx, 95, $lz) === $btStoneId;

// Mound test on empty air below piece
$btMoundChunk = $makeEmptyChunk();
$btMoundPiece = new PlacedPiece($btTpl, 6, 70, 6, PlacedPiece::BEARD_THIN | PlacedPiece::FOUNDATION, $btDirtId);
$btPlacer->place($btMoundChunk, 0, 0, [$btMoundPiece]);
$btMoundGrass = $btMoundChunk->getBlockStateId(5, 69, 7) === $btGrassId
	&& $btMoundChunk->getBlockStateId(4, 68, 7) === $btGrassId
	&& $btMoundChunk->getBlockStateId(5, 68, 7) === $btDirtId;
check($btInteriorClear && $btFloorPlaced && $btCliffPreserved && $btMoundGrass,
	"PlacedPiece::BEARD_THIN clears interior=$btInteriorClear, places floor=$btFloorPlaced, preserves tall cliff=$btCliffPreserved, tapers grassy mound=$btMoundGrass");

$directory = $argv[1] ?? __DIR__ . "/../structures";
if(!is_dir($directory)){
	echo "\n(no templates in $directory: skipping the tests which need them)\n";
	finish();
}

echo "-- Every overworld template\n";
$count = $failed = 0;
$unknown = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
	$path = $file->getPathname();
	$relative = substr($path, strlen($directory) + 1);
	if(!preg_match('/\.nbt$/', $relative) || preg_match('~^(bastion|end_city|nether_fossils)/~', $relative)){
		continue;
	}
	++$count;
	try{
		TemplateLoader::load($path);
	}catch(TemplateException $e){
		++$failed;
		echo "       {$e->getMessage()}\n";
		continue;
	}
	if(str_ends_with($relative, ".nbt")){
		$data = file_get_contents($path);
		$data = str_starts_with($data, "\x1f\x8b") ? zlib_decode($data) : $data;
		$root = (new BigEndianNbtSerializer())->read($data)->mustGetCompoundTag();
		$list = $root->getListTag("palette") ?? $root->getListTag("palettes")->first();
		foreach($list as $entry){
			$name = $entry->getString("Name");
			//these are deliberately left untouched in the world
			if(!in_array($name, ["minecraft:jigsaw", "minecraft:structure_void", "minecraft:moving_piston"], true)
				&& JavaBlockTranslator::translate($name, []) === null){
				$unknown[$name] = true;
			}
		}
	}
}
check($count > 500 && $failed === 0, "$count templates parsed, $failed failures");
check($unknown === [], "every block translates" . ($unknown === [] ? "" : ": " . implode(" ", array_keys($unknown))));

check(JavaBlockTranslator::translate("minecraft:planks", ["variant" => "birch"])->getTypeId() === VanillaBlocks::BIRCH_PLANKS()->getTypeId()
	&& JavaBlockTranslator::translate("minecraft:stripped_oak_log", ["axis" => "x"])->isStripped(), "legacy and stripped names");

echo "-- Mirroring\n";
$stair = VanillaBlocks::OAK_STAIRS()->setFacing(Facing::EAST)->setShape(pocketmine\block\utils\StairShape::INNER_LEFT);
$flipped = BlockRotator::mirror($stair, true);
check($flipped->getFacing() === Facing::WEST && $flipped->getShape() === pocketmine\block\utils\StairShape::INNER_RIGHT,
	"stairs turn round and swap sides");
check(BlockRotator::mirror($stair, false)->getFacing() === Facing::EAST, "the other mirror keeps east");
check(BlockRotator::mirror(VanillaBlocks::OAK_DOOR(), true)->isHingeRight(), "door hinges swap");

echo "-- Planning\n";
StructureLibrary::setDirectory($directory);
$generator = new CubiomesWorldGenerator(12345, "");
$library = StructureLibrary::get();
$native = new Cubiomes\WorldGenerator(12345, blockMap());
$planner = new Newlandpe\CubiomesGenerator\structure\StructurePlanner($library, $native, 12345);
$found = [];
for($cx = -200; $cx <= 200; $cx += 5){
	for($cz = -200; $cz <= 200; $cz += 5){
		foreach($native->getStructuresForChunk($cx, $cz) as $s){
			$found[$s["type"]]["{$s["x"]}:{$s["z"]}"] = $s;
		}
	}
}
foreach(["village", "pillager_outpost", "igloo", "shipwreck", "ocean_ruin", "ruined_portal", "ancient_city", "trail_ruins"] as $type){
	$sizes = [];
	$ms = 0;
	$reach = 0;
	$portalCleared = 0;
	foreach(array_slice($found[$type] ?? [], 0, 8) as $s){
		$start = hrtime(true);
		$pieces = $planner->plan($s);
		$ms += (hrtime(true) - $start) / 1e6;
		$sizes[] = count($pieces);
		foreach($pieces as $p){
			if($type === "ruined_portal" && ($p->flags & PlacedPiece::CLEAR) !== 0){
				++$portalCleared;
			}
			$reach = max($reach, abs($p->x - $s["x"] - 8), abs($p->x + $p->template->sizeX - $s["x"] - 8),
				abs($p->z - $s["z"] - 8), abs($p->z + $p->template->sizeZ - $s["z"] - 8));
		}
	}
	$limit = ["village" => 96, "pillager_outpost" => 48, "igloo" => 32, "shipwreck" => 48, "ocean_ruin" => 48,
		"ruined_portal" => 32, "ancient_city" => 128, "trail_ruins" => 80][$type];
	check($sizes !== [] && max($sizes) > 0 && $reach <= $limit,
		sprintf("%-16s pieces %s, reach %d <= %d, %.0f ms", $type, implode(",", $sizes), $reach, $limit, $ms));
	if($type === "ruined_portal"){
		check($portalCleared === 0, "ruined_portal pieces never set PlacedPiece::CLEAR");
	}
}
//mansions are rare: look further
$mansions = [];
for($cx = -1200; $cx <= 1200 && count($mansions) < 4; $cx += 10){
	for($cz = -1200; $cz <= 1200 && count($mansions) < 4; $cz += 10){
		foreach($native->getStructuresForChunk($cx, $cz) as $s){
			if($s["type"] === "mansion" && $planner->plan($s) !== []){
				$mansions["{$s["x"]}:{$s["z"]}"] = $s;
			}
		}
	}
}
$sizes = [];
$reach = $chests = 0;
foreach($mansions as $s){
	$pieces = $planner->plan($s);
	$sizes[] = count($pieces);
	foreach($pieces as $p){
		$chests += count(array_filter($p->template->tileBlocks, static fn($b) => $b instanceof pocketmine\block\Chest));
		$reach = max($reach, abs($p->x - $s["x"] - 8), abs($p->x + $p->template->sizeX - $s["x"] - 8),
			abs($p->z - $s["z"] - 8), abs($p->z + $p->template->sizeZ - $s["z"] - 8));
	}
}
check($sizes !== [] && min($sizes) > 100 && $reach <= 96,
	sprintf("%-16s pieces %s, reach %d <= 96", "mansion", implode(",", $sizes), $reach));
check($chests > 0, "mansion rooms have chests");

//the floor has no gaps, whichever way the mansion is turned
$holes = 0;
for($layout = 0; $layout < 200; ++$layout){
	$floor = [];
	foreach(Newlandpe\CubiomesGenerator\structure\builder\mansion\MansionLayout::generate(new pocketmine\utils\Random($layout), $layout & 3) as [$name, $px, $py, $pz, $turns, $mirror]){
		$t = $library->template("woodland_mansion/$name");
		[$fx, $fz] = [$t->sizeX - 1, $t->sizeZ - 1];
		if($mirror !== null){
			$t = $t->mirrored($mirror);
			$mirror ? $fx = -$fx : $fz = -$fz;
		}
		[$fx, $fz] = match($turns){ 0 => [$fx, $fz], 1 => [-$fz, $fx], 2 => [-$fx, -$fz], default => [$fz, -$fx] };
		$t = $t->rotated($turns);
		foreach($t->blocks as $index => $id){
			[$x, $y, $z] = $t->position($index);
			if($py + $y === 0){
				$floor[$px + min(0, $fx) + $x][$pz + min(0, $fz) + $z] = true;
			}
		}
	}
	foreach($floor as $x => $column){
		foreach($column as $z => $_){
			$holes += !isset($column[$z + 1]) && isset($column[$z + 2]) ? 1 : 0;
			$holes += !isset($floor[$x + 1][$z]) && isset($floor[$x + 2][$z]) ? 1 : 0;
		}
	}
}
check($holes === 0, "no one-block gaps in mansion floors ($holes)");

$features = [];
for($cx = -3000; $cx <= 3000 && count($features) < 3; $cx += 3){
	for($cz = -3000; $cz <= 3000 && count($features) < 3; $cz += 3){
		foreach(Newlandpe\CubiomesGenerator\structure\source\Features::near($native, 12345, $cx, $cz) as $s){
			if(!isset($features[$s["type"]]) && $planner->plan($s) !== []){
				$features[$s["type"]] = $s;
			}
		}
	}
}
foreach(["fossil", "deep_fossil", "coral"] as $type){
	check(isset($features[$type]), "$type is found" . (isset($features[$type]) ? " at {$features[$type]["x"]} {$features[$type]["z"]}" : ""));
}

$village = array_values($found["village"])[0];
$again = new Newlandpe\CubiomesGenerator\structure\StructurePlanner($library, $native, 12345);
$key = fn(array $pieces) => array_map(fn($p) => [$p->x, $p->y, $p->z, $p->template->sizeX, $p->template->sizeY, $p->flags], $pieces);
check($key($planner->plan($village)) === $key($again->plan($village)), "plans are deterministic");

echo "-- Population\n";
/** @return array<string, string> chunk => hash of all block states after populating in the given order */
function populate(array $coords) : array{
	$generator = new CubiomesWorldGenerator(12345, "");
	$world = new pocketmine\world\SimpleChunkManager(-64, 320);
	foreach($coords as [$x, $z]){
		$generator->generateChunk($world, $x, $z);
	}
	$out = [];
	foreach($coords as [$x, $z]){
		$generator->populateChunk($world, $x, $z);
	}
	foreach($coords as [$x, $z]){
		$data = "";
		foreach($world->getChunk($x, $z)->getSubChunks() as $sub){
			foreach($sub->getBlockLayers() as $layer){
				$data .= implode(",", $layer->getPalette()) . ":" . $layer->getWordArray() . ";";
			}
		}
		$out["$x:$z"] = hash("xxh64", $data);
	}
	ksort($out);
	return $out;
}
$coords = [];
for($x = -3; $x <= 3; ++$x){
	for($z = -3; $z <= 3; ++$z){
		$coords[] = [($village["x"] >> 4) + $x, ($village["z"] >> 4) + $z];
	}
}
if($library->datapack()?->templatePool("village/plains/villagers") !== null){
	$query = Newlandpe\CubiomesGenerator\structure\placement\VillageResidentQuery::class;
	$residents = [];
	foreach($coords as [$cx, $cz]){
		$pieces = $generator->structurePieces($cx, $cz);
		$slots = iterator_to_array($query::inChunk(12345, $cx, $cz, $pieces, $library));
		$repeat = iterator_to_array($query::inChunk(12345, $cx, $cz, [...$pieces, ...$pieces], $library));
		check($slots === $repeat, "stable unique resident markers for $cx $cz");
		foreach($slots as [$x, $y, $z, $style, $profession, $age, $zombie]){
			check(($x >> 4) === $cx && ($z >> 4) === $cz && !isset($residents["$x:$y:$z"]), "resident owned by one chunk");
			$residents["$x:$y:$z"] = true;
		}
	}
	check(count($residents) > 0, "planned village contains " . count($residents) . " residents");
	foreach(["plains", "desert", "savanna", "taiga", "snowy"] as $style){
		$baby = $library->template("village/$style/villagers/baby")?->resident;
		check($baby !== null && $baby[0] === ($style === "snowy" ? "snow" : $style) && $baby[2] < 0 && !$baby[3], "$style baby metadata");
		$zombie = $library->template("village/$style/zombie/villagers/nitwit")?->resident;
		check($zombie !== null && $zombie[1] === "nitwit" && $zombie[3], "$style abandoned village metadata");
	}
}
$forward = populate($coords);
foreach($features as $type => $s){
	$around = [];
	for($x = -1; $x <= 2; ++$x){
		for($z = -1; $z <= 2; ++$z){
			$around[] = [($s["x"] >> 4) + $x, ($s["z"] >> 4) + $z];
		}
	}
	check(populate($around) === populate(array_reverse($around)), "$type does not depend on the chunk order");
}
//plants of a reef must have water in their own block
$reef = $features["coral"];
$world = new pocketmine\world\SimpleChunkManager(-64, 320);
$plants = $dry = 0;
for($x = -1; $x <= 2; ++$x){
	for($z = -1; $z <= 2; ++$z){
		[$cx, $cz] = [($reef["x"] >> 4) + $x, ($reef["z"] >> 4) + $z];
		$generator->generateChunk($world, $cx, $cz);
		$generator->populateChunk($world, $cx, $cz);
		for($bx = 0; $bx < 16; ++$bx){
			for($bz = 0; $bz < 16; ++$bz){
				for($y = 0; $y < 62; ++$y){
					$block = pocketmine\block\RuntimeBlockStateRegistry::getInstance()->fromStateId($world->getChunk($cx, $cz)->getBlockStateId($bx, $y, $bz));
					if($block instanceof pocketmine\block\BaseCoral || $block instanceof pocketmine\block\SeaPickle){
						++$plants;
						$layers = $world->getChunk($cx, $cz)->getSubChunk($y >> 4)->getBlockLayers();
						$dry += isset($layers[1]) && $layers[1]->get($bx, $y & 15, $bz) === VanillaBlocks::WATER()->getStateId() ? 0 : 1;
					}
				}
			}
		}
	}
}
check($plants > 0 && $dry === 0, "$plants reef plants, $dry without water");

check($forward === populate(array_reverse($coords)), "a village is identical whatever order its chunks are populated in");
$generator = new CubiomesWorldGenerator(12345, "");
check($generator->structurePieces($village["x"] >> 4, $village["z"] >> 4) !== [], "the village has pieces in its start chunk");
$mansion = array_values($mansions)[0];
$coords = [];
for($x = -5; $x <= 5; ++$x){
	for($z = -5; $z <= 5; ++$z){
		$coords[] = [($mansion["x"] >> 4) + $x, ($mansion["z"] >> 4) + $z];
	}
}
check(populate($coords) === populate(array_reverse($coords)), "a mansion is identical whatever order its chunks are populated in");

if($cfDir !== null){
	echo "-- Tree clearance around surface structures\n";
	TreeLibrary::setDirectory($cfDir);
	VegetationLibrary::setDirectory($cfDir);
	$scGen = new CubiomesWorldGenerator(913997947, "");
	$scanFloatingLeaves = static function(int $cx0, int $cz0, int $r) use ($scGen) : int{
		$w = new pocketmine\world\SimpleChunkManager(-64, 320);
		for($cx = $cx0 - $r; $cx <= $cx0 + $r; ++$cx){
			for($cz = $cz0 - $r; $cz <= $cz0 + $r; ++$cz){
				$scGen->generateChunk($w, $cx, $cz);
			}
		}
		for($cx = $cx0 - $r; $cx <= $cx0 + $r; ++$cx){
			for($cz = $cz0 - $r; $cz <= $cz0 + $r; ++$cz){
				$scGen->populateChunk($w, $cx, $cz);
			}
		}
		$minX = ($cx0 - $r + 1) << 4;
		$maxX = (($cx0 + $r - 1) << 4) + 15;
		$minZ = ($cz0 - $r + 1) << 4;
		$maxZ = (($cz0 + $r - 1) << 4) + 15;
		$bMinX = ($cx0 - $r) << 4;
		$bMaxX = (($cx0 + $r) << 4) + 15;
		$bMinZ = ($cz0 - $r) << 4;
		$bMaxZ = (($cz0 + $r) << 4) + 15;
		$visited = [];
		$floating = 0;
		for($x = $minX; $x <= $maxX; ++$x){
			for($z = $minZ; $z <= $maxZ; ++$z){
				for($y = 55; $y <= 200; ++$y){
					$k = "$x:$y:$z";
					if(isset($visited[$k]) || !($w->getBlockAt($x, $y, $z) instanceof pocketmine\block\Leaves)){
						continue;
					}
					$q = [[$x, $y, $z]];
					$visited[$k] = true;
					$head = 0;
					$hasLog = $border = false;
					while($head < count($q)){
						[$px, $py, $pz] = $q[$head++];
						if($px <= $bMinX || $px >= $bMaxX || $pz <= $bMinZ || $pz >= $bMaxZ){
							$border = true;
						}
						foreach([[1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, 1], [0, 0, -1]] as [$dx, $dy, $dz]){
							$nx = $px + $dx;
							$ny = $py + $dy;
							$nz = $pz + $dz;
							if($nx < $bMinX || $nx > $bMaxX || $nz < $bMinZ || $nz > $bMaxZ || $ny < 50 || $ny > 220){
								continue;
							}
							$nb = $w->getBlockAt($nx, $ny, $nz);
							if($nb instanceof pocketmine\block\Wood){
								$hasLog = true;
							}elseif($nb instanceof pocketmine\block\Leaves && !isset($visited["$nx:$ny:$nz"])){
								$visited["$nx:$ny:$nz"] = true;
								$q[] = [$nx, $ny, $nz];
							}
						}
					}
					if(!$hasLog && !$border && count($q) >= 4){
						++$floating;
					}
				}
			}
		}
		return $floating;
	};
	$opFloat = $scanFloatingLeaves(-944 >> 4, -432 >> 4, 3);
	check($opFloat === 0, "pillager_outpost (-944,-432) has 0 floating leaf clusters ($opFloat)");
	$mnFloat = $scanFloatingLeaves(416 >> 4, 6832 >> 4, 5);
	check($mnFloat === 0, "mansion (416,6832) has 0 floating leaf clusters ($mnFloat)");

	$runPair = static function(array $pair) use ($scGen) : array{
		$w = new pocketmine\world\SimpleChunkManager(-64, 320);
		foreach($pair as [$cx, $cz]){
			$scGen->generateChunk($w, $cx, $cz);
			$scGen->populateChunk($w, $cx, $cz);
		}
		$out = [];
		foreach($pair as [$cx, $cz]){
			$c = $w->getChunk($cx, $cz);
			$buf = "";
			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					for($y = 60; $y <= 180; ++$y){
						$buf .= $c->getBlockStateId($x, $y, $z) . ",";
					}
				}
			}
			$out["$cx:$cz"] = hash("xxh64", $buf);
		}
		ksort($out);
		return $out;
	};
	$pair = [[-58, -26], [-57, -26]];
	check($runPair($pair) === $runPair(array_reverse($pair)), "pillager_outpost clearance border chunks are order-independent");

	TreeLibrary::setDirectory(null);
	VegetationLibrary::setDirectory(null);
}

$dpLootDir = StructureLibrary::get()?->datapack()?->lootTableDirectory();
if($dpLootDir !== null && is_dir("$dpLootDir/chests")){
	echo "-- Java 1.21 datapack chest loot tables\n";
	$lootFiles = array_merge(glob("$dpLootDir/chests/*.json") ?: [], glob("$dpLootDir/chests/*/*.json") ?: []);
	$lootOk = 0;
	$lootBad = [];
	foreach($lootFiles as $lf){
		$rel = substr($lf, strlen($dpLootDir) + 1, -5);
		$got = [];
		for($s = 1; $s <= 10; ++$s){
			$got = LootPopulator::generateItems($rel, $s * 7919);
			if($got !== []){
				break;
			}
		}
		if($got !== []){
			++$lootOk;
		}else{
			$lootBad[] = $rel;
		}
	}
	check($lootBad === [] && $lootOk === count($lootFiles),
		"Java chest loot tables rolled $lootOk/" . count($lootFiles) . ($lootBad !== [] ? " (empty: " . implode(",", $lootBad) . ")" : ""));

	foreach([
		"chests/desert_pyramid",
		"chests/buried_treasure",
		"chests/end_city_treasure",
		"chests/nether_bridge",
		"chests/village/village_weaponsmith",
		"chests/ancient_city",
		"chests/woodland_mansion",
		"chests/bastion_treasure",
		"chests/trial_chambers/reward_common",
		"chests/trial_chambers/supply",
	] as $reqTable){
		$reqItems = LootPopulator::generateItems($reqTable, 42);
		check($reqItems !== [] && $reqItems[0] instanceof pocketmine\item\Item, "$reqTable produces items via datapack");
	}
	$detA = array_map(static fn(pocketmine\item\Item $i) : array => [$i->getTypeId(), $i->getCount()], LootPopulator::generateItems("chests/desert_pyramid", 123456789));
	$detB = array_map(static fn(pocketmine\item\Item $i) : array => [$i->getTypeId(), $i->getCount()], LootPopulator::generateItems("chests/desert_pyramid", 123456789));
	check($detA !== [] && $detA === $detB, "datapack loot generation is deterministic");

	$mansionRoom = StructureLibrary::get()?->template("woodland_mansion/1x1_a4");
	check($mansionRoom !== null && in_array("chests/woodland_mansion", $mansionRoom->lootTables, true),
		"woodland_mansion/1x1_a4 chest carries chests/woodland_mansion loot table");
}

if(StructureLibrary::get() !== null){
	echo "-- Village sibling building collision (seed 913997947 at 4096, 5712)\n";
	$vNative = new \Cubiomes\WorldGenerator(913997947, \Newlandpe\CubiomesGenerator\generator\BlockStateMap::create(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
	$vPlanner = new StructurePlanner(StructureLibrary::get(), $vNative, 913997947);
	$vPieces = $vPlanner->plan(["type" => "village", "x" => 4096, "z" => 5712]);
	check(count($vPieces) > 0, "village at (4096, 5712) produces pieces");
	$vOverlaps = [];
	$vCount = count($vPieces);
	for($i = 0; $i < $vCount; ++$i){
		$a = $vPieces[$i];
		if(($a->flags & PlacedPiece::TERRAIN) !== 0 || min($a->template->sizeX, $a->template->sizeZ) < 5){
			continue;
		}
		$ta = $a->template;
		for($j = $i + 1; $j < $vCount; ++$j){
			$b = $vPieces[$j];
			if(($b->flags & PlacedPiece::TERRAIN) !== 0 || min($b->template->sizeX, $b->template->sizeZ) < 5){
				continue;
			}
			$tb = $b->template;
			if($a->x < $b->x + $tb->sizeX && $a->x + $ta->sizeX > $b->x
				&& $a->z < $b->z + $tb->sizeZ && $a->z + $ta->sizeZ > $b->z){
				$vOverlaps[] = "#$i ({$a->x}..".($a->x + $ta->sizeX - 1).",{$a->z}..".($a->z + $ta->sizeZ - 1).") <-> #$j ({$b->x}..".($b->x + $tb->sizeX - 1).",{$b->z}..".($b->z + $tb->sizeZ - 1).")";
			}
		}
	}
	check($vOverlaps === [], "village at (4096, 5712) has no overlapping rigid buildings" . ($vOverlaps !== [] ? " (" . implode("; ", $vOverlaps) . ")" : ""));
}

echo "-- Structure stair facings & directional block rotations\n";
$rotReg = RuntimeBlockStateRegistry::getInstance();

// BlockRotator: GlowLichen (MultiAnyFacing inherited via SimpleMultiAnyFacing)
$lichen = VanillaBlocks::GLOW_LICHEN()->setFaces([Facing::NORTH]);
$lichenRot = BlockRotator::rotate($lichen, 1);
check($lichenRot instanceof \pocketmine\block\utils\MultiAnyFacing && array_values($lichenRot->getFaces()) === [Facing::EAST],
	"GlowLichen rotates clockwise");
$lichenMir = BlockRotator::mirror($lichen, false);
check($lichenMir instanceof \pocketmine\block\utils\MultiAnyFacing && array_values($lichenMir->getFaces()) === [Facing::SOUTH],
	"GlowLichen mirrors across Z axis");

// BlockRotator: MobHead floor vs wall
$floorSkull = VanillaBlocks::MOB_HEAD()->setFacing(Facing::UP)->setRotation(4);
$floorSkullRot = BlockRotator::rotate($floorSkull, 1);
check($floorSkullRot instanceof \pocketmine\block\MobHead && $floorSkullRot->getFacing() === Facing::UP && $floorSkullRot->getRotation() === 8,
	"floor MobHead rotates rotation by 4");
$floorSkullMir = BlockRotator::mirror($floorSkull, true);
check($floorSkullMir instanceof \pocketmine\block\MobHead && $floorSkullMir->getFacing() === Facing::UP && $floorSkullMir->getRotation() === 12,
	"floor MobHead mirrors rotation across X axis");
$wallSkull = VanillaBlocks::MOB_HEAD()->setFacing(Facing::EAST)->setRotation(4);
$wallSkullRot = BlockRotator::rotate($wallSkull, 1);
check($wallSkullRot instanceof \pocketmine\block\MobHead && $wallSkullRot->getFacing() === Facing::SOUTH && $wallSkullRot->getRotation() === 4,
	"wall MobHead rotates facing without altering rotation");

// BlockStateApplier: single_wall bell and cocoa facing inversion
$wallBell = JavaBlockTranslator::translate("minecraft:bell", ["attachment" => "single_wall", "facing" => "east"]);
check($wallBell instanceof \pocketmine\block\Bell && $wallBell->getFacing() === Facing::WEST,
	"single_wall bell facing east maps to PocketMine WEST");
$cocoaPod = JavaBlockTranslator::translate("minecraft:cocoa", ["facing" => "north", "age" => "1"]);
check($cocoaPod instanceof \pocketmine\block\CocoaBlock && $cocoaPod->getFacing() === Facing::SOUTH,
	"cocoa facing north maps to PocketMine SOUTH");

// JungleTempleBuilder stair directions
$jtNative = new \Cubiomes\WorldGenerator(913997947, \Newlandpe\CubiomesGenerator\generator\BlockStateMap::create(), \Cubiomes\MC_1_21, \Cubiomes\DIM_OVERWORLD);
$jtBuilder = new \Newlandpe\CubiomesGenerator\structure\builder\JungleTempleBuilder($jtNative);
$jtLoc = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($jtNative, 913997947, \Cubiomes\DIM_OVERWORLD, "jungle_temple", 0, 0, 12800);
$jtPieces = $jtLoc !== null
	? $jtBuilder->build(new \Newlandpe\CubiomesGenerator\structure\StructureRequest("jungle_temple", $jtLoc->x, $jtLoc->z), new \pocketmine\utils\Random(123))
	: [];
check($jtPieces !== [], "found a JungleTemple to verify stair facings");
if($jtPieces !== []){
	$jtTpl = $jtPieces[0]->template;
	$jtStairFacing = static function(int $lx, int $ly, int $lz) use ($jtTpl, $rotReg) : ?int{
		$sid = $jtTpl->blocks[$jtTpl->index($lx, $ly, $lz)] ?? null;
		$blk = $sid !== null ? $rotReg->fromStateId($sid) : null;
		return $blk instanceof Stair ? $blk->getFacing() : null;
	};
	check($jtStairFacing(5, 4, 0) === Facing::SOUTH && $jtStairFacing(6, 4, 0) === Facing::SOUTH,
		"JungleTemple entrance stairs face SOUTH");
	$tierOk = true;
	for($i = 0; $i < 4; ++$i){
		if($jtStairFacing(9, 5 + $i, 4 + $i) !== Facing::SOUTH || $jtStairFacing(10, 5 + $i, 4 + $i) !== Facing::SOUTH){
			$tierOk = false;
		}
	}
	check($tierOk, "JungleTemple 2nd-tier interior stairs face SOUTH");
	$baseOk = true;
	for($i = 0; $i < 4; ++$i){
		if($jtStairFacing(1 + $i, 4 - $i, 11) !== Facing::WEST){
			$baseOk = false;
		}
	}
	check($baseOk, "JungleTemple basement interior stairs face WEST");
}

// StrongholdBuilder SH_FIVE_CROSSING gallery stairs face toward the upper gallery
$shBuilder = new \Newlandpe\CubiomesGenerator\structure\builder\StrongholdBuilder($jtNative);
$shFound = false;
$shGalleryOk = true;
$shGalleryChecked = 0;
foreach($jtNative->getStrongholds(3) as $shPos){
	$rawSh = $jtNative->getStructurePieces("stronghold", $shPos["x"], $shPos["z"], 160);
	$builtSh = $shBuilder->build(new \Newlandpe\CubiomesGenerator\structure\StructureRequest("stronghold", $shPos["x"], $shPos["z"]), new \pocketmine\utils\Random(42));
	foreach($rawSh as $rp){
		if($rp["type"] !== 7){
			continue;
		}
		$bx0 = min($rp["bb0x"], $rp["bb1x"]);
		$by0 = min($rp["bb0y"], $rp["bb1y"]) - 54;
		$bz0 = min($rp["bb0z"], $rp["bb1z"]);
		foreach($builtSh as $bp){
			if($bp->x !== $bx0 || $bp->y !== $by0 || $bp->z !== $bz0){
				continue;
			}
			$shFound = true;
			$t = $bp->template;
			foreach($t->blocks as $idx => $sid){
				$blk = $rotReg->fromStateId($sid);
				if(!$blk instanceof Stair){
					continue;
				}
				[$lx, $ly, $lz] = $t->position($idx);
				if($ly === 3){
					[$dx, , $dz] = Facing::OFFSET[$blk->getFacing()];
					$nx = $lx + $dx;
					$nz = $lz + $dz;
					$nextSid = ($nx >= 0 && $nx < $t->sizeX && $nz >= 0 && $nz < $t->sizeZ) ? ($t->blocks[$t->index($nx, 4, $nz)] ?? null) : null;
					$nextBlk = $nextSid !== null ? $rotReg->fromStateId($nextSid) : null;
					if(!$nextBlk instanceof Stair){
						$shGalleryOk = false;
					}
					++$shGalleryChecked;
				}elseif($ly === 4){
					[$dx, , $dz] = Facing::OFFSET[$blk->getFacing()];
					$nx = $lx + $dx;
					$nz = $lz + $dz;
					$nextSid = ($nx >= 0 && $nx < $t->sizeX && $nz >= 0 && $nz < $t->sizeZ) ? ($t->blocks[$t->index($nx, 4, $nz)] ?? null) : null;
					$nextBlk = $nextSid !== null ? $rotReg->fromStateId($nextSid) : null;
					if($nextBlk === null || !$nextBlk->isSolid()){
						$shGalleryOk = false;
					}
					++$shGalleryChecked;
				}
			}
			break 2;
		}
	}
	if($shFound){
		break;
	}
}
check($shFound && $shGalleryChecked === 4 && $shGalleryOk,
	"Stronghold SH_FIVE_CROSSING gallery stairs face upward toward gallery (checked=$shGalleryChecked)");

echo "-- Rebuilt procedural builder hull integrity\n";
// MonumentBuilder: zero missing-face holes on lower hull backing and stepped pyramid perimeter
$monTestPieces = (new \Newlandpe\CubiomesGenerator\structure\builder\MonumentBuilder($jtNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("monument", 0, 0, []),
	new \pocketmine\utils\Random(42)
);
check($monTestPieces !== [], "MonumentBuilder produces monument for hull check");
if($monTestPieces !== []){
	$monCanon = null;
	$waterState = VanillaBlocks::WATER()->getStateId();
	foreach([0, 1, 2, 3] as $inv){
		$cand = $monTestPieces[0]->template->rotated($inv);
		if(($cand->blocks[$cand->index(28, 1, 0)] ?? null) === $waterState
			&& ($cand->blocks[$cand->index(28, 1, 57)] ?? null) !== $waterState){
			$monCanon = $cand;
			break;
		}
	}
	check($monCanon !== null, "MonumentBuilder canonical front courtyard found");
	if($monCanon !== null){
		$hullGaps = 0;
		for($ly = 3; $ly <= 8; ++$ly){
			for($lz = 22; $lz <= 55; ++$lz){
				foreach([2, 55] as $lx){
					$sid = $monCanon->blocks[$monCanon->index($lx, $ly, $lz)] ?? null;
					if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
						++$hullGaps;
					}
				}
			}
			for($lx = 2; $lx <= 55; ++$lx){
				$sid = $monCanon->blocks[$monCanon->index($lx, $ly, 55)] ?? null;
				if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
					++$hullGaps;
				}
			}
		}
		check($hullGaps === 0, "MonumentBuilder lower hull backing has 0 holes ($hullGaps)");

		$pyrBounds = [
			9 => [4, 53, 10, 53], 10 => [6, 51, 11, 51], 11 => [8, 49, 12, 49],
			12 => [10, 47, 13, 47], 13 => [12, 45, 14, 45], 14 => [14, 43, 16, 43],
			15 => [16, 41, 18, 41], 16 => [18, 39, 20, 39], 17 => [20, 37, 21, 37],
		];
		$pyrGaps = 0;
		foreach($pyrBounds as $ly => [$x0, $x1, $z0, $z1]){
			for($lx = $x0; $lx <= $x1; ++$lx){
				foreach([$z0, $z1] as $lz){
					$sid = $monCanon->blocks[$monCanon->index($lx, $ly, $lz)] ?? null;
					if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
						++$pyrGaps;
					}
				}
			}
			for($lz = $z0; $lz <= $z1; ++$lz){
				foreach([$x0, $x1] as $lx){
					$sid = $monCanon->blocks[$monCanon->index($lx, $ly, $lz)] ?? null;
					if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
						++$pyrGaps;
					}
				}
			}
		}
		check($pyrGaps === 0, "MonumentBuilder stepped pyramid perimeter (y=9..17) has 0 gaps ($pyrGaps)");
	}
}

// JungleTempleBuilder: solid exterior walls (no vine holes), rooftop stairs, cornice trim, container offsets
if($jtPieces !== []){
	$jtTpl = $jtPieces[0]->template;
	$jtWallHoles = 0;
	for($ly = 5; $ly <= 7; ++$ly){
		for($lx = 0; $lx < 12; ++$lx){
			if($lx !== 5 && $lx !== 6){
				$sid = $jtTpl->blocks[$jtTpl->index($lx, $ly, 0)] ?? null;
				if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
					++$jtWallHoles;
				}
			}
			$sidBack = $jtTpl->blocks[$jtTpl->index($lx, $ly, 14)] ?? null;
			if($sidBack === null || !$rotReg->fromStateId($sidBack)->isSolid()){
				++$jtWallHoles;
			}
		}
		for($lz = 0; $lz < 15; ++$lz){
			foreach([0, 11] as $lx){
				$sid = $jtTpl->blocks[$jtTpl->index($lx, $ly, $lz)] ?? null;
				if($sid === null || !$rotReg->fromStateId($sid)->isSolid()){
					++$jtWallHoles;
				}
			}
		}
	}
	check($jtWallHoles === 0, "JungleTempleBuilder exterior walls have 0 vine holes ($jtWallHoles)");
	$roofStairOk = true;
	for($i = 0; $i < 3; ++$i){
		foreach([3, 4] as $lx){
			$blk = $rotReg->fromStateId($jtTpl->blocks[$jtTpl->index($lx, 9 + $i, 7 + $i)] ?? Block::EMPTY_STATE_ID);
			if(!$blk instanceof Stair || $blk->getFacing() !== Facing::SOUTH){
				$roofStairOk = false;
			}
		}
	}
	check($roofStairOk, "JungleTempleBuilder 2nd-tier to rooftop stairs face SOUTH");
	$corniceOk = true;
	foreach([1, 2, 3, 8, 9, 10] as $lx){
		$blk = $rotReg->fromStateId($jtTpl->blocks[$jtTpl->index($lx, 8, 0)] ?? Block::EMPTY_STATE_ID);
		if(!$blk instanceof Stair || $blk->getFacing() !== Facing::SOUTH){
			$corniceOk = false;
		}
	}
	for($lx = 1; $lx <= 10; ++$lx){
		$blk = $rotReg->fromStateId($jtTpl->blocks[$jtTpl->index($lx, 8, 14)] ?? Block::EMPTY_STATE_ID);
		if(!$blk instanceof Stair || $blk->getFacing() !== Facing::NORTH){
			$corniceOk = false;
		}
	}
	for($lz = 1; $lz <= 13; ++$lz){
		$blkW = $rotReg->fromStateId($jtTpl->blocks[$jtTpl->index(0, 8, $lz)] ?? Block::EMPTY_STATE_ID);
		$blkE = $rotReg->fromStateId($jtTpl->blocks[$jtTpl->index(11, 8, $lz)] ?? Block::EMPTY_STATE_ID);
		if(!$blkW instanceof Stair || $blkW->getFacing() !== Facing::EAST || !$blkE instanceof Stair || $blkE->getFacing() !== Facing::WEST){
			$corniceOk = false;
		}
	}
	check($corniceOk, "JungleTempleBuilder exterior y=8 cornice stairs face outward on all 4 sides");
	$jtTilesOk = isset($jtTpl->tileBlocks[$jtTpl->index(4, 1, 2)])
		&& isset($jtTpl->tileBlocks[$jtTpl->index(10, 1, 4)])
		&& isset($jtTpl->tileBlocks[$jtTpl->index(9, 1, 4)])
		&& isset($jtTpl->tileBlocks[$jtTpl->index(8, 1, 11)]);
	check($jtTilesOk, "JungleTempleBuilder keeps all 4 containers at exact cubiomes offsets");
}

// DesertPyramidBuilder: all 4 underground chests face inward toward (10, 10)
$desertLoc = \Newlandpe\CubiomesGenerator\locate\BiomeLocator::locate($jtNative, \Cubiomes\DIM_OVERWORLD, "desert", 0, 0);
$dpCheckPieces = $desertLoc !== null ? (new \Newlandpe\CubiomesGenerator\structure\builder\DesertPyramidBuilder($jtNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("desert_pyramid", $desertLoc->x, $desertLoc->z, []),
	new \pocketmine\utils\Random(789)
) : [];
$dpChestsInward = $dpCheckPieces !== [] && count($dpCheckPieces[0]->template->tileBlocks) === 4;
if($dpChestsInward){
	$dpTpl = $dpCheckPieces[0]->template;
	foreach($dpTpl->tileBlocks as $idx => $tb){
		[$cx, , $cz] = $dpTpl->position($idx);
		if(!$tb instanceof \pocketmine\block\Chest){
			$dpChestsInward = false;
			break;
		}
		[$fdx, , $fdz] = Facing::OFFSET[$tb->getFacing()];
		$wantX = 10 <=> $cx;
		$wantZ = 10 <=> $cz;
		if($fdx !== $wantX || $fdz !== $wantZ){
			$dpChestsInward = false;
			break;
		}
	}
}
check($dpChestsInward, "DesertPyramidBuilder chests all face inward toward chamber center");

// SwampHutBuilder: vanilla flat single-tier roof (sizeY === 5, max solid y === 4)
$swampHutLoc = \Newlandpe\CubiomesGenerator\locate\StructureLocator::locate($jtNative, 913997947, \Cubiomes\DIM_OVERWORLD, "swamp_hut", 0, 0);
$shCheckPieces = $swampHutLoc !== null ? (new \Newlandpe\CubiomesGenerator\structure\builder\SwampHutBuilder($jtNative))->build(
	new \Newlandpe\CubiomesGenerator\structure\StructureRequest("swamp_hut", $swampHutLoc->x, $swampHutLoc->z, []),
	new \pocketmine\utils\Random(123)
) : [];
$hutFlatRoof = $shCheckPieces !== [] && $shCheckPieces[0]->template->sizeY === 5;
if($hutFlatRoof){
	foreach($shCheckPieces[0]->template->blocks as $idx => $_){
		[, $ly, ] = $shCheckPieces[0]->template->position($idx);
		if($ly >= 5){
			$hutFlatRoof = false;
			break;
		}
	}
}
check($hutFlatRoof, "SwampHutBuilder has vanilla flat single-tier roof (height 5)");

finish();
