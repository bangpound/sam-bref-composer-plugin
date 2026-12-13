<?php

namespace Bangpound\Bref\Bridge\Test\Command;

use Aws\Sdk;
use Bangpound\Bref\Bridge\Command\BrefLayersArnCommand;
use Composer\Console\Application;
use Composer\InstalledVersions;
use Composer\Plugin\PluginEvents;
use Composer\Plugin\PreCommandRunEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(BrefLayersArnCommand::class)]
class BrefLayersArnCommandTest extends TestCase
{
    private CommandTester $tester;

    private Application $application;

    protected function setUp(): void
    {
        $command = new BrefLayersArnCommand(new Sdk(['region' => 'eu-west-1']));
        $this->application = new Application();
        $command->setApplication($this->application);
        $this->tester = new CommandTester($command);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missingArguments(): iterable
    {
        yield 'no arguments' => [['--region' => 'us-east-1']];
        yield 'layer without version' => [['layer' => 'php-83', '--region' => 'us-east-1']];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('missingArguments')]
    public function testNonInteractiveRunRequiresLayerAndVersion(array $input): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough arguments');

        $this->tester->execute($input, ['interactive' => false]);
    }

    public function testNonInteractiveRunRequiresRegion(): void
    {
        $this->expectException(InvalidOptionException::class);
        $this->expectExceptionMessage('--region');

        $this->tester->execute(['layer' => 'php-84', 'version' => '42'], ['interactive' => false]);
    }

