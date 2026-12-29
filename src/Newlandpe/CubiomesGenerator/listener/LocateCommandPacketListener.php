<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\listener;

use Newlandpe\CubiomesGenerator\locate\BiomeCatalog;
use Newlandpe\CubiomesGenerator\locate\StructureCatalog;
use pocketmine\event\Listener;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketAssembler;
use pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketDisassembler;
use pocketmine\network\mcpe\protocol\types\command\CommandHardEnum;
use pocketmine\network\mcpe\protocol\types\command\CommandOverload;
use pocketmine\network\mcpe\protocol\types\command\CommandParameter;

/** Adds native Bedrock tab-completion overloads for /locate biome|structure. */
final class LocateCommandPacketListener implements Listener{

	/** @priority NORMAL */
	public function onDataPacketSend(DataPacketSendEvent $event) : void{
		$packets = $event->getPackets();
		$modified = false;

		foreach($packets as $i => $packet){
			if(!$packet instanceof AvailableCommandsPacket){
				continue;
			}
			$disassembled = AvailableCommandsPacketDisassembler::disassemble($packet);
			$found = false;
			foreach($disassembled->commandData as $cmd){
				if($cmd->name !== "locate"){
					continue;
				}
				$cmd->overloads = [
					new CommandOverload(false, [
						CommandParameter::enum("biome", new CommandHardEnum("cubiomes_locate_biome_sub", ["biome"]), 0, false),
						CommandParameter::enum("biome", new CommandHardEnum("cubiomes_biome", BiomeCatalog::autocompleteNames()), 0, false),
					]),
					new CommandOverload(false, [
						CommandParameter::enum("structure", new CommandHardEnum("cubiomes_locate_structure_sub", ["structure"]), 0, false),
						CommandParameter::enum("structure", new CommandHardEnum("cubiomes_structure", StructureCatalog::autocompleteNames()), 0, false),
					]),
				];
				$found = true;
				break;
			}
			if($found){
				$packets[$i] = AvailableCommandsPacketAssembler::assemble(
					$disassembled->commandData,
					$disassembled->unusedHardEnums,
					$disassembled->unusedSoftEnums
				);
				$modified = true;
			}
		}

		if($modified){
			$event->setPackets($packets);
		}
	}
}
