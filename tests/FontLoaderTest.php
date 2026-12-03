<?php

declare(strict_types=1);

namespace kim\present\unicodefontloader\tests;

use kim\present\unicodefontloader\FontLoader;
use kim\present\unicodefontloader\FontPackBuilder;
use PHPUnit\Framework\TestCase;

final class FontLoaderTest extends TestCase{

    private string $dir;
    /** @var list<array{string, string}> */
    private array $logs = [];

    protected function setUp() : void{
        $this->dir = sys_get_temp_dir() . '/unicodefontloader_loader_test_' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/fonts', 0755, true);
        $this->logs = [];
    }

    protected function tearDown() : void{
        self::removeDirectory($this->dir);
    }

    private static function removeDirectory(string $dir) : void{
        if(!is_dir($dir)){
            return;
        }
        foreach(scandir($dir) as $entry){
            if($entry === '.' || $entry === '..'){
                continue;
            }
            $path = "$dir/$entry";
            is_dir($path) ? self::removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function loader() : FontLoader{
        $logs = &$this->logs;
        $logger = new class($logs) extends \SimpleLogger{
            /** @param list<array{string, string}> $logs */
            public function __construct(private array &$logs){}

            public function log($level, $message){
                $this->logs[] = [$level, $message];
            }
        };
        return new FontLoader($this->dir . '/fonts', $this->dir . '/cache', $this->dir . '/backup', $logger);
    }

    private function writePng(string $path, int $size, array $pixels = [[0, 0]]) : void{
        $image = imagecreatetruecolor($size, $size);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        foreach($pixels as [$x, $y]){
            imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 255, 0, 0, 0));
        }
        self::assertTrue(imagepng($image, $path));
    }

    private function hasLog(string $level, string $needle) : bool{
        foreach($this->logs as [$logLevel, $message]){
            if($logLevel === $level && str_contains($message, $needle)){
                return true;
            }
        }
        return false;
    }

    /** @return list<string> */
    private function zipEntries(string $path) : array{
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $entries = [];
        for($i = 0; $i < $zip->numFiles; $i++){
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($entries);
        return $entries;
    }

    public function testEmptyFontsDirectoryRegistersNothing() : void{
        self::assertNull($this->loader()->load());
        self::assertTrue($this->hasLog(\LogLevel::WARNING, 'No glyph found'));
    }

    public function testBrokenCellSkipsOnlyItsGroup() : void{
        mkdir($this->dir . '/fonts/glyph_E2');
        mkdir($this->dir . '/fonts/glyph_E3');
        $this->writePng($this->dir . '/fonts/glyph_E2/00.png', 4);
        file_put_contents($this->dir . '/fonts/glyph_E3/00.png', 'not a png');

        $path = $this->loader()->load();
        self::assertNotNull($path);
        self::assertSame(['font/glyph_E2.png', 'manifest.json'], $this->zipEntries($path));
        self::assertTrue($this->hasLog(\LogLevel::ERROR, 'Skipped glyph_E3'));
    }

    public function testGlyphImageIsSplitAndMovedToBackup() : void{
        $this->writePng($this->dir . '/fonts/glyph_E2.png', 32, [[0, 0], [3, 1]]);

        $path = $this->loader()->load();
        self::assertNotNull($path);
        self::assertSame(['font/glyph_E2.png', 'manifest.json'], $this->zipEntries($path));
        self::assertFileDoesNotExist($this->dir . '/fonts/glyph_E2.png');
        self::assertSame(['00.png', '01.png'], FontPackBuilder::listDirectory($this->dir . '/fonts/glyph_E2'));

        $runs = FontPackBuilder::listDirectory($this->dir . '/backup');
        self::assertCount(1, $runs);
        self::assertFileExists($this->dir . '/backup/' . $runs[0] . '/glyph_E2.png');
    }

    public function testBrokenGlyphImageIsLeftInPlace() : void{
        file_put_contents($this->dir . '/fonts/glyph_E2.png', 'not a png');
        self::assertNull($this->loader()->load());
        self::assertFileExists($this->dir . '/fonts/glyph_E2.png');
        self::assertTrue($this->hasLog(\LogLevel::ERROR, 'Failed to split glyph_E2.png'));
    }

    public function testSurrogatesAndDuplicateDirectoriesAreSkipped() : void{
        foreach(['glyph_D8', 'glyph_E2', 'glyph_e2'] as $dir){
            mkdir($this->dir . '/fonts/' . $dir);
            $this->writePng($this->dir . '/fonts/' . $dir . '/00.png', 4);
        }

        $path = $this->loader()->load();
        self::assertNotNull($path);
        self::assertSame(['font/glyph_E2.png', 'manifest.json'], $this->zipEntries($path));
        self::assertTrue($this->hasLog(\LogLevel::WARNING, 'Skipped glyph_D8'));
        self::assertTrue($this->hasLog(\LogLevel::WARNING, 'Skipped glyph_e2'));
    }

    public function testVanillaPagesAreNoticed() : void{
        mkdir($this->dir . '/fonts/glyph_E0');
        $this->writePng($this->dir . '/fonts/glyph_E0/00.png', 4);
        self::assertNotNull($this->loader()->load());
        self::assertTrue($this->hasLog(\LogLevel::NOTICE, 'glyph_E0 replaces'));
    }

    public function testOutdatedCacheIsRemoved() : void{
        mkdir($this->dir . '/fonts/glyph_E2');
        $this->writePng($this->dir . '/fonts/glyph_E2/00.png', 4);
        $first = $this->loader()->load();
        self::assertNotNull($first);

        $this->writePng($this->dir . '/fonts/glyph_E2/00.png', 4, [[1, 1]]);
        $second = $this->loader()->load();
        self::assertNotNull($second);
        self::assertNotSame($first, $second);
        self::assertFileDoesNotExist($first);
        self::assertCount(2, FontPackBuilder::listDirectory($this->dir . '/cache'), 'one glyph page and one pack');

        self::assertSame($second, $this->loader()->load(), 'nothing changed, the cached pack is used');
    }
}
