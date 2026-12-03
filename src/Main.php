<?php

/**
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\unicodefontloader;

use kim\present\configreader\ConfigReader;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ZippedResourcePack;
use Symfony\Component\Filesystem\Path;

use function copy;
use function is_dir;

final class Main extends PluginBase{

    /** Game icon pages copied into the fonts directory on the first start, to start from when adding icons to them */
    private const array VANILLA_PAGE_FILES = ["glyph_E0.png", "glyph_E1.png"];

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $reader = ConfigReader::fromConfig($this->getConfig());
        $required = $reader->bool("required", false);
        $reader->logWarnings($this->getLogger());

        $fontsDir = Path::join($this->getServer()->getDataPath(), "resource_packs", "fonts");
        if(!is_dir($fontsDir)){
            $this->createFontsDirectory($fontsDir);
        }

        $loader = new FontLoader(
            $fontsDir,
            Path::join($this->getDataFolder(), ".cache"),
            Path::join($this->getDataFolder(), "backup"),
            $this->getLogger(),
            $this->getResourcePath("pack_icon.png")
        );
        $addonPath = $loader->load();
        if($addonPath === null){
            return;
        }

        try{
            // Register the addon until the plugin is disabled, so enabling it again does not register the same pack twice
            ResourcePackRegister::bind($this, new ZippedResourcePack($addonPath), $required);
        }catch(\Throwable $e){
            $this->getLogger()->error("Failed to register the font pack $addonPath : " . $e->getMessage());
            return;
        }
        $this->getLogger()->info("Registered the font pack" . ($required ? " (required)" : "") . " : $addonPath");
    }

    /**
     * Creates the fonts directory with the game's own icon pages in "vanilla/", outside of the loaded files :
     * a font pack replaces whole pages, so these are only a base to start from when adding icons to them.
     */
    private function createFontsDirectory(string $fontsDir) : void{
        $vanillaDir = Path::join($fontsDir, "vanilla");
        try{
            FontPackBuilder::ensureDirectory($vanillaDir);
        }catch(\RuntimeException $e){
            $this->getLogger()->error($e->getMessage());
            return;
        }
        foreach(self::VANILLA_PAGE_FILES as $file){
            if(!@copy($this->getResourcePath($file), Path::join($vanillaDir, $file))){
                $this->getLogger()->warning("Failed to copy the example $file into $vanillaDir");
            }
        }
        $this->getLogger()->info("Created $fontsDir, put glyph_XX/YY.png cells or glyph_XX.png images in it");
    }
}
