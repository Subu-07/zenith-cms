<?php

declare(strict_types=1);

namespace Zenith\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Zenith\Extension\Marketplace\MarketplaceException;
use Zenith\Extension\Marketplace\PackageBuilder;
use Zenith\Zenith;

#[AsCommand(name: 'zenith:package', description: 'Zip a theme or plugin for the marketplace and print its registry entry')]
final class PackageCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The theme or plugin folder, e.g. themes/my-theme')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Folder to write the zip to', 'dist')
            ->addOption('download-url', null, InputOption::VALUE_REQUIRED, 'Where the zip will be downloaded from (https), for the registry entry');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $input->getArgument('path');
        $outputDirectory = $input->getOption('output');
        $download = $input->getOption('download-url');

        try {
            $package = PackageBuilder::build(is_string($path) ? $path : '', is_string($outputDirectory) ? $outputDirectory : 'dist');
        } catch (MarketplaceException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Packed %s %s %s into %s (%s bytes).', $package['type'], $package['name'], $package['version'], $package['file'], number_format($package['size'])));
        $io->writeln('SHA-256: ' . $package['sha256']);
        $io->newLine();
        $io->writeln(sprintf('Registry entry (items/%ss/%s.json in the zenith-marketplace repository):', $package['type'], $package['name']));

        $entry = [
            'title' => $package['title'],
            'description' => $package['description'],
            'author' => $package['author'],
            'homepage' => 'https://',
            'license' => 'MIT',
            'tags' => [],
            'version' => $package['version'],
            'zenith' => Zenith::VERSION,
            'download' => is_string($download) && $download !== '' ? $download : 'https://.../' . basename($package['file']),
            'sha256' => $package['sha256'],
            'released' => date('Y-m-d'),
        ];
        $io->writeln((string) json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return Command::SUCCESS;
    }
}
