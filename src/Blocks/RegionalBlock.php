<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\RegionalScraper;
use ElectionScraperVdA\Model\RegionalResult;
use ElectionScraperVdaPlugin\Blocks\Concerns\RendersPieCharts;

final class RegionalBlock extends AbstractElectionBlock
{
    use RendersPieCharts;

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

    /**
     * @param array<string,mixed> $attributes
     */
    protected function renderBody(string $sourceUrl, bool $enableCache, array $attributes): string
    {
        if ($sourceUrl === '') {
            return '';
        }

        $validatedUrl = filter_var($sourceUrl, FILTER_VALIDATE_URL);
        if ($validatedUrl === false) {
            return $this->renderErrorMessage(\__('L\'URL sorgente indicato non è valido.', 'election-scraper-vda'));
        }

        try {
            $rawResult = $this->fetchResult($validatedUrl, $enableCache);
        } catch (\Throwable $exception) {
            return $this->renderErrorMessage(
                \sprintf(
                    /* translators: %s error message. */
                    \__('Impossibile scaricare i dati elettorali: %s', 'election-scraper-vda'),
                    $exception->getMessage()
                )
            );
        }

        $results = $this->normalizeResults($rawResult);

        if (empty($results)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per queste elezioni regionali.', 'election-scraper-vda'));
        }

        $layout = isset($attributes['layout']) ? strtolower((string) $attributes['layout']) : 'detailed';
        if ($layout === 'chart') {
            return $this->renderChartLayout($results);
        }

        $sections = [];
        $sections[] = $this->renderSummary($results);
        $sections[] = $this->renderResultsTable($results, $validatedUrl);

        return implode('', array_filter($sections));
    }

    /**
     * @return RegionalResult[]
     */
    private function normalizeResults(mixed $raw): array
    {
        if ($raw instanceof RegionalResult) {
            return [$raw];
        }

        if (is_array($raw) && isset($raw['results']) && is_array($raw['results'])) {
            $raw = $raw['results'];
        }

        if (!is_array($raw)) {
            return [];
        }

        $results = [];
        foreach ($raw as $item) {
            if ($item instanceof RegionalResult) {
                $results[] = $item;
                continue;
            }

            if (is_array($item)) {
                $results[] = RegionalResult::fromArray($item);
            }
        }

        return $results;
    }

    /**
     * @param RegionalResult[] $results
     */
    private function renderSummary(array $results): string
    {
        $totalVotes = array_reduce($results, static fn (int $carry, RegionalResult $result): int => $carry + $result->voti, 0);
        $totalPercent = array_reduce($results, static fn (float $carry, RegionalResult $result): float => $carry + max(0.0, (float) $result->percentuale), 0.0);
        $totalContested = array_reduce($results, static fn (int $carry, RegionalResult $result): int => $carry + max(0, $result->votiContestati), 0);
        $totalSeats = array_reduce($results, static fn (int $carry, RegionalResult $result): int => $carry + max(0, $result->seggi), 0);
        $withSeats = array_filter($results, static fn (RegionalResult $result): bool => $result->seggi > 0);

        $items = [
            [\__('Voti totali', 'election-scraper-vda'), $this->formatInteger($totalVotes)],
            [\__('Percentuale complessiva', 'election-scraper-vda'), $this->formatFloat($totalPercent) . '%'],
            [\__('Seggi totali', 'election-scraper-vda'), $this->formatInteger($totalSeats)],
            [
                \__('Liste con seggi', 'election-scraper-vda'),
                sprintf(
                    '%s / %s',
                    $this->formatInteger(count($withSeats)),
                    $this->formatInteger(count($results))
                ),
            ],
        ];

        if ($totalContested > 0) {
            $items[] = [\__('Voti contestati', 'election-scraper-vda'), $this->formatInteger($totalContested)];
        }

        $cards = array_map(
            static function (array $item): string {
                return sprintf(
                    '<div class="election-scraper-vda-overview__item"><span class="election-scraper-vda-overview__label">%s</span><span class="election-scraper-vda-overview__value">%s</span></div>',
                    \esc_html($item[0]),
                    \esc_html($item[1])
                );
            },
            $items
        );

        return sprintf(
            '<section class="election-scraper-vda-overview">' .
            '<h4 class="election-scraper-vda-overview__title">%s</h4>' .
            '<div class="election-scraper-vda-overview__grid">%s</div>' .
            '</section>',
            \esc_html__('Riepilogo generale', 'election-scraper-vda'),
            implode('', $cards)
        );
    }

