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

use Ramsey\Uuid\Uuid;
use Symfony\Component\Filesystem\Path;

use function array_keys;
use function array_unique;
use function basename;
use function count;
use function dechex;
use function file_get_contents;
use function getimagesize;
use function hash;
use function hash_file;
use function hexdec;
use function implode;
use function imagealphablending;
use function imagecolorallocatealpha;
use function imagecolorat;
use function imagecopy;
use function imagecreatefrompng;
use function imagecreatetruecolor;
use function imagefill;
use function imageistruecolor;
use function imagepalettetotruecolor;
use function imagepng;
use function imagesavealpha;
use function imagesx;
use function imagesy;
use function in_array;
use function intdiv;
use function is_dir;
use function is_file;
use function json_encode;
use function ksort;
use function max;
use function mkdir;
use function preg_match;
use function rename;
use function scandir;
use function sort;
use function str_ends_with;
use function str_pad;
use function strtoupper;
use function unlink;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const SCANDIR_SORT_ASCENDING;
use const SORT_STRING;
use const STR_PAD_LEFT;

/**
 * Image and archive work of the plugin : separates a glyph group image into cells, merges cells back into
 * a glyph group image and packs the glyph group images into a resource pack archive.
 */
final class FontPackBuilder{

    /** Largest cell side length, in pixels. A glyph group image is at most 16 times this */
    public const int MAX_CELL_SIZE = 256;

    /** Smallest cell side length of a merged glyph group image, in pixels */
    public const int MIN_CELL_SIZE = 2;

    /** Part of every cache key, changed when the output of the same input changes */
    private const string CACHE_VERSION = "3";

    /** Namespace of the resource pack UUIDs (UUID v5) */
    private const string UUID_NAMESPACE = "https://github.com/presentkim-pm/unicodefontloader";

    /** Permissions of the directories made by the plugin */
    public const int DIRECTORY_MODE = 0755;

    private function __construct(){
        // NOOP
    }

    /**
     * Lists the entries of the directory, without "." and "..", sorted by name.
     *
     * @return list<string>
     */
    public static function listDirectory(string $directory) : array{
        $entries = @scandir($directory, SCANDIR_SORT_ASCENDING);
        if($entries === false){
            return [];
        }
        $result = [];
        foreach($entries as $entry){
            if($entry !== "." && $entry !== ".."){
                $result[] = $entry;
            }
        }
        return $result;
    }

    /**
     * Creates the directory (and its parents) when it does not exist.
     *
     * @throws \RuntimeException When the directory could not be created.
     */
    public static function ensureDirectory(string $directory) : void{
        if(!is_dir($directory) && !@mkdir($directory, self::DIRECTORY_MODE, true) && !is_dir($directory)){
            throw new \RuntimeException("Failed to create directory : $directory");
        }
    }

