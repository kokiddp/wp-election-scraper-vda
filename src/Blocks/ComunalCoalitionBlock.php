<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\ComunalCoalitionScraper;
use ElectionScraperVdA\Model\ComunalCoalition;
use ElectionScraperVdA\Model\ComunalCoalitionResult;
use ElectionScraperVdA\Model\ComunalListDetail;
use ElectionScraperVdaPlugin\Blocks\Concerns\RendersPieCharts;

final class ComunalCoalitionBlock extends AbstractElectionBlock
{
    use RendersPieCharts;

    public function name(): string
    {
        return 'election-scraper-vda/comunal-coalition';
    }

    public function label(): string
    {
        return \__('Risultati coalizioni comunali (VdA)', 'election-scraper-vda');
    }

    public function description(): string
    {
        return \__('Evidenzia le coalizioni principali e di supporto per una elezione comunale valdostana.', 'election-scraper-vda');
    }

    public function icon(): string
    {
        return 'share-alt';
    }

    public function scraperClass(): string
    {
        return ComunalCoalitionScraper::class;
    }

    public function keywords(): array
    {
        return array_merge(parent::keywords(), [\__('coalizioni', 'election-scraper-vda')]);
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
            $result = $this->fetchResult($validatedUrl, $enableCache);
        } catch (\Throwable $exception) {
            return $this->renderErrorMessage(
                \sprintf(
                    /* translators: %s error message. */
                    \__('Impossibile scaricare i dati elettorali: %s', 'election-scraper-vda'),
                    $exception->getMessage()
                )
            );
        }

        if (!$result instanceof ComunalCoalitionResult) {
            return $this->renderErrorMessage(\__('Risposta inattesa dallo scraper.', 'election-scraper-vda'));
        }

        $layout = isset($attributes['layout']) ? strtolower((string) $attributes['layout']) : 'detailed';
        if ($layout === 'chart') {
            return $this->renderChartLayout($result);
        }

        $sections = [];
        $sections[] = $this->renderSummary($result);
        $sections[] = $this->renderCoalitionsTable($result, $validatedUrl);
        $sections[] = $this->renderListsTable($result, $validatedUrl);

