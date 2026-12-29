<?php

declare(strict_types=1);

namespace Newlandpe\CubiomesGenerator\structure\template;

use Newlandpe\CubiomesGenerator\tree\TreeLibrary;
use pocketmine\scheduler\AsyncTask;

/** Tells a worker thread where the structure templates, Java datapack, and BDS tree features are. */
final class SetDirectoryTask extends AsyncTask{

	public function __construct(
		private readonly ?string $directory,
		private readonly ?string $featuresDirectory = null,
		private readonly ?string $datapackDirectory = null
	){}

	public function onRun() : void{
		if($this->directory !== null){
			StructureLibrary::setDirectory($this->directory, $this->datapackDirectory);
		}
		if($this->featuresDirectory !== null){
			TreeLibrary::setDirectory($this->featuresDirectory);
		}
	}
}
