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

/**
 * Result of {@see FontPackBuilder::mergeGlyph()}.
 */
final readonly class MergedGlyph{

    /**
     * @param string       $path   Path of the merged glyph group image.
     * @param bool         $cached Whether the image was already in the cache.
     * @param GlyphCells   $cells  The cells that were merged.
     * @param list<string> $sizes  Distinct cell sizes (e.g. "16x16") when the image was built, empty when cached.
     */
    public function __construct(
        public string $path,
        public bool $cached,
        public GlyphCells $cells,
        public array $sizes
    ){}
}
