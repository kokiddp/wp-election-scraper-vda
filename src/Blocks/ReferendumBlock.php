<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\ReferendumScraper;

final class ReferendumBlock extends AbstractElectionBlock
{
    public function name(): string
    {
        return 'election-scraper-vda/referendum';
    }

    public function label(): string
    {
        return \__('Risultati referendum (VdA)', 'election-scraper-vda');
    }

    public function description(): string
    {
        return \__('Mostra i risultati del referendum pubblicati dalla Regione Autonoma Valle d\'Aosta.', 'election-scraper-vda');
    }

    public function icon(): string
    {
        return 'chart-pie';
    }

    public function scraperClass(): string
    {
        return ReferendumScraper::class;
    }

    public function keywords(): array
    {
        return array_merge(parent::keywords(), [\__('referendum', 'election-scraper-vda')]);
    }
}