        return implode('', array_filter($sections));
    }

    private function renderChartLayout(ComunalCoalitionResult $result): string
    {
        $coalitionSegments = $this->buildCoalitionSegments($result);
        $listSegments = $this->buildListSegments($result);
        $listToCoalition = $this->mapListsToCoalitions($result);

        if (!empty($listSegments) && !empty($coalitionSegments) && !empty($listToCoalition)) {
            $listSegments = $this->orderListSegmentsByCoalition($listSegments, $coalitionSegments, $listToCoalition);
        }

        $coalitionPalette = [];

        if (!empty($coalitionSegments)) {
            $paletteLabels = array_map(static fn (array $segment): string => $segment['label'], $coalitionSegments);
            $coalitionPalette = $this->buildColorPalette('coalitions', $paletteLabels);

            foreach ($coalitionSegments as &$segment) {
                if (isset($coalitionPalette[$segment['label']])) {
                    $segment['color'] = $coalitionPalette[$segment['label']];
                }
            }
            unset($segment);
        }

        if (!empty($coalitionPalette) && !empty($listSegments) && !empty($listToCoalition)) {
            $groupedIndices = [];

            foreach ($listSegments as $index => $segment) {
                $coalitionLabel = $listToCoalition[$segment['label']] ?? null;
                if ($coalitionLabel === null || !isset($coalitionPalette[$coalitionLabel])) {
                    continue;
                }

                $groupedIndices[$coalitionLabel][] = $index;
            }

            foreach ($groupedIndices as $coalitionLabel => $indices) {
                $baseColor = $coalitionPalette[$coalitionLabel] ?? null;
                if ($baseColor === null) {
                    continue;
                }

                $total = count($indices);
                foreach ($indices as $position => $segmentIndex) {
                    $listSegments[$segmentIndex]['color'] = $this->deriveRelatedColor($baseColor, $position, $total);
                }
            }
        }

        if (empty($coalitionSegments) && empty($listSegments)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare i grafici.', 'election-scraper-vda'));
        }

        $sections = [];

        if (!empty($coalitionSegments)) {
            $sections[] = $this->renderPieChart(
                $coalitionSegments,
                \__('Distribuzione percentuale per coalizione', 'election-scraper-vda'),
                'coalitions',
                \__('voti', 'election-scraper-vda')
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico delle coalizioni.', 'election-scraper-vda'));
        }

        if (!empty($listSegments)) {
            $sections[] = $this->renderPieChart(
                $listSegments,
                \__('Distribuzione percentuale per lista', 'election-scraper-vda'),
                'lists',
                \__('voti', 'election-scraper-vda')
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico delle liste.', 'election-scraper-vda'));
        }

        return '<div class="election-scraper-vda-chart-layout">' . implode('', $sections) . '</div>';
    }

    /**
     * @return array<int,array{label:string,percent:float,value:?int}>
     */
    private function buildCoalitionSegments(ComunalCoalitionResult $result): array
    {
        if (empty($result->coalizioni)) {
            return [];
        }

        $segments = [];
        foreach ($result->coalizioni as $coalition) {
            $percent = max(0.0, (float) $coalition->percentualeVoti);
            if ($percent <= 0.0) {
                continue;
            }

            $segments[] = [
                'label' => $this->formatCoalitionLabel($coalition),
                'percent' => $percent,
                'value' => $this->normalizeChartValue($coalition->votiTotali),
            ];
        }

        return $segments;
    }

    /**
     * @return array<int,array{label:string,percent:float,value:?int}>
     */
    private function buildListSegments(ComunalCoalitionResult $result): array
    {
        if (empty($result->listeDettaglio)) {
            return [];
        }

        $segments = [];
        foreach ($result->listeDettaglio as $detail) {
            $percent = max(0.0, (float) $detail->percentualeVoti);
            if ($percent <= 0.0) {
                continue;
            }

            $segments[] = [
                'label' => $detail->nomeLista !== '' ? $detail->nomeLista : \__('Lista', 'election-scraper-vda'),
                'percent' => $percent,
                'value' => $this->normalizeChartValue($detail->voti),
            ];
        }

        return $segments;
    }

    private function renderSummary(ComunalCoalitionResult $result): string
    {
        $result->ensureAffluenza();

        $items = [
            [\__('Elettori', 'election-scraper-vda'), $this->formatInteger($result->elettori)],
            [\__('Votanti', 'election-scraper-vda'), $this->formatInteger($result->votanti)],
            [\__('Affluenza', 'election-scraper-vda'), $this->formatFloat($result->affluenzaPercent) . '%'],
            [\__('Schede bianche', 'election-scraper-vda'), $this->formatInteger($result->schedeBianche)],
            [\__('Schede nulle', 'election-scraper-vda'), $this->formatInteger($result->schedeNulle)],
        ];

        $rows = array_map(
            static function (array $item): string {
                return sprintf(
                    '<div class="election-scraper-vda-overview__item"><span class="election-scraper-vda-overview__label">%s</span><span class="election-scraper-vda-overview__value">%s</span></div>',
                    \esc_html($item[0]),
                    \esc_html($item[1])
                );
            },
            $items
        );

        $heading = sprintf(
            '<h4 class="election-scraper-vda-overview__title">%s</h4>',
            \esc_html($result->nomeComune)
        );

        return sprintf(
            '<section class="election-scraper-vda-overview">%s<div class="election-scraper-vda-overview__grid">%s</div></section>',
            $heading,
            implode('', $rows)
        );
    }

    private function renderCoalitionsTable(ComunalCoalitionResult $result, string $sourceUrl): string
    {
        if (empty($result->coalizioni)) {
            return '';
        }

        $headers = [
            \__('Candidati', 'election-scraper-vda'),
            \__('Voti al sindaco', 'election-scraper-vda'),
            \__('Voti alle liste', 'election-scraper-vda'),
            \__('Voti totali', 'election-scraper-vda'),
            \__('Percentuale voti', 'election-scraper-vda'),
            \__('Contestati', 'election-scraper-vda'),
            \__('Seggi', 'election-scraper-vda'),
        ];

        $rows = array_map(
            function (ComunalCoalition $coalition) use ($sourceUrl): string {
                $candidates = sprintf(
                    '<span class="election-scraper-vda-table__primary">%s</span>%s%s',
                    \esc_html($coalition->sindaco),
                    $coalition->viceSindaco !== ''
                        ? '<span class="election-scraper-vda-table__secondary">' . \esc_html($coalition->viceSindaco) . '</span>'
                        : '',
                    $this->renderSymbols($coalition->simboliUrl, $sourceUrl)
                );

                return sprintf(
                    '<tr>' .
                    '<td>%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '</tr>',
                    $candidates,
                    \esc_attr(\__('Voti al sindaco', 'election-scraper-vda')),
                    \esc_html($this->formatInteger($coalition->votiEsclusivi)),
                    \esc_attr(\__('Voti alle liste', 'election-scraper-vda')),
                    \esc_html($this->formatInteger($coalition->votiLista)),
                    \esc_attr(\__('Voti totali', 'election-scraper-vda')),
                    \esc_html($this->formatInteger($coalition->votiTotali)),
                    \esc_attr(\__('Percentuale voti', 'election-scraper-vda')),
                    \esc_html($this->formatFloat($coalition->percentualeVoti) . '%'),
                    \esc_attr(\__('Contestati', 'election-scraper-vda')),
                    \esc_html($coalition->votiContestati > 0 ? $this->formatInteger($coalition->votiContestati) : '—'),
                    \esc_attr(\__('Seggi', 'election-scraper-vda')),
                    \esc_html($coalition->seggi > 0 ? $this->formatInteger($coalition->seggi) : '—')
                );
            },
            $result->coalizioni
        );

        return sprintf(
            '<section class="election-scraper-vda-table-wrapper">' .
            '<h5 class="election-scraper-vda-table__heading">%s</h5>' .
            '<table class="election-scraper-vda-table">' .
            '<thead><tr>%s</tr></thead>' .
            '<tbody>%s</tbody>' .
            '</table>' .
            '</section>',
            \esc_html__('Riepilogo coalizioni', 'election-scraper-vda'),
            implode('', array_map(
                static fn (string $header): string => '<th>' . \esc_html($header) . '</th>',
                $headers
            )),
            implode('', $rows)
        );
    }

    private function renderListsTable(ComunalCoalitionResult $result, string $sourceUrl): string
    {
        if (empty($result->listeDettaglio)) {
            return '';
        }

        $headers = [
            \__('Lista', 'election-scraper-vda'),
            \__('Voti', 'election-scraper-vda'),
            \__('Percentuale voti', 'election-scraper-vda'),
            \__('Contestati', 'election-scraper-vda'),
            \__('Seggi', 'election-scraper-vda'),
            \__('Preferenze', 'election-scraper-vda'),
        ];

        $rows = array_map(
            function (ComunalListDetail $detail) use ($sourceUrl): string {
                $symbol = $detail->simboloUrl ? $this->renderListSymbol($detail->simboloUrl, $sourceUrl, $detail->nomeLista) : '';
                $preferences = $detail->preferencesUrl ? $this->renderPreferencesLink($detail->preferencesUrl, $sourceUrl) : '—';

                return sprintf(
                    '<tr>' .
                    '<td class="election-scraper-vda-table__list">%s<span>%s</span></td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '<td data-title="%s">%s</td>' .
                    '</tr>',
                    $symbol,
                    \esc_html($detail->nomeLista),
                    \esc_attr(\__('Voti', 'election-scraper-vda')),
                    \esc_html($this->formatInteger($detail->voti)),
                    \esc_attr(\__('Percentuale voti', 'election-scraper-vda')),
                    \esc_html($this->formatFloat($detail->percentualeVoti) . '%'),
                    \esc_attr(\__('Contestati', 'election-scraper-vda')),
                    \esc_html($detail->votiContestati > 0 ? $this->formatInteger($detail->votiContestati) : '—'),
                    \esc_attr(\__('Seggi', 'election-scraper-vda')),
                    \esc_html($detail->seggi > 0 ? $this->formatInteger($detail->seggi) : '—'),
                    \esc_attr(\__('Preferenze', 'election-scraper-vda')),
                    $preferences
                );
            },
            $result->listeDettaglio
        );

        return sprintf(
            '<section class="election-scraper-vda-table-wrapper">' .
            '<h5 class="election-scraper-vda-table__heading">%s</h5>' .
            '<table class="election-scraper-vda-table election-scraper-vda-table--lists">' .
            '<thead><tr>%s</tr></thead>' .
            '<tbody>%s</tbody>' .
            '</table>' .
            '</section>',
            \esc_html__('Dettaglio liste', 'election-scraper-vda'),
            implode('', array_map(
                static fn (string $header): string => '<th>' . \esc_html($header) . '</th>',
                $headers
            )),
            implode('', $rows)
        );
    }

    private function formatCoalitionLabel(ComunalCoalition $coalition): string
    {
        return $coalition->sindaco !== '' ? $coalition->sindaco : \__('Coalizione', 'election-scraper-vda');
    }

    /**
     * @param array<int,array{label:string,percent:float,value:?int}> $listSegments
     * @param array<int,array{label:string,percent:float,value:?int,color?:string}> $coalitionSegments
     * @param array<string,string> $listToCoalition
     * @return array<int,array{label:string,percent:float,value:?int,color?:string}>
     */
    private function orderListSegmentsByCoalition(array $listSegments, array $coalitionSegments, array $listToCoalition): array
    {
        if (empty($listToCoalition)) {
            return $listSegments;
        }

        $coalitionOrder = array_map(static fn (array $segment): string => $segment['label'], $coalitionSegments);
        $grouped = [];
        foreach ($coalitionOrder as $label) {
            $grouped[$label] = [];
        }

        $unmatched = [];

        foreach ($listSegments as $segment) {
            $label = $segment['label'];
            $coalitionLabel = $listToCoalition[$label] ?? null;

            if ($coalitionLabel === null) {
                $unmatched[] = $segment;
                continue;
            }

            if (!array_key_exists($coalitionLabel, $grouped)) {
                $grouped[$coalitionLabel] = [];
            }

            $grouped[$coalitionLabel][] = $segment;
        }

        $ordered = [];
        foreach ($coalitionOrder as $label) {
            if (!empty($grouped[$label])) {
                foreach ($grouped[$label] as $segment) {
                    $ordered[] = $segment;
                }
                unset($grouped[$label]);
            }
        }

        if (!empty($grouped)) {
            foreach ($grouped as $segments) {
                foreach ($segments as $segment) {
                    $ordered[] = $segment;
                }
            }
        }

        if (!empty($unmatched)) {
            foreach ($unmatched as $segment) {
                $ordered[] = $segment;
            }
        }

        return array_values($ordered);
    }

    /**
     * @return array<string,string>
     */
    private function mapListsToCoalitions(ComunalCoalitionResult $result): array
    {
        $symbolToCoalition = [];

        foreach ($result->coalizioni as $coalition) {
            $label = $this->formatCoalitionLabel($coalition);
            if (empty($coalition->simboliUrl)) {
                continue;
            }

            foreach ($coalition->simboliUrl as $symbolUrl) {
                $key = $this->normalizeSymbolKey($symbolUrl);
                if ($key !== null && !isset($symbolToCoalition[$key])) {
                    $symbolToCoalition[$key] = $label;
                }
            }
        }

        if (empty($symbolToCoalition)) {
            return [];
        }

        $listToCoalition = [];

        foreach ($result->listeDettaglio as $detail) {
            if ($detail->simboloUrl === null) {
                continue;
            }

            $key = $this->normalizeSymbolKey($detail->simboloUrl);
            if ($key === null) {
                continue;
            }

            if (!isset($symbolToCoalition[$key])) {
                continue;
            }

            $label = $detail->nomeLista !== '' ? $detail->nomeLista : \__('Lista', 'election-scraper-vda');
            $listToCoalition[$label] = $symbolToCoalition[$key];
        }

        return $listToCoalition;
    }

    private function normalizeSymbolKey(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        $path = parse_url($trimmed, PHP_URL_PATH);
        if (is_string($path) && $path !== '') {
            $trimmed = $path;
        }

        $basename = strtolower(basename($trimmed));

        return $basename !== '' ? $basename : null;
    }

    /**
     * @param string[] $urls
     */
    private function renderSymbols(array $urls, string $sourceUrl): string
    {
        if (empty($urls)) {
            return '';
        }

        $items = array_map(function (string $url) use ($sourceUrl): string {
            $absolute = $this->absoluteUrl($url, $sourceUrl);
            $safe = \esc_url($absolute);
            if ($safe === '') {
                return '';
            }

            return sprintf('<img src="%s" alt="" loading="lazy" />', $safe);
        }, $urls);

        $items = array_filter($items);

        if (empty($items)) {
            return '';
        }

        return '<span class="election-scraper-vda-table__symbols">' . implode('', $items) . '</span>';
    }

    private function renderListSymbol(string $url, string $sourceUrl, string $label): string
    {
        $absolute = $this->absoluteUrl($url, $sourceUrl);
        $safe = \esc_url($absolute);
        if ($safe === '') {
            return '';
        }

        return sprintf('<img src="%s" alt="%s" loading="lazy" />', $safe, \esc_attr($label));
    }

    private function renderPreferencesLink(string $url, string $sourceUrl): string
    {
        $absolute = $this->absoluteUrl($url, $sourceUrl);
        $safe = \esc_url($absolute);

        if ($safe === '') {
            return '—';
        }

        return sprintf(
            '<a href="%s" target="_blank" rel="noopener" class="election-scraper-vda-table__preferences">%s</a>',
            $safe,
            \esc_html__('Visualizza', 'election-scraper-vda')
        );
    }
}
