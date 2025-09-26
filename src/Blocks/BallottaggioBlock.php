<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\BallottaggioScraper;

final class BallottaggioBlock extends AbstractElectionBlock
{
    public function name(): string
    {
        return 'election-scraper-vda/ballottaggio';
    }

    public function label(): string
    {
        return \__('Risultati ballottaggio (VdA)', 'election-scraper-vda');
    }

    public function description(): string
    {
        return \__('Mostra il confronto tra i candidati al ballottaggio nei comuni valdostani.', 'election-scraper-vda');
    }

    public function icon(): string
    {
        return 'analytics';
    }

    public function scraperClass(): string
    {
        return BallottaggioScraper::class;
    }

    public function keywords(): array
    {
        return array_merge(parent::keywords(), [\__('ballottaggio', 'election-scraper-vda')]);
    }
}
