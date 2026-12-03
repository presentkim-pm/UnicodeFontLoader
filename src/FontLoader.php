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
 */

declare(strict_types=1);

namespace kim\present\unicodefontloader;

use Symfony\Component\Filesystem\Path;

use function array_keys;
use function array_values;
use function count;
use function date;
use function hexdec;
use function hrtime;
use function implode;
use function in_array;
use function intdiv;
use function is_dir;
use function is_file;
use function preg_match;
use function rename;
use function strtoupper;

/**
 * Turns the fonts directory into a font resource pack :
 * splits glyph group images (glyph_XX.png) into cells, merges each glyph group directory (glyph_XX/) and packs them.
 *
 * A broken file only skips its own glyph group, it never stops the others from loading.
 */
final class FontLoader{

    /** Glyph pages that the game itself uses for its icons, a font pack replaces the whole page */
    public const array VANILLA_PAGES = ["E0", "E1"];

    private ?string $runBackupDir = null;

    public function __construct(
        private readonly string $fontsDir,
        private readonly string $cacheDir,
        private readonly string $backupDir,
        private readonly \Logger $logger,
        private readonly ?string $iconPath = null
    ){}

    /**
     * Builds the font pack.
     *
     * @return string|null Path of the pack, null when there is no glyph or the pack could not be built.
     */
    public function load() : ?string{
        $start = hrtime(true);
        try{
            FontPackBuilder::ensureDirectory($this->fontsDir);
            FontPackBuilder::ensureDirectory($this->cacheDir);
        }catch(\RuntimeException $e){
            $this->logger->error($e->getMessage());
            return null;
        }

        $this->separateGlyphImages();
        $glyphPaths = $this->mergeGlyphDirectories();
        if(count($glyphPaths) === 0){
            $this->logger->warning("No glyph found in $this->fontsDir, the font pack is not registered");
            return null;
        }

        try{
            $addonPath = FontPackBuilder::buildAddon($glyphPaths, $this->cacheDir, $this->iconPath);
        }catch(\Throwable $e){
            $this->logger->error("Failed to build the font pack : " . $e->getMessage());
            return null;
        }

        $removed = FontPackBuilder::cleanCache($this->cacheDir, [...array_values($glyphPaths), $addonPath]);
        if(count($removed) > 0){
            $this->logger->debug("Removed " . count($removed) . " outdated cache files");
        }

        $this->logger->info("Font pack ready with " . count($glyphPaths) . " glyph pages (" . implode(", ", array_keys($glyphPaths)) . ") in " . self::elapsedMs($start) . "ms");
        return $addonPath;
    }

    /**
     * Splits every glyph_XX.png of the fonts directory into glyph_XX/YY.png cells.
     * The image and the cells it replaces are moved into the backup directory, never deleted.
     */
    private function separateGlyphImages() : void{
        foreach(FontPackBuilder::listDirectory($this->fontsDir) as $file){
            if(preg_match('/^glyph_([0-9A-F]{2})\.png$/i', $file, $matches) !== 1){
                continue;
            }
            $glyphPath = Path::join($this->fontsDir, $file);
            if(!is_file($glyphPath)){
                continue;
            }

            $prefixHex = strtoupper($matches[1]);
            $start = hrtime(true);
            try{
                $backupDir = $this->getRunBackupDir();
                $count = FontPackBuilder::separateGlyph(
                    $glyphPath,
                    Path::join($this->fontsDir, "glyph_$prefixHex"),
                    Path::join($backupDir, "glyph_$prefixHex")
                );
                FontPackBuilder::ensureDirectory($backupDir);
                $backupPath = Path::join($backupDir, $file);
                if(!@rename($glyphPath, $backupPath)){
                    $this->logger->error("Split $file but could not move it to $backupPath, move or delete it by hand or it is split again on the next start");
                    continue;
                }
                $this->logger->info("Split $file into $count cells in glyph_$prefixHex/ (" . self::elapsedMs($start) . "ms), the image is moved to $backupPath");
            }catch(\Throwable $e){
                $this->logger->error("Failed to split $file, it is left as it is : " . $e->getMessage());
            }
        }
    }

    /**
     * Merges every glyph_XX/ directory of the fonts directory into a glyph page.
     *
     * @return array<string, string> Prefix hex (e.g. "E0") => path of the merged glyph page.
     */
    private function mergeGlyphDirectories() : array{
        $glyphPaths = [];
        foreach(FontPackBuilder::listDirectory($this->fontsDir) as $file){
            if(preg_match('/^glyph_([0-9A-F]{2})$/i', $file, $matches) !== 1){
                continue;
            }
            $glyphDir = Path::join($this->fontsDir, $file);
            if(!is_dir($glyphDir)){
                continue;
            }

            $prefixHex = strtoupper($matches[1]);
            $prefix = (int) hexdec($prefixHex);
            if($prefix >= 0xD8 && $prefix <= 0xDF){
                $this->logger->warning("Skipped $file : U+{$prefixHex}00 to U+{$prefixHex}FF are surrogates, not characters");
                continue;
            }
            if(isset($glyphPaths[$prefixHex])){
                $this->logger->warning("Skipped $file : another directory is already glyph_$prefixHex, keep only one of them");
                continue;
            }

            try{
                $merged = FontPackBuilder::mergeGlyph($glyphDir, $this->cacheDir);
            }catch(\Throwable $e){
                $this->logger->error("Skipped $file : " . $e->getMessage());
                continue;
            }

            foreach($merged->cells->duplicates as $duplicate){
                $this->logger->warning("Ignored $file/$duplicate : another file is already the same cell");
            }
            foreach($merged->cells->ignored as $ignored){
                $this->logger->debug("Ignored $file/$ignored : not a cell image (00.png to FF.png)");
            }
            if(count($merged->cells->cells) === 0){
                $this->logger->warning("Skipped $file : it has no cell image (00.png to FF.png)");
                continue;
            }
            if(count($merged->sizes) > 1){
                $this->logger->warning("Cells of $file have different sizes (" . implode(", ", $merged->sizes) . "), smaller cells are centered in the largest one and may not line up with the text");
            }
            if(in_array($prefixHex, self::VANILLA_PAGES, true)){
                $this->logger->notice("$file replaces the game's own icon page, icons that are not in this directory are not shown");
            }

            $this->logger->debug("Loaded $file : " . count($merged->cells->cells) . " cells" . ($merged->cached ? " (cached)" : ""));
            $glyphPaths[$prefixHex] = $merged->path;
        }
        return $glyphPaths;
    }

    private function getRunBackupDir() : string{
        return $this->runBackupDir ??= Path::join($this->backupDir, date("Y-m-d_H-i-s"));
    }

    private static function elapsedMs(int|float $start) : int{
        return intdiv((int) (hrtime(true) - $start), 1_000_000);
    }
}
