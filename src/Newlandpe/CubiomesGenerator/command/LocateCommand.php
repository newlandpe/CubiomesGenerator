<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\command;

use Newlandpe\CubiomesGenerator\generator\GeneratorPreset;
use Newlandpe\CubiomesGenerator\generator\GeneratorType;
use Newlandpe\CubiomesGenerator\locate\BiomeCatalog;
use Newlandpe\CubiomesGenerator\locate\BiomeLocator;
use Newlandpe\CubiomesGenerator\locate\LocateAsyncTask;
use Newlandpe\CubiomesGenerator\locate\LocateResult;
use Newlandpe\CubiomesGenerator\locate\StructureCatalog;
use Newlandpe\CubiomesGenerator\structure\template\StructureLibrary;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;
use pocketmine\utils\TextFormat;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use function count;
use function implode;
use function strtolower;

/** Vanilla-style /locate command backed asynchronously by ext-cubiomes. */
final class LocateCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	/** @var array<string, true> */
	private array $inFlight = [];

	public function __construct(private readonly PluginBase $plugin){
		parent::__construct(
			"locate",
			"Locate the nearest biome or structure using the Cubiomes generator",
			"/locate <biome|structure> <name>"
		);
		$this->setPermission("cubiomesgenerator.command.locate");
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$this->testPermission($sender)){
			return;
		}
		if(count($args) < 2){
			$sender->sendMessage(TextFormat::RED . "Usage: " . $this->getUsage());
			return;
		}

		$mode = strtolower($args[0]);
		if($mode !== "biome" && $mode !== "structure"){
			$sender->sendMessage(TextFormat::RED . "Usage: " . $this->getUsage());
			return;
		}

		if($sender instanceof Player){
			$world = $sender->getWorld();
			$pos = $sender->getPosition();
			$originX = $pos->getFloorX();
			$originZ = $pos->getFloorZ();
		}else{
			$world = $sender->getServer()->getWorldManager()->getDefaultWorld();
			if($world === null){
				$sender->sendMessage(TextFormat::RED . "No default world is loaded.");
				return;
			}
			$spawn = $world->getSafeSpawn();
			$originX = $spawn->getFloorX();
			$originZ = $spawn->getFloorZ();
		}

		$data = $world->getProvider()->getWorldData();
		$type = GeneratorType::tryFrom($data->getGenerator());
		if($type === null){
			$sender->sendMessage(TextFormat::RED . "World \"{$world->getFolderName()}\" does not use a Cubiomes generator.");
			return;
		}

		try{
			$options = $data->getGeneratorOptions();
			$mcVersion = GeneratorPreset::parseVersion($options);
			$flags = GeneratorPreset::parseFlags($options);
		}catch(InvalidGeneratorOptionsException $e){
			$sender->sendMessage(TextFormat::RED . $e->getMessage());
			return;
		}

		$dimension = $type->dimension();
		$rawTarget = $args[1];
		$templateBased = false;

		if($mode === "biome"){
			$entry = BiomeCatalog::resolve($rawTarget);
			if($entry === null){
				$sender->sendMessage($this->unknownMessage("biome", $rawTarget, BiomeCatalog::suggest($rawTarget, $dimension)));
				return;
			}
			if($entry["dimension"] !== $dimension){
				$sender->sendMessage(TextFormat::RED . "Biome \"{$entry["name"]}\" does not generate in " . self::dimensionName($dimension) . ".");
				return;
			}
			$canonicalName = $entry["name"];
			$maxRadius = BiomeLocator::DEFAULT_MAX_RADIUS;
		}else{
			$entry = StructureCatalog::resolve($rawTarget, $dimension);
			if($entry === null){
				$other = StructureCatalog::resolveAny($rawTarget);
				if($other !== null){
					$sender->sendMessage(TextFormat::RED . "Structure \"{$other["name"]}\" does not generate in " . self::dimensionName($dimension) . ".");
				}else{
					$sender->sendMessage($this->unknownMessage("structure", $rawTarget, StructureCatalog::suggest($rawTarget, $dimension)));
				}
				return;
			}
			$canonicalName = $entry["name"];
			$maxRadius = $entry["maxRadius"];
			$templateBased = $entry["templateBased"];
		}

		$senderKey = $sender->getName();
		if(isset($this->inFlight[$senderKey])){
			$sender->sendMessage(TextFormat::YELLOW . "A /locate search is already in progress. Please wait.");
			return;
		}
		$this->inFlight[$senderKey] = true;

		$sender->sendMessage(TextFormat::GRAY . "Searching for nearest $mode \"$canonicalName\"...");

		$task = new LocateAsyncTask(
			$mode,
			$canonicalName,
			$world->getSeed(),
			$mcVersion,
			$dimension,
			$flags,
			$originX,
			$originZ,
			function(?LocateResult $result) use ($sender, $senderKey, $mode, $canonicalName, $maxRadius, $templateBased) : void{
				unset($this->inFlight[$senderKey]);
				if($sender instanceof Player && !$sender->isOnline()){
					return;
				}
				if($result === null){
					$range = $maxRadius > 0 ? " within $maxRadius blocks" : "";
					$sender->sendMessage(TextFormat::RED . "Could not find $mode \"$canonicalName\"$range.");
					return;
				}
				$coords = $result->y !== null
					? "[{$result->x}, {$result->y}, {$result->z}]"
					: "[{$result->x}, ~, {$result->z}]";
				$sender->sendMessage(
					"The nearest {$result->name} is at " .
					TextFormat::GREEN . $coords . TextFormat::RESET .
					" ({$result->distance} blocks away)"
				);
				if($mode === "structure" && $templateBased && StructureLibrary::get() === null){
					$sender->sendMessage(TextFormat::GRAY . "(Note: structure templates are not installed, so this structure is not physically built.)");
				}
			}
		);
		$this->plugin->getServer()->getAsyncPool()->submitTask($task);
	}

	/** @param list<string> $suggestions */
	private function unknownMessage(string $mode, string $rawTarget, array $suggestions) : string{
		$msg = TextFormat::RED . "Unknown $mode \"$rawTarget\".";
		if($suggestions !== []){
			$msg .= " Did you mean: " . implode(", ", $suggestions) . "?";
		}
		return $msg;
	}

	private static function dimensionName(int $dimension) : string{
		return match($dimension){
			\Cubiomes\DIM_NETHER => "the Nether",
			\Cubiomes\DIM_END => "the End",
			default => "the Overworld",
		};
	}
}
