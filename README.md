<!-- PROJECT BADGES -->
<div align="center">

![Version][version-badge]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <img src="https://raw.githubusercontent.com/presentkim-pm/unicodefontloader/main/assets/icon.png" alt="Logo" width="80" height="80">
  <h3>UnicodeFontLoader</h3>
  <p align="center">
    A plugin that automatically loads unicode font images and packs them into a resource pack! (axolotl-pm/PocketMine-MP 5.x)

[Contact me][author-discord] · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>


<!-- ABOUT THE PROJECT -->

### Overview

Managing emoji and icon fonts for a server by hand is tedious. This plugin builds the font resource pack for you.

It bundles the font images in the `resource_packs/fonts` directory into a resource pack and registers it on the server
when the server starts.

> For details about image fonts, see [Emojis & Symbols on bedrock.dev](https://wiki.bedrock.dev/concepts/emojis.html).

- Builds a font resource pack from character images (`resource_packs/fonts/glyph_XX/YY.png`).
- Registers the pack on the server (with [resourcepack-register](https://packagist.org/packages/presentkim/resourcepack-register)).
- Splits existing glyph page images (`resource_packs/fonts/glyph_XX.png`) into character images.
- Caches every result, so an unchanged font starts in a few milliseconds.
- No commands or permissions. One optional setting in `config.yml`.

### Usage

1. Install the plugin and start the server. It creates the `resource_packs/fonts` directory.
2. Put each character image at `resource_packs/fonts/glyph_XX/YY.png`. It is shown for the character `U+XXYY`.
3. Restart the server. The pack is built once, when the server starts, and players get it when they join.

```bash
. # server directory
├── resource_packs
│   └── fonts
│       ├── glyph_E2          # U+E200 to U+E2FF
│       │   ├── 01.png        # U+E201
│       │   ├── 0A.png        # U+E20A
│       │   └── ...
│       ├── glyph_E3.png      # a whole page, split into glyph_E3/ on the next start
│       └── vanilla           # copies of the game's own icon pages, not loaded (see below)
└── plugin_data
    └── UnicodeFontLoader
        ├── config.yml
        ├── .cache            # built pages and packs, safe to delete
        └── backup            # split page images and the cells they replaced
```

#### File rules

- `XX` is the high byte of the character in hex, two characters (`glyph_E2`). `YY` is the low byte, one or two
  characters (`0A.png` or `A.png`). Case does not matter. When two files name the same character (`0A.png` and `A.png`),
  the first one by name is used and the other one is logged.
- Character images can be any size up to 256 pixels. Use one size per page: every character of a page takes the size of
  the largest one and smaller ones are centered, so they may not line up with the text.
- `glyph_D8` to `glyph_DF` are skipped, those code points are not characters.

#### Splitting page images

A `glyph_XX.png` page image must be square, its side a multiple of 16 (at most 4096 pixels). It is cut into a 16x16
grid and each cell that has a visible pixel is saved as `glyph_XX/YY.png`.

- The page image is **moved** to `plugin_data/UnicodeFontLoader/backup/<date>/` once it is split. It is not loaded again.
- When `glyph_XX/` already has a cell with other content, the old cell is moved to the same backup directory first.
- Cells that are empty in the page image are left as they are in `glyph_XX/`. Delete them yourself if you don't want them.
- A page image that can not be split (wrong size, broken file) is left in place and the reason is logged.

#### The game's own icon pages (`E0`, `E1`)

The game draws its own icons (controller buttons, hearts, ...) from the pages `E0` and `E1`. A font pack replaces a
whole page, so a `glyph_E0` page shows only the icons in it and hides the game's others. Use the pages `E2` and above
for new glyphs.

To add icons to `E0` or `E1` anyway, start from the copies in `resource_packs/fonts/vanilla/`: move `glyph_E0.png` up
into `resource_packs/fonts/` and it is split like any page image. These copies may be older than your game version.

#### Typing the characters

Private use characters such as `U+E201` are not on any keyboard. Copy them from a converter such as
[unicodeconverter.net](https://unicodeconverter.net/), or write them as escapes where your plugin or config supports it
(`"\u{E201}"` in PHP).

#### Settings

`plugin_data/UnicodeFontLoader/config.yml`:

```yaml
# Whether players must accept the font pack to join [bool] (default: false)
required: false
```

#### Notes

- Other resource packs that also have `font/glyph_XX.png` replace the same page: only one of them is shown. Use pages
  that no other pack uses.
- Each server builds its own pack. Behind a proxy such as WaterdogPE, give every server the same `fonts` directory so
  players get the same pack everywhere and don't download it again when they move.
- Players who are already online get the new pack when they join again.

#### Troubleshooting

| Log message | Meaning |
|---|---|
| `Split glyph_XX.png into N cells` | A page image was split and moved to the backup directory. |
| `Failed to split glyph_XX.png` | The page image is not square, not a multiple of 16, too large or not a PNG. It is left in place. |
| `Skipped glyph_XX : ...` | A cell of that page can not be read or is too large. The other pages are still loaded. |
| `Cells of glyph_XX have different sizes` | Smaller cells are centered in the largest one, use one size per page. |
| `glyph_E0 replaces the game's own icon page` | See [the game's own icon pages](#the-games-own-icon-pages-e0-e1). |
| `No glyph found` | The fonts directory has no character image, no pack is registered. |

---

### Installation & Requirements

- **Server**
  - [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml` `api: [5.51.0]`),
    which uses BedrockProtocol 64 (Bedrock `1.26.60`).
  - PHP `8.4` or higher.
  - PHP extensions `gd` and `zip`.
- **Installation**
  - Download `UnicodeFontLoader.phar` from [GitHub Releases][releases-url] and place it into your server's `plugins` directory.
  - Restart the server; the plugin will load automatically according to `plugin.yml`.
- **Old versions**
  - The version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) `5.x` (up to `5.44`,
    Poggit releases) is kept on the [`legacy/pmmp-5.44`](https://github.com/presentkim-pm/unicodefontloader/tree/legacy/pmmp-5.44) branch.
- **Development**
  - `composer install`, then `composer analyse` runs PHPStan (level 9 with strict rules) and `composer test` runs the PHPUnit tests.

---

### License

Distributed under the **LGPL 3.0**. See [LICENSE][license-url] for more information

-----

[author-discord]: https://discordapp.com/users/345772340279508993

[version-badge]: https://img.shields.io/github/v/release/presentkim-pm/unicodefontloader?display_name=tag&style=for-the-badge&label=VERSION

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/unicodefontloader.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/unicodefontloader.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/unicodefontloader/stargazers

[releases-url]: https://github.com/presentkim-pm/unicodefontloader/releases

[issues-url]: https://github.com/presentkim-pm/unicodefontloader/issues

[license-url]: https://github.com/presentkim-pm/unicodefontloader/blob/main/LICENSE
