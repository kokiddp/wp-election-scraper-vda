<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\RegionalScraper;

final class RegionalBlock extends AbstractElectionBlock
{
    public function name(): string
    {
        return 'election-scraper-vda/regional';
    }

    public function label(): string
    {
        return \__('Risultati elezioni regionali (VdA)', 'election-scraper-vda');
    }

    public function description(): string
    {
        return \__('Mostra i risultati delle elezioni regionali della Valle d\'Aosta con liste, voti e seggi.', 'election-scraper-vda');
    }

    public function icon(): string
    {
        return 'chart-bar';
    }

    public function scraperClass(): string
    {
        return RegionalScraper::class;
    }

    public function keywords(): array
    {
        return array_merge(parent::keywords(), [\__('regionali', 'election-scraper-vda')]);
    }
}
