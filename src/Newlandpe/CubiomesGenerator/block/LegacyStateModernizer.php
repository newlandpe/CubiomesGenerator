<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\block;

/** Upgrades pre-1.13 block names and properties. */
final class LegacyStateModernizer{

	/**
	 * Some templates (igloo, mansion, shipwreck) still use pre-1.13 names with a
	 * "variant" property.
	 *
	 * @param array<string, string> $p
	 * @return array{string, array<string, string>}
	 */
	public static function modernize(string $name, array $p) : array{
		$variant = $p["variant"] ?? $p["type"] ?? null;
		if(isset($p["color"]) && ($name === "wool" || $name === "carpet")){
			return [($p["color"] === "silver" ? "light_gray" : $p["color"]) . "_$name", []];
		}
		return match($name){
			"piston_head" => [($p["type"] ?? "normal") === "sticky" ? "sticky_piston_head" : "piston_head", $p],
			"stone" => [match($p["variant"] ?? "stone"){
				"smooth_andesite" => "polished_andesite",
				"smooth_granite" => "polished_granite",
				"smooth_diorite" => "polished_diorite",
				default => $p["variant"] ?? "stone",
			}, []],
			"dirt" => [$p["variant"] ?? "dirt", $p],
			"smooth_andesite" => ["polished_andesite", []],
			"planks" => [($variant ?? "oak") . "_planks", $p],
			"log", "log2" => [($variant ?? ($name === "log" ? "oak" : "dark_oak")) . "_log", $p],
			"leaves", "leaves2" => [($variant ?? ($name === "leaves" ? "oak" : "dark_oak")) . "_leaves",
				["persistent" => "true"]],
			"sapling" => [($p["type"] ?? "oak") . "_sapling", []],
			"wooden_slab", "double_wooden_slab" => [($variant ?? "oak") . "_slab",
				["type" => $name === "double_wooden_slab" ? "double" : ($p["half"] ?? "bottom")]],
			"stone_slab", "double_stone_slab" => isset($p["variant"]) || $name === "double_stone_slab" ? [match($p["variant"] ?? ""){
				"cobblestone" => "cobblestone_slab",
				"sandstone" => "sandstone_slab",
				"brick" => "brick_slab",
				"stone_brick" => "stone_brick_slab",
				default => "smooth_stone_slab",
			}, ["type" => $name === "double_stone_slab" ? "double" : ($p["half"] ?? "bottom")]] : [$name, $p],
			"stonebrick" => [match($variant){
				"mossy_stonebrick" => "mossy_stone_bricks",
				"cracked_stonebrick" => "cracked_stone_bricks",
				"chiseled_stonebrick" => "chiseled_stone_bricks",
				default => "stone_bricks",
			}, []],
			"monster_egg" => [match($variant){
				"cobblestone" => "infested_cobblestone",
				"mossy_brick" => "infested_mossy_stone_brick",
				"cracked_brick" => "infested_cracked_stone_brick",
				"chiseled_brick" => "infested_chiseled_stone_brick",
				"stone_brick" => "infested_stone_brick",
				default => "infested_stone",
			}, []],
			"wall_sign" => ["oak_wall_sign", $p],
			"fence" => ["oak_fence", $p],
			"trapdoor" => ["oak_trapdoor", $p],
			"wooden_door" => ["oak_door", $p],
			"web" => ["cobweb", $p],
			"waterlily" => ["lily_pad", $p],
			"melon_block" => ["melon", $p],
			"mob_spawner" => ["spawner", $p],
			default => [$name, $p],
		};
	}
}
