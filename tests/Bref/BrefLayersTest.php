<?php

namespace Bangpound\Bref\Bridge\Test\Bref;

use Bangpound\Bref\Bridge\Bref\BrefLayers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BrefLayers::class)]
class BrefLayersTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/bref-layers-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/layers.json');
        rmdir($this->dir);
    }

    public function testLoadsLayerVersionsFromBrefInstallPath(): void
    {
        file_put_contents($this->dir . '/layers.json', '{"php-83":{"us-east-1":"41"},"arm-php-83":{"eu-west-1":"12"}}');

        $this->assertSame(
            ['php-83' => ['us-east-1' => '41'], 'arm-php-83' => ['eu-west-1' => '12']],
            BrefLayers::load($this->dir),
        );
    }

    public function testMissingLayersFileThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('layers.json');

        BrefLayers::load($this->dir);
    }

    public function testInvalidJsonThrows(): void
    {
        file_put_contents($this->dir . '/layers.json', 'not json');

        $this->expectException(\JsonException::class);

        BrefLayers::load($this->dir);
    }
}