    /**
     * Splits a single glyph group image (e.g. glyph_E0.png) into 256 cell images (16x16 grid)
     * and writes them under $glyphDir. Only cells that contain non-transparent pixels are saved.
     *
     * A cell file that already exists with other content is moved into $backupDir (when given) before it is replaced.
     *
     * @param string      $glyphPath Path to the source PNG (must be square, size multiple of 16).
     * @param string      $glyphDir  Directory to write cell PNGs (XX.png) into.
     * @param string|null $backupDir Directory to move replaced cell PNGs into, null to replace them without a backup.
     *
     * @return int Number of cells written.
     *
     * @throws \InvalidArgumentException When image is not square, its size is not a multiple of 16 or its cells are
     *                                   larger than {@see MAX_CELL_SIZE}.
     * @throws \RuntimeException When reading the image or writing a cell PNG fails.
     */
    public static function separateGlyph(string $glyphPath, string $glyphDir, ?string $backupDir = null) : int{
        $image = self::readPng($glyphPath, "glyph image");

        $width = imagesx($image);
        $height = imagesy($image);
        if($width !== $height){
            throw new \InvalidArgumentException("Glyph image size must be square : $glyphPath ({$width}x$height)");
        }
        if($width < 16 || $width % 16 !== 0){
            throw new \InvalidArgumentException("Glyph image size must be a multiple of 16 : $glyphPath ({$width}x$height)");
        }
        $partSize = intdiv($width, 16);
        if($partSize > self::MAX_CELL_SIZE){
            throw new \InvalidArgumentException("Glyph image is too large, cells must be at most " . self::MAX_CELL_SIZE . "px : $glyphPath ({$width}x$height)");
        }

        self::ensureDirectory($glyphDir);

        $written = 0;
        for($i = 0; $i < 16; $i++){
            for($j = 0; $j < 16; $j++){
                $startX = $j * $partSize;
                $startY = $i * $partSize;
                if(!self::hasVisiblePixel($image, $startX, $startY, $partSize)){
                    continue;
                }

                $part = self::createTransparentImage($partSize, $partSize);
                imagecopy($part, $image, 0, 0, $startX, $startY, $partSize, $partSize);

                $suffixHex = self::padHexCode(dechex($i * 16 + $j));
                $outPath = Path::join($glyphDir, "$suffixHex.png");
                $tmpPath = "$outPath.tmp";
                if(!imagepng($part, $tmpPath)){
                    @unlink($tmpPath);
                    throw new \RuntimeException("Failed to write glyph piece : $outPath");
                }
                unset($part);

                if(is_file($outPath)){
                    if(hash_file("md5", $outPath) === hash_file("md5", $tmpPath)){
                        @unlink($tmpPath);
                        $written++;
                        continue;
                    }
                    if($backupDir !== null){
                        self::ensureDirectory($backupDir);
                        if(!@rename($outPath, Path::join($backupDir, "$suffixHex.png"))){
                            @unlink($tmpPath);
                            throw new \RuntimeException("Failed to back up glyph piece : $outPath");
                        }
                    }
                }
                if(!@rename($tmpPath, $outPath)){
                    @unlink($tmpPath);
                    throw new \RuntimeException("Failed to write glyph piece : $outPath");
                }
                $written++;
            }
        }
        return $written;
    }

