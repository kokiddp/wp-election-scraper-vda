<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\ComunalScraper;

final class ComunalBlock extends AbstractElectionBlock
{
    public function name(): string
    {
        return 'election-scraper-vda/comunal';
    }

    public function label(): string
    {
        return \__('Risultati elezioni comunali (VdA)', 'election-scraper-vda');
    }

    public function description(): string
    {
        return \__('Mostra i risultati dettagliati delle elezioni comunali per un comune della Valle d\'Aosta.', 'election-scraper-vda');
    }

    public function icon(): string
    {
        return 'groups';
    }

    public function scraperClass(): string
    {
        return ComunalScraper::class;
    }

    public function keywords(): array
    {
        return array_merge(parent::keywords(), [\__('comunali', 'election-scraper-vda')]);
    }
}
