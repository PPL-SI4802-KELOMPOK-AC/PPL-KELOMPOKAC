<?php

namespace Tests\Browser\PBI02;

use Laravel\Dusk\Browser;
use Tests\Browser\BuildsMapFixture;
use Tests\Browser\RunsRegionBrowser;
use Tests\DuskTestCase;

// Router ini hanya aktif pada server PHP sementara yang dimulai oleh tes ini.
// Tile sintetis membuat tes dapat diulang tanpa membebani layanan pihak ketiga.
if (PHP_SAPI === 'cli-server') {
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    if (preg_match('~^/_pbi02-tiles/\d+/\d+/\d+\.png$~', $uri)) {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $pixels = str_repeat("\0".str_repeat("\xe7\xf0\xf4", 256), 256);
        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        echo "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 256, 256, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($pixels)).$chunk('IEND', '');

        return;
    }

    return require dirname(__DIR__, 3).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
}

abstract class PBI02TestCase extends DuskTestCase
{
    use BuildsMapFixture;
    use InteractsWithRegionMap;
    use RunsRegionBrowser;

    protected array $fixture;

    private const SERVER_PREFIX = 'pbi02';

    protected const SERVER_ROUTER = __FILE__;

    private const CAPTURE_PAUSE = 1000;

    protected function assertOnlyMekarjayaLocated(array $data, int $unlocated): void
    {
        $this->assertSame(1 + $unlocated, $data['summary']['total']);
        $this->assertSame(1, $data['summary']['located']);
        $this->assertSame($unlocated, $data['summary']['unlocated']);
        $this->assertCount(1, $data['features']);
        $this->assertSame($this->fixture['id'], $data['features'][0]['record']['id']);
    }

    protected function capture(Browser $browser, string $name): void
    {
        $browser->scrollIntoView('[data-region-map]');
        $this->captureRegion($browser, $name);
    }
}