    public function testNonInteractiveRunPrintsLayerArn(): void
    {
        $exitCode = $this->tester->execute(
            ['layer' => 'arm-php-83', 'version' => '42', '--region' => 'eu-west-1'],
            ['interactive' => false],
        );

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            'arn:aws:lambda:eu-west-1:534081306603:layer:arm-php-83:42',
            trim($this->tester->getDisplay()),
        );
    }

    public function testInteractiveRunUsesLatestVersionForGivenLayerAndRegion(): void
    {
        $this->tester->execute(['layer' => 'php-84', '--region' => 'us-east-1']);

        $this->assertSame(
            'arn:aws:lambda:us-east-1:534081306603:layer:php-84:' . self::layerVersion('php-84', 'us-east-1'),
            self::lastLine($this->tester->getDisplay()),
        );
    }

    public function testInteractiveRunPromptsForArchitectureAndPhpVersion(): void
    {
        $this->tester->setInputs(['arm64', '83']);
        $this->tester->execute(['--region' => 'us-east-1']);

        $this->assertSame(
            'arn:aws:lambda:us-east-1:534081306603:layer:arm-php-83:' . self::layerVersion('arm-php-83', 'us-east-1'),
            self::lastLine($this->tester->getDisplay()),
        );
    }

    public function testInteractiveRunDefaultsRegionToSdkRegion(): void
    {
        $this->tester->setInputs(['']);
        $this->tester->execute(['layer' => 'php-84']);

        $this->assertSame(
            'arn:aws:lambda:eu-west-1:534081306603:layer:php-84:' . self::layerVersion('php-84', 'eu-west-1'),
            self::lastLine($this->tester->getDisplay()),
        );
    }

    public function testInteractiveFpmPromptsResolveToBaseLayerAndExplainRuntime(): void
    {
        $this->tester->setInputs(['arm64', '84']);
        $this->tester->execute(['--fpm' => true, '--region' => 'us-east-1'], ['capture_stderr_separately' => true]);

        $this->assertSame(
            'arn:aws:lambda:us-east-1:534081306603:layer:arm-php-84:' . self::layerVersion('arm-php-84', 'us-east-1'),
            self::lastLine($this->tester->getDisplay()),
        );
        $this->assertStringContainsString('BREF_RUNTIME=Bref\FpmRuntime\Main', self::flatten($this->tester->getErrorOutput()));
    }

    public function testInteractiveConsolePromptsForPhpVersionAndExplainsRuntime(): void
    {
        $this->tester->setInputs(['x86_64', '84']);
        $this->tester->execute(['--console' => true, '--region' => 'us-east-1'], ['capture_stderr_separately' => true]);

        $this->assertSame(
            'arn:aws:lambda:us-east-1:534081306603:layer:php-84:' . self::layerVersion('php-84', 'us-east-1'),
            self::lastLine($this->tester->getDisplay()),
        );
        $this->assertStringContainsString('BREF_RUNTIME=Bref\ConsoleRuntime\Main', self::flatten($this->tester->getErrorOutput()));
    }

    public function testInteractiveBareConsoleLayerPromptsForPhpVersion(): void
    {
        $this->tester->setInputs(['x86_64', '83']);
        $this->tester->execute(['layer' => 'console', '--region' => 'us-east-1'], ['capture_stderr_separately' => true]);

        $this->assertSame(
            'arn:aws:lambda:us-east-1:534081306603:layer:php-83:' . self::layerVersion('php-83', 'us-east-1'),
            self::lastLine($this->tester->getDisplay()),
        );
        $this->assertStringContainsString('BREF_RUNTIME=Bref\ConsoleRuntime\Main', self::flatten($this->tester->getErrorOutput()));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function runtimeSuffixedLayers(): iterable
    {
        yield 'fpm' => ['php-84-fpm', 'php-84', 'Bref\FpmRuntime\Main'];
        yield 'arm fpm' => ['arm-php-84-fpm', 'arm-php-84', 'Bref\FpmRuntime\Main'];
        yield 'console' => ['php-83-console', 'php-83', 'Bref\ConsoleRuntime\Main'];
        yield 'arm console' => ['arm-php-83-console', 'arm-php-83', 'Bref\ConsoleRuntime\Main'];
    }

    #[DataProvider('runtimeSuffixedLayers')]
    public function testRuntimeSuffixedLayerResolvesToBaseLayer(string $given, string $layer, string $runtime): void
    {
        $this->tester->execute(
            ['layer' => $given, 'version' => '42', '--region' => 'eu-west-1'],
            ['interactive' => false, 'capture_stderr_separately' => true],
        );

        $this->assertSame("arn:aws:lambda:eu-west-1:534081306603:layer:$layer:42", trim($this->tester->getDisplay()));
        $this->assertStringContainsString("BREF_RUNTIME=$runtime", self::flatten($this->tester->getErrorOutput()));
    }

    public function testPlainLayerPrintsNoRuntimeNote(): void
    {
        $this->tester->execute(
            ['layer' => 'php-84', 'version' => '42', '--region' => 'eu-west-1'],
            ['interactive' => false, 'capture_stderr_separately' => true],
        );

        $this->assertSame('', $this->tester->getErrorOutput());
    }

    public function testNonInteractiveBareConsoleLayerIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Bref 3');

        $this->tester->execute(
            ['layer' => 'console', 'version' => '42', '--region' => 'eu-west-1'],
            ['interactive' => false],
        );
    }

    public function testFpmAndConsoleTogetherAreRejected(): void
    {
        $this->expectException(InvalidOptionException::class);

        $this->tester->execute(
            ['layer' => 'php-84', 'version' => '42', '--region' => 'eu-west-1', '--fpm' => true, '--console' => true],
            ['interactive' => false],
        );
    }

    public function testComposerPreCommandRunEventIsDispatched(): void
    {
        $dispatched = [];
        $composer = $this->application->getComposer();
        $composer->getEventDispatcher()->addListener(
            PluginEvents::PRE_COMMAND_RUN,
            static function (PreCommandRunEvent $event) use (&$dispatched): void {
                $dispatched[] = $event->getCommand();
            },
        );

        $this->tester->execute(
            ['layer' => 'php-84', 'version' => '42', '--region' => 'eu-west-1'],
            ['interactive' => false],
        );

        $this->assertSame(['bref:layers:arn'], $dispatched);
    }

    private static function layerVersion(string $layer, string $region): string
    {
        $file = InstalledVersions::getInstallPath('bref/bref') . '/layers.json';
        $layers = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($layers);
        self::assertIsArray($layers[$layer]);
        self::assertIsScalar($layers[$layer][$region]);

        return (string) $layers[$layer][$region];
    }

    private static function lastLine(string $display): string
    {
        $lines = array_filter(array_map('trim', explode("\n", $display)));

        return (string) end($lines);
    }

    /**
     * SymfonyStyle wraps notes; join lines so assertions don't depend on terminal width.
     */
    private static function flatten(string $output): string
    {
        return (string) preg_replace('/\s*\n\s*(?:!\s*)?/', '', $output);
    }
}
