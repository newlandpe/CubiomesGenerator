<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use pocketmine\block\VanillaBlocks;
use pocketmine\utils\Random;
use function abs;
use function array_values;
use function in_array;
use function is_float;
use function is_int;
use function preg_match;
use function str_contains;
use function str_ends_with;

final class OceanRuinBuilder extends TemplateStructureBuilder{

	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$nativePieces = $this->native->getStructurePieces("ocean_ruin", $x, $z);
		if($nativePieces !== []){
			$unique = [];
			foreach($nativePieces as $p){
				$key = "{$p["x"]}:{$p["z"]}";
				if(!isset($unique[$key])){
					$unique[$key] = $p;
				}elseif($p["chests"] !== []){
					$unique[$key]["chests"] = $p["chests"];
				}
			}
			$pieces = [];
			$ox = $x + 8;
			$oz = $z + 8;
			$foundation = VanillaBlocks::DIRT()->getStateId();
			foreach($unique as $entry){
				$template = $this->template($entry["name"]);
				if($template === null){
					$templateName = self::oceanRuinTemplateName($entry["name"]);
					$template = $templateName !== null ? $this->template($templateName) : null;
				}
				if($template === null){
					$warm = str_contains($entry["name"], "warm");
					$big = str_contains($entry["name"], "big");
					$ruins = array_values(array_filter($this->pool("ruin"), static function(string $n) use ($warm, $big) : bool{
						return str_contains($n, "warm") === $warm && str_contains($n, "big") === $big
							&& ($warm || str_ends_with($n, "_brick") || str_contains($n, "brick_"));
					}));
					$template = $this->pick($random, $ruins);
				}
				if($template === null){
					continue;
				}
				$rot = $entry["rotation"] & 3;
				$template = $template->rotated($rot);
				$px = ($rot === 1 || $rot === 2) ? $entry["x"] - $template->sizeX + 1 : $entry["x"];
				$pz = ($rot === 2 || $rot === 3) ? $entry["z"] - $template->sizeZ + 1 : $entry["z"];
				if(abs($px - $ox) > 48 || abs($px + $template->sizeX - $ox) > 48
					|| abs($pz - $oz) > 48 || abs($pz + $template->sizeZ - $oz) > 48){
					continue;
				}
				$y = $this->surface($px + ($template->sizeX >> 1), $pz + ($template->sizeZ >> 1)) - 1;
				$pieces[] = new PlacedPiece($template, $px, $y, $pz, PlacedPiece::FLOOD, $foundation, $entry["chests"]);
			}
			if($pieces !== []){
				return $pieces;
			}
		}

		//warm_ocean, lukewarm_ocean, deep_lukewarm_ocean, deep_warm_ocean
		$warm = in_array($this->biome($x + 8, $z + 8), [44, 45, 47, 48], true);
		$largeProb = 0.3;
		$defRaw = $this->library?->datapack()?->structure($warm ? "ocean_ruin_warm" : "ocean_ruin_cold")?->raw;
		if(isset($defRaw["large_probability"]) && (is_float($defRaw["large_probability"]) || is_int($defRaw["large_probability"]))){
			$largeProb = (float) $defRaw["large_probability"];
		}
		$big = $random->nextFloat() < $largeProb;
		$ruins = array_values(array_filter($this->pool("ruin"), static function(string $n) use ($warm, $big) : bool{
			return str_contains($n, "warm") === $warm && str_contains($n, "big") === $big
				&& ($warm || str_ends_with($n, "_brick") || str_contains($n, "brick_"));
		}));
		return $this->single($random, $this->pick($random, $ruins), $x, $z, 1, PlacedPiece::FLOOD);
	}

	private static function oceanRuinTemplateName(string $javaName) : ?string{
		if(preg_match('~^underwater_ruin/(big_)?warm_(\d+)$~D', $javaName, $m) === 1){
			return "ruin/{$m[1]}ruin_warm{$m[2]}";
		}
		if(preg_match('~^underwater_ruin/(big_)?(brick|cracked|mossy)_(\d+)$~D', $javaName, $m) === 1){
			return "ruin/{$m[1]}ruin{$m[3]}_{$m[2]}";
		}
		return null;
	}
}
