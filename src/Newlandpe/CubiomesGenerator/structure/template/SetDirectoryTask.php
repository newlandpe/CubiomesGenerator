<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use Newlandpe\CubiomesGenerator\vegetation\VegetationLibrary;
use pocketmine\scheduler\AsyncTask;

/** Tells a worker thread where the structure templates, Java datapack, and Java configured_feature trees are. */
final class SetDirectoryTask extends AsyncTask{

	public function __construct(
		private readonly ?string $directory,
		private readonly ?string $treeDirectory = null,
		private readonly ?string $datapackDirectory = null
	){}

	public function onRun() : void{
		if($this->directory !== null){
			StructureLibrary::setDirectory($this->directory, $this->datapackDirectory);
		}
		if($this->treeDirectory !== null){
			TreeLibrary::setDirectory($this->treeDirectory);
			VegetationLibrary::setDirectory($this->treeDirectory);
		}
	}
}
