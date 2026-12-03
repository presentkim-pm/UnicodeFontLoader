# Changelog

## 2.1.0 (2026-12-03)

### ⚠️ Behaviour changes
- A split `glyph_XX.png` page image is moved to `plugin_data/UnicodeFontLoader/backup/<date>/` instead of being deleted,
  and a cell it replaces with other content is moved there too.
- The first start no longer puts the game's icon pages `E0` and `E1` into the loaded fonts. They are copied to
  `resource_packs/fonts/vanilla/`, outside of the loaded files, because a font pack replaces whole pages and old copies
  hide the game's newer icons. Existing `glyph_E0/` and `glyph_E1/` directories are still loaded, with a notice.
- No pack is registered when the fonts directory has no glyph.
- The pack UUIDs are UUID v5 now, so the pack of the same glyphs gets a new UUID once.

### ✨ Features
- `config.yml` with `required` (default `false`): whether players must accept the font pack to join.
- The pack has a `pack_icon.png` and its description lists its glyph pages.
- Logs say what was loaded: cells per split image, pages in the pack and the time it took. Warnings for duplicate cells
  (`0A.png` and `A.png`), duplicate pages (`glyph_e2` and `glyph_E2`), pages with different cell sizes and surrogate
  pages (`glyph_D8` to `glyph_DF`, skipped).
- Outdated merged pages and packs are removed from the cache.

### 🐛 Fixes
- Empty cells of a palette (8-bit) PNG were saved too, all 256 of them : palette PNGs are converted to truecolor.
- A broken or unreadable cell stopped the whole plugin from enabling. It now only skips its own page, and a failure to
  build or register the pack is logged.
- A cell or page image larger than 256 pixels per cell could allocate a huge image and crash the server on memory. It is
  rejected with an error now.
- Results of `mkdir`, `copy`, `rename` and `unlink` are checked. Directories are created with `0755` instead of `0777`.

### 🔄 Changes
- The loading steps moved from `Main` to the new `FontLoader` class, with tests.
- Merging a page reads one cell image at a time, PNGs are stored in the pack zip without deflating them again.
- PHPStan level 9 with strict rules runs in CI, which now installs the `gd` and `zip` extensions.

## 2.0.0 (2026-11-27)

The Poggit plugin version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) 5.x is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/unicodefontloader/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` (BedrockProtocol 64,
  Bedrock `1.26.60`) and **PHP 8.4+**.
- Distributed as a phar from GitHub Releases instead of Poggit.
- `plugin.yml` also requires the `zip` PHP extension (it was already used to build the pack).

### 🔄 Changes
- Resource pack registration uses [presentkim/resourcepack-register](https://packagist.org/packages/presentkim/resourcepack-register) `^2.0`, bundled through Composer instead of the Poggit virion.
- The image and archive work moved from `Main` to the new `FontPackBuilder` class, so it can be unit tested.
- The font pack is unregistered when the plugin is disabled (registering a pack twice is an error in resourcepack-register 2.0).
- `composer.json` added (Composer is only used for development, testing and bundling libraries); `plugin.yml` has
  `src-namespace-prefix`, and the source files moved from `src/kim/present/unicodefontloader/` to `src/`.

### 🐛 Fixes
- `ZipArchive::CM_DEFLATE64` was requested for the glyph images, which libzip cannot write (the call silently failed); the default deflate is used now.
- A glyph image or cell that could not be read relied on a PHP warning being turned into an exception (and `imagecreatefrompng()` returning `false` would have been a `TypeError`); it is an explicit `RuntimeException` now, logged for that file.
- The merged glyph image and the pack zip are written to a temporary file and renamed, so an interrupted server start no longer leaves a broken file that the cache then keeps using.
- The cache key of a merged glyph image ignored where each cell is, so moving a cell to another code point reused the old image. The cell positions (and glyph group names, for the pack) are part of the key now.
- Results of `ZipArchive` (`open`, `addFile`, `close`) and `imagepng()` were not checked, a failure produced a broken pack instead of an error.
- Cell images are only allocated for cells that contain a pixel.