    /** Returns whether the square area has a pixel that is not fully transparent */
    private static function hasVisiblePixel(\GdImage $image, int $startX, int $startY, int $size) : bool{
        for($y = $startY, $endY = $startY + $size, $endX = $startX + $size; $y < $endY; $y++){
            for($x = $startX; $x < $endX; $x++){
                // the alpha of a GD color is 0 (opaque) to 127 (fully transparent)
                if(((imagecolorat($image, $x, $y) >> 24) & 0x7f) < 0x7f){
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Finds the cell PNGs of a glyph group directory.
     *
     * A cell is named by its position in hex, one or two characters, in any case (e.g. "0A.png", "a.png").
     * When several files name the same cell, the first one by name wins and the others are reported as duplicates.
     */
    public static function findCells(string $glyphDir) : GlyphCells{
        $cells = [];
        $duplicates = [];
        $ignored = [];
        foreach(self::listDirectory($glyphDir) as $file){
            $path = Path::join($glyphDir, $file);
            if(preg_match('/^([0-9A-F]{1,2})\.png$/i', $file, $matches) !== 1 || !is_file($path)){
                if(!str_ends_with($file, ".tmp")){
                    $ignored[] = $file;
                }
                continue;
            }

            $index = (int) hexdec($matches[1]);
            if(isset($cells[$index])){
                $duplicates[] = $file;
                continue;
            }
            $cells[$index] = $path;
        }
        ksort($cells);
        return new GlyphCells($cells, $duplicates, $ignored);
    }

    /**
     * Merges the cell images (16x16 grid, filenames 00.png–FF.png) in $glyphDir into one PNG.
     * Every cell gets the size of the largest one, smaller cells are centered in it.
     * Result is cached by content hash; returns cached path if unchanged.
     *
     * @param string $glyphDir Directory containing piece PNGs (e.g. glyph_E0/00.png, 01.png, ...).
     * @param string $cacheDir Directory to write the merged PNG into.
     *
     * @throws \InvalidArgumentException When a cell is larger than {@see MAX_CELL_SIZE}.
     * @throws \RuntimeException When reading a piece or writing the merged PNG fails.
     */
    public static function mergeGlyph(string $glyphDir, string $cacheDir) : MergedGlyph{
        $cells = self::findCells($glyphDir);

        $hash = self::CACHE_VERSION;
        foreach($cells->cells as $index => $piecePath){
            // The position of the piece is a part of the result, so it is a part of the hash
            $hash .= "|$index:" . hash_file("md5", $piecePath);
        }
        $cachePath = Path::join($cacheDir, hash("md5", $hash) . ".png");
        if(is_file($cachePath)){
            return new MergedGlyph($cachePath, true, $cells, []);
        }

        // Read the sizes first, so that only one piece image is in memory at a time
        $sizes = [];
        $maxLength = self::MIN_CELL_SIZE;
        foreach($cells->cells as $piecePath){
            $info = @getimagesize($piecePath);
            if($info === false){
                throw new \RuntimeException("Failed to read glyph piece : $piecePath");
            }
            [$width, $height] = $info;
            if($width > self::MAX_CELL_SIZE || $height > self::MAX_CELL_SIZE){
                throw new \InvalidArgumentException("Glyph piece is too large, cells must be at most " . self::MAX_CELL_SIZE . "px : $piecePath ({$width}x$height)");
            }
            $maxLength = max($maxLength, $width, $height);
            $sizes[] = "{$width}x$height";
        }

        // When no piece files are found, we still create a minimal cached PNG and return its path.
        $merged = self::createTransparentImage($maxLength * 16, $maxLength * 16);
        foreach($cells->cells as $index => $piecePath){
            $pieceImg = self::readPng($piecePath, "glyph piece");
            $width = imagesx($pieceImg);
            $height = imagesy($pieceImg);
            imagecopy(
                dst_image: $merged,
                src_image: $pieceImg,
                dst_x: ($index % 16) * $maxLength + intdiv($maxLength - $width, 2),
                dst_y: intdiv($index, 16) * $maxLength + intdiv($maxLength - $height, 2),
                src_x: 0,
                src_y: 0,
                src_width: $width,
                src_height: $height
            );
            unset($pieceImg);
        }

        // Write to a temporary file first, so that an interrupted write never leaves a broken cache file
        $tmpPath = "$cachePath.tmp";
        if(!imagepng($merged, $tmpPath) || !@rename($tmpPath, $cachePath)){
            @unlink($tmpPath);
            throw new \RuntimeException("Failed to write merged glyph image : $cachePath");
        }

        $sizes = array_unique($sizes);
        sort($sizes, SORT_STRING);
        return new MergedGlyph($cachePath, false, $cells, $sizes);
    }

    /**
     * Builds a ZIP resource pack addon from merged glyph images and writes manifest.json.
     * Output is cached by combined file hash; returns existing zip path when inputs are unchanged.
     *
     * @param array<string|int, string> $glyphPaths Map of prefix hex (e.g. "E0") => path to merged PNG.
     * @param string                    $cacheDir   Directory to write the zip into.
     * @param string|null               $iconPath   PNG to use as pack_icon.png, null for none.
     *
     * @return string Path to the cached .zip addon file.
     *
     * @throws \RuntimeException When the archive could not be written.
     */
    public static function buildAddon(array $glyphPaths, string $cacheDir, ?string $iconPath = null) : string{
        ksort($glyphPaths, SORT_STRING);
        $hash = self::CACHE_VERSION;
        $glyphFiles = [];
        foreach($glyphPaths as $prefixHex => $glyphPath){
            $hash .= "|$prefixHex:" . hash_file("md5", $glyphPath);
            $glyphFiles["font/glyph_$prefixHex.png"] = $glyphPath;
        }
        $icon = null;
        if($iconPath !== null){
            // read as a string, ZipArchive::addFile() can not read from a phar
            $icon = @file_get_contents($iconPath);
            if($icon === false){
                throw new \RuntimeException("Failed to read pack icon : $iconPath");
            }
            $hash .= "|icon:" . hash("md5", $icon);
        }

        $hash = hash("md5", $hash);
        $cachePath = Path::join($cacheDir, "$hash.zip");
        if(is_file($cachePath)){
            return $cachePath;
        }

        if(!is_dir($cacheDir)){
            throw new \RuntimeException("Cache directory does not exist : $cacheDir");
        }

        // Write to a temporary file first, so that an interrupted write never leaves a broken cache file
        $tmpPath = "$cachePath.tmp";
        $archive = new \ZipArchive();
        if($archive->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true){
            throw new \RuntimeException("Failed to create addon archive : $tmpPath");
        }
        $pages = count($glyphPaths) === 0 ? "none" : implode(", ", array_keys($glyphPaths));
        $description = "Font glyph pages built by the UnicodeFontLoader plugin : $pages";
        $ok = true;
        foreach($glyphFiles as $entryName => $glyphPath){
            // PNG is already compressed, deflating it again only costs time
            $ok = $archive->addFile($glyphPath, $entryName) && $archive->setCompressionName($entryName, \ZipArchive::CM_STORE) && $ok;
        }
        if($icon !== null){
            $ok = $archive->addFromString("pack_icon.png", $icon) && $archive->setCompressionName("pack_icon.png", \ZipArchive::CM_STORE) && $ok;
        }

        $namespace = Uuid::uuid5(Uuid::NAMESPACE_URL, self::UUID_NAMESPACE);
        $ok = $archive->addFromString("manifest.json", json_encode([
            "format_version" => 2,
            "header" => [
                "name" => "UnicodeFontLoader",
                "description" => $description,
                "uuid" => Uuid::uuid5($namespace, "header:$hash")->toString(),
                "version" => [1, 0, 0],
                "min_engine_version" => [1, 20, 0]
            ],
            "modules" => [
                [
                    "description" => $description,
                    "type" => "resources",
                    "uuid" => Uuid::uuid5($namespace, "resources:$hash")->toString(),
                    "version" => [1, 0, 0]
                ]
            ]
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) && $ok;

        if(!$archive->close() || !$ok || !@rename($tmpPath, $cachePath)){
            @unlink($tmpPath);
            throw new \RuntimeException("Failed to write addon archive : $cachePath");
        }

        return $cachePath;
    }

    /**
     * Removes the files of the cache directory that are not in $keep : merged glyph images and packs of older
     * builds and temporary files left by an interrupted write.
     *
     * @param list<string> $keep Paths of the files to keep.
     *
     * @return list<string> Names of the removed files.
     */
    public static function cleanCache(string $cacheDir, array $keep) : array{
        $keepNames = [];
        foreach($keep as $path){
            $keepNames[] = basename($path);
        }

        $removed = [];
        foreach(self::listDirectory($cacheDir) as $file){
            if(in_array($file, $keepNames, true)){
                continue;
            }
            if(preg_match('/\.(png|zip|tmp)$/', $file) !== 1){
                continue;
            }
            $path = Path::join($cacheDir, $file);
            if(is_file($path) && @unlink($path)){
                $removed[] = $file;
            }
        }
        return $removed;
    }

    /**
     * Reads a PNG as a truecolor image. A palette (8-bit) PNG is converted, otherwise imagecolorat() returns
     * palette indexes instead of ARGB colors and every cell would look opaque.
     *
     * @throws \RuntimeException When the file is not a readable PNG.
     */
    private static function readPng(string $path, string $what) : \GdImage{
        $image = @imagecreatefrompng($path);
        if($image === false){
            throw new \RuntimeException("Failed to read $what : $path");
        }
        if(!imageistruecolor($image) && !imagepalettetotruecolor($image)){
            throw new \RuntimeException("Failed to convert $what to truecolor : $path");
        }
        return $image;
    }

    /**
     * Creates a fully transparent truecolor image that keeps its alpha channel when saved.
     *
     * @throws \RuntimeException When the image could not be allocated.
     */
    private static function createTransparentImage(int $width, int $height) : \GdImage{
        if($width < 1 || $height < 1){
            throw new \RuntimeException("Failed to create a {$width}x$height image");
        }
        $image = imagecreatetruecolor($width, $height);
        if($image === false){
            throw new \RuntimeException("Failed to create a {$width}x$height image");
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        if($transparent === false){
            throw new \RuntimeException("Failed to allocate a transparent color");
        }
        imagefill($image, 0, 0, $transparent);
        return $image;
    }

    /**
     * Pads a hex string to two uppercase characters (e.g. "a" -> "0A").
     *
     * @param string $hexCode One- or two-character hex code.
     *
     * @return string Two-character uppercase hex, zero-padded on the left.
     */
    public static function padHexCode(string $hexCode) : string{
        return str_pad(strtoupper($hexCode), 2, "0", STR_PAD_LEFT);
    }
}
