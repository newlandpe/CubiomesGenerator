<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\builder;

use Newlandpe\CubiomesGenerator\structure\StructureRequest;
use Newlandpe\CubiomesGenerator\structure\placement\PlacedPiece;
use Newlandpe\CubiomesGenerator\structure\template\StructureTemplate;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\CoralType;
use pocketmine\utils\Random;
use function count;

final class CoralBuilder extends TemplateStructureBuilder{

	/**
	 * A coral crust: the template gives its shape in dead coral and marks where
	 * plants may grow; it gets one colour and random decorations.
	 */
	public function build(StructureRequest $request, Random $random) : array{
		$x = $request->x;
		$z = $request->z;
		$name = $random->nextBoundedInt(2) === 0 ? "crust" . (1 + $random->nextBoundedInt(5))
			: "outcropping" . (1 + $random->nextBoundedInt(6));
		$template = $this->template("coralcrust/$name");
		if($template === null){
			return [];
		}
		$px = $x + $random->nextBoundedInt(8);
		$pz = $z + $random->nextBoundedInt(8);
		$y = $this->surface($px + ($template->sizeX >> 1), $pz + ($template->sizeZ >> 1)) - 1;
		if($y + $template->sizeY >= self::SEA_LEVEL){
			return []; //must stay under water
		}
		$types = CoralType::cases();
		$type = $types[$random->nextBoundedInt(count($types))];
		$dead = VanillaBlocks::CORAL_BLOCK()->getTypeId();
		$live = VanillaBlocks::CORAL_BLOCK()->setCoralType($type)->setDead(false)->getStateId();
		$registry = RuntimeBlockStateRegistry::getInstance();

		$blocks = [];
		foreach($template->blocks as $index => $id){
			$blocks[$index] = $registry->fromStateId($id)->getTypeId() === $dead ? $live : $id;
		}
		foreach($template->markers as $index){
			[, $my] = $template->position($index);
			//index() grows by sizeZ with every step up
			$below = $my > 0 ? ($blocks[$index - $template->sizeZ] ?? null) : null;
			if($below !== $live){
				continue;
			}
			$roll = $random->nextBoundedInt(20);
			$plant = match(true){
				$roll < 8 => VanillaBlocks::CORAL()->setCoralType($types[$random->nextBoundedInt(count($types))])->setDead(false),
				$roll < 12 => VanillaBlocks::CORAL_FAN()->setCoralType($types[$random->nextBoundedInt(count($types))])->setDead(false),
				$roll < 14 => VanillaBlocks::SEA_PICKLE()->setCount(1 + $random->nextBoundedInt(4))->setUnderwater(true),
				default => null,
			};
			if($plant !== null){
				$blocks[$index] = $plant->getStateId();
			}
		}
		$reef = (new StructureTemplate($template->sizeX, $template->sizeY, $template->sizeZ, $blocks))
			->rotated($random->nextBoundedInt(4));
		return [new PlacedPiece($reef, $px, $y, $pz, PlacedPiece::FLOOD)];
	}
}
