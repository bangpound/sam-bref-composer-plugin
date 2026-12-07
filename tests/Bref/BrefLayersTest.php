<?php

namespace Bangpound\Bref\Bridge\Test\Bref;

use Bangpound\Bref\Bridge\Bref\BrefLayers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testIntegerVersionsAreReturnedAsStrings(): void
    {
        file_put_contents($this->dir . '/layers.json', '{"php-85":{"us-east-1":23}}');

        $this->assertSame(['php-85' => ['us-east-1' => '23']], BrefLayers::load($this->dir));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedLayerFiles(): iterable
    {
        yield 'top level is a list' => ['[1, 2]'];
        yield 'top level is a scalar' => ['23'];
        yield 'regions is not an object' => ['{"php-85": 23}'];
        yield 'version is not a scalar' => ['{"php-85": {"us-east-1": [23]}}'];
    }

    #[DataProvider('malformedLayerFiles')]
    public function testMalformedLayersFileThrows(string $json): void
    {
        file_put_contents($this->dir . '/layers.json', $json);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('layers.json');

        BrefLayers::load($this->dir);
    }
}
