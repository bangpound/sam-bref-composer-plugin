<?php

namespace Bangpound\Bref\Bridge\Command;

use Aws\Sdk;
use Bangpound\Bref\Bridge\Bref\BrefLayers;
use Composer\InstalledVersions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Composer\Command\BaseCommand;

class BrefLayersArnCommand extends BaseCommand
{
    private const RUNTIMES = [
        'fpm' => 'Bref\\FpmRuntime\\Main',
        'console' => 'Bref\\ConsoleRuntime\\Main',
    ];

    /**
     * Bref 3 has one layer per PHP version; FPM and console are selected with BREF_RUNTIME.
     *
     * @var 'fpm'|'console'|null
     */
    private ?string $runtime = null;

    public function __construct(private readonly Sdk $sdk)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('bref:layers:arn')
            ->addOption('architecture', 'a', InputOption::VALUE_REQUIRED)
            ->addOption('region', 'r', InputOption::VALUE_REQUIRED)
            ->addOption('fpm', null, InputOption::VALUE_NONE)
            ->addOption('console', null, InputOption::VALUE_NONE)
            ->addArgument('layer', InputArgument::REQUIRED)
            ->addArgument('version', InputArgument::REQUIRED)
            ->addOption('all')
        ;
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        parent::initialize($input, $output);

        $fpm = $input->getOption('fpm') === true;
        $console = $input->getOption('console') === true;
        if ($fpm && $console) {
            throw new InvalidOptionException('The "--fpm" and "--console" options cannot be combined.');
        }
        $this->runtime = $fpm ? 'fpm' : ($console ? 'console' : null);

        $layer = self::optionalString($input->getArgument('layer'));
        if ($layer !== null && preg_match('#^((?:arm-)?php-\d+)-(fpm|console)$#', $layer, $matches)) {
            $this->runtime ??= $matches[2] === 'fpm' ? 'fpm' : 'console';
            $input->setArgument('layer', $matches[1]);
        } elseif ($layer === 'console') {
            if (!$input->isInteractive()) {
                throw new InvalidArgumentException('Bref 3 has no separate "console" layer: pass the PHP layer (e.g. "php-84") with --console.');
            }
            $this->runtime ??= 'console';
            $input->setArgument('layer', null);
        }
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $io = new SymfonyStyle($input, $output);

        $layers = BrefLayers::load(
            InstalledVersions::getInstallPath('bref/bref')
                ?? throw new \RuntimeException('Package bref/bref has no install path.'),
        );

        $layer = self::optionalString($input->getArgument('layer'));

        if ($layer === null) {
            $versions = array_filter(array_values(array_unique(array_filter(array_map(
                static fn(string $name): string => preg_replace('#^(?:arm-)?php-(\d+)(?:-fpm)?$#', '$1', $name) ?? $name,
                array_keys($layers),
            )))), static fn(string $version): bool => $version !== 'console');

            $architecture = self::optionalString($input->getOption('architecture'));
            if ($architecture === null) {
                $architecture = self::answer($io->choice('Select the arch', ['arm64', 'x86_64'], 'x86_64'));
                $input->setOption('architecture', $architecture);
            }
            $layer = $architecture === 'arm64' ? 'arm-' : '';
            $layer .= 'php-';
            $layer .= self::answer($io->choice('Select the PHP version', $versions, default: '83'));
            $input->setArgument('layer', $layer);
        }

        $region = self::optionalString($input->getOption('region'));
        if ($region === null) {
            $regions = array_unique(array_merge(...array_map(
                static fn(array $regions): array => array_keys($regions),
                array_values($layers),
            )));

            $defaultRegion = $this->sdk->createSts()->getRegion();

            $region = self::answer($io->choice('Select the region', $regions, default: $defaultRegion));
            $input->setOption('region', $region);
        }

        if (self::optionalString($input->getArgument('version')) === null) {
            $input->setArgument('version', $layers[$layer][$region]);
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $region = self::optionalString($input->getOption('region'))
            ?? throw new InvalidOptionException('The "--region" option is required.');
        $layer = self::optionalString($input->getArgument('layer'))
            ?? throw new InvalidArgumentException('The "layer" argument is required.');
        $version = self::optionalString($input->getArgument('version'))
            ?? throw new InvalidArgumentException('The "version" argument is required.');

        $io->writeln(implode(':', [
            'arn' => 'arn',
            'partition' => 'aws',
            'service' => 'lambda',
            'region' => $region,
            'account_id' => '534081306603',
            'resource' => 'layer:' . $layer . ':' . $version,
        ]));

        if ($this->runtime !== null) {
            $io->getErrorStyle()->note(sprintf(
                'Bref 3 runs %s from the base PHP layer. Set BREF_RUNTIME=%s on the function.',
                $this->runtime === 'fpm' ? 'PHP-FPM' : 'console commands',
                self::RUNTIMES[$this->runtime],
            ));
        }

        return Command::SUCCESS;
    }

    /**
     * Console input values are untyped; treat anything but a non-empty string as "not given".
     */
    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function answer(mixed $answer): string
    {
        return is_string($answer) ? $answer : throw new \UnexpectedValueException('Expected a string answer.');
    }
}