    /**
     * @param RegionalResult[] $results
     */
    private function renderResultsTable(array $results, string $sourceUrl): string
    {
        if (empty($results)) {
            return '';
        }

        $sorted = $results;
        usort($sorted, static fn (RegionalResult $a, RegionalResult $b): int => $a->compareByVotes($b));

        $headers = [
            \__('Lista', 'election-scraper-vda'),
            \__('Voti', 'election-scraper-vda'),
            \__('Percentuale voti', 'election-scraper-vda'),
            \__('Contestati', 'election-scraper-vda'),
            \__('Seggi', 'election-scraper-vda'),
        ];

        $rows = array_map(
            function (RegionalResult $result) use ($sourceUrl): string {
                $symbol = $this->renderListSymbol($result->simboloUrl, $sourceUrl, $result->nomeLista);

                return sprintf(
                    '<tr>' .
                    '<td class="election-scraper-vda-table__list">%s<span>%s</span></td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '</tr>',
                    $symbol,
                    \esc_html($result->nomeLista),
                    \esc_attr(\__('Voti', 'election-scraper-vda')),
                    \esc_html($this->formatInteger($result->voti)),
                    \esc_attr(\__('Percentuale voti', 'election-scraper-vda')),
                    \esc_html($this->formatFloat($result->percentuale) . '%'),
                    \esc_attr(\__('Contestati', 'election-scraper-vda')),
                    $result->votiContestati > 0 ? \esc_html($this->formatInteger($result->votiContestati)) : '—',
                    \esc_attr(\__('Seggi', 'election-scraper-vda')),
                    $result->seggi > 0 ? \esc_html($this->formatInteger($result->seggi)) : '—'
                );
            },
            $sorted
        );

        return sprintf(
            '<section class="election-scraper-vda-table-wrapper">' .
            '<h5 class="election-scraper-vda-table__heading">%s</h5>' .
            '<table class="election-scraper-vda-table election-scraper-vda-table--lists">' .
            '<thead><tr>%s</tr></thead>' .
            '<tbody>%s</tbody>' .
            '</table>' .
            '</section>',
            \esc_html__('Risultati liste', 'election-scraper-vda'),
            implode('', array_map(static fn (string $header): string => '<th>' . \esc_html($header) . '</th>', $headers)),
            implode('', $rows)
        );
    }

    /**
     * @param RegionalResult[] $results
     */
    private function renderChartLayout(array $results): string
    {
        $voteSegments = $this->buildVoteSegments($results);
        $seatSegments = $this->buildSeatSegments($results);

        $labelsForPalette = [];
        foreach ([$voteSegments, $seatSegments] as $collection) {
            foreach ($collection as $segment) {
                $labelsForPalette[] = $segment['label'];
            }
        }

    $sharedPalette = $this->buildColorPalette('regional', $labelsForPalette, 15000);

        if (!empty($sharedPalette)) {
            foreach ($voteSegments as &$segment) {
                if (isset($sharedPalette[$segment['label']])) {
                    $segment['color'] = $sharedPalette[$segment['label']];
                }
            }
            unset($segment);

            foreach ($seatSegments as &$segment) {
                if (isset($sharedPalette[$segment['label']])) {
                    $segment['color'] = $sharedPalette[$segment['label']];
                }
            }
            unset($segment);
        }

        if (empty($voteSegments) && empty($seatSegments)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare i grafici.', 'election-scraper-vda'));
        }

        $sections = [];

        if (!empty($voteSegments)) {
            $sections[] = $this->renderPieChart(
                $voteSegments,
                \__('Distribuzione percentuale dei voti', 'election-scraper-vda'),
                'regional-votes',
                \__('voti', 'election-scraper-vda')
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per il grafico dei voti.', 'election-scraper-vda'));
        }

        if (!empty($seatSegments)) {
            $sections[] = $this->renderPieChart(
                $seatSegments,
                \__('Distribuzione dei seggi', 'election-scraper-vda'),
                'regional-seats',
                \__('seggi', 'election-scraper-vda')
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per il grafico dei seggi.', 'election-scraper-vda'));
        }

        return '<div class="election-scraper-vda-chart-layout">' . implode('', $sections) . '</div>';
    }

    /**
     * @param RegionalResult[] $results
     * @return array<int,array{label:string,percent:float,value:?int}>
     */
    private function buildVoteSegments(array $results): array
    {
        $segments = [];
        foreach ($results as $result) {
            $percent = max(0.0, (float) $result->percentuale);
            if ($percent <= 0.0) {
                continue;
            }

            $segments[] = [
                'label' => $result->nomeLista !== '' ? $result->nomeLista : \__('Lista', 'election-scraper-vda'),
                'percent' => $percent,
                'value' => $this->normalizeChartValue($result->voti),
            ];
        }

        return $segments;
    }

    /**
     * @param RegionalResult[] $results
     * @return array<int,array{label:string,percent:float,value:?int}>
     */
    private function buildSeatSegments(array $results): array
    {
        $totalSeats = array_reduce($results, static fn (int $carry, RegionalResult $result): int => $carry + max(0, $result->seggi), 0);
        if ($totalSeats <= 0) {
            return [];
        }

        $segments = [];
        foreach ($results as $result) {
            if ($result->seggi <= 0) {
                continue;
            }

            $segments[] = [
                'label' => $result->nomeLista !== '' ? $result->nomeLista : \__('Lista', 'election-scraper-vda'),
                'percent' => ($result->seggi / $totalSeats) * 100,
                'value' => $this->normalizeChartValue($result->seggi),
            ];
        }

        return $segments;
    }

    private function renderListSymbol(?string $symbolUrl, string $sourceUrl, string $label): string
    {
        if ($symbolUrl === null || $symbolUrl === '') {
            return '';
        }

        $absolute = $this->absoluteUrl($symbolUrl, $sourceUrl);
        $safe = \esc_url($absolute);
        if ($safe === '') {
            return '';
        }

        return sprintf('<img src="%s" alt="%s" loading="lazy" />', $safe, \esc_attr($label));
    }
}
