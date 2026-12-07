<?php

namespace Bangpound\Bref\Bridge\Test\Command;

use Aws\Sdk;
use Bangpound\Bref\Bridge\Command\BrefLayersArnCommand;
use Composer\Console\Application;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(BrefLayersArnCommand::class)]
class BrefLayersArnCommandTest extends TestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        $command = new BrefLayersArnCommand(new Sdk());
        $command->setApplication(new Application());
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
}
