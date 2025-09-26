<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\ComunalCoalitionScraper;
use ElectionScraperVdA\Model\ComunalCoalition;
use ElectionScraperVdA\Model\ComunalCoalitionResult;
use ElectionScraperVdA\Model\ComunalListDetail;

final class ComunalCoalitionBlock extends AbstractElectionBlock
{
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

        if (empty($coalitionSegments) && empty($listSegments)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare i grafici.', 'election-scraper-vda'));
        }

        $sections = [];

        if (!empty($coalitionSegments)) {
            $sections[] = $this->renderPieChart(
                $coalitionSegments,
                \__('Distribuzione percentuale per coalizione', 'election-scraper-vda'),
                'coalitions'
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico delle coalizioni.', 'election-scraper-vda'));
        }

        if (!empty($listSegments)) {
            $sections[] = $this->renderPieChart(
                $listSegments,
                \__('Distribuzione percentuale per lista', 'election-scraper-vda'),
                'lists'
            );
        } else {
            $sections[] = $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico delle liste.', 'election-scraper-vda'));
        }

        return '<div class="election-scraper-vda-chart-layout">' . implode('', $sections) . '</div>';
    }

    /**
     * @return array<int,array{label:string,percent:float,votes:?int}>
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
                'label' => $coalition->sindaco !== '' ? $coalition->sindaco : \__('Coalizione', 'election-scraper-vda'),
                'percent' => $percent,
                'votes' => $this->normalizeVotes($coalition->votiTotali),
            ];
        }

        return $segments;
    }

    /**
     * @return array<int,array{label:string,percent:float,votes:?int}>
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
                'votes' => $this->normalizeVotes($detail->voti),
            ];
        }

        return $segments;
    }

    /**
     * @param array<int,array{label:string,percent:float,votes:?int}> $segments
     */
    private function renderPieChart(array $segments, string $title, string $chartSlug): string
    {
        $totalPercent = array_reduce(
            $segments,
            static fn (float $carry, array $segment): float => $carry + $segment['percent'],
            0.0
        );

        if ($totalPercent <= 0.0) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico.', 'election-scraper-vda'));
        }

        $palette = [
            '#8e44ad', '#3498db', '#27ae60', '#f39c12', '#c0392b', '#16a085',
            '#2c3e50', '#d35400', '#7f8c8d', '#2980b9', '#e74c3c', '#9b59b6',
            '#1abc9c', '#34495e', '#e67e22', '#2ecc71', '#e84393', '#6c5ce7',
        ];

        $centerX = 110;
        $centerY = 110;
        $radius = 100;
        $viewBox = '0 0 220 220';
        $currentAngle = -\pi() / 2;
        $usedFraction = 0.0;
        $paths = [];
        $legendItems = [];
        $chartId = 'esvda_chart_' . $chartSlug . '_' . uniqid();
        $segmentCount = count($segments);

        foreach ($segments as $index => $segment) {
            $remaining = max(0.0, 1.0 - $usedFraction);
            if ($remaining <= 0.0 && $index < $segmentCount - 1) {
                continue;
            }

            $fraction = $totalPercent > 0.0 ? max(0.0, $segment['percent'] / $totalPercent) : 0.0;

            if ($index === $segmentCount - 1) {
                $fraction = max(0.0, 1.0 - $usedFraction);
            } else {
                $fraction = min($fraction, $remaining);
                $usedFraction += $fraction;
            }

            if ($fraction <= 0.0) {
                continue;
            }

            $angle = 2 * \pi() * $fraction;
            $endAngle = $currentAngle + $angle;

            $startX = $centerX + $radius * \cos($currentAngle);
            $startY = $centerY + $radius * \sin($currentAngle);
            $endX = $centerX + $radius * \cos($endAngle);
            $endY = $centerY + $radius * \sin($endAngle);
            $largeArcFlag = $angle > \pi() ? 1 : 0;

            $color = $palette[$index % count($palette)];

            $pathD = sprintf(
                'M %.4f %.4f L %.4f %.4f A %d %d 0 %d 1 %.4f %.4f Z',
                $centerX,
                $centerY,
                $startX,
                $startY,
                $radius,
                $radius,
                $largeArcFlag,
                $endX,
                $endY
            );

            $paths[] = sprintf(
                '<path d="%s" fill="%s" stroke="#ffffff" stroke-width="1"></path>',
                $pathD,
                \esc_attr($color)
            );

            $percentText = $this->formatFloat($segment['percent']);
            $percentSpan = sprintf(
                '<span class="election-scraper-vda-chart__percent">%s%%</span>',
                \esc_html($percentText)
            );

            $votesSpan = '';
            if ($segment['votes'] !== null) {
                $votesSpan = sprintf(
                    '<span class="election-scraper-vda-chart__votes">%s %s</span>',
                    \esc_html($this->formatInteger((int) $segment['votes'])),
                    \esc_html__('voti', 'election-scraper-vda')
                );
            }

            $legendItems[] = sprintf(
                '<li class="election-scraper-vda-chart__legend-item">' .
                '<span class="election-scraper-vda-chart__chip" style="background:%1$s"></span>' .
                '<span class="election-scraper-vda-chart__legend-text"><span class="election-scraper-vda-chart__label">%2$s</span><span class="election-scraper-vda-chart__meta">%3$s%4$s</span></span>' .
                '</li>',
                \esc_attr($color),
                \esc_html($segment['label']),
                $percentSpan,
                $votesSpan
            );

            $currentAngle = $endAngle;
        }

        if (empty($paths)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico.', 'election-scraper-vda'));
        }

        $svg = sprintf(
            '<svg class="election-scraper-vda-chart__svg" viewBox="%1$s" role="img" aria-labelledby="%2$s-title">' .
            '<title id="%2$s-title">%3$s</title>' .
            '<circle cx="%4$d" cy="%5$d" r="%6$d" fill="#f7f7f7"></circle>%7$s' .
            '</svg>',
            $viewBox,
            \esc_attr($chartId),
            \esc_html($title),
            $centerX,
            $centerY,
            $radius,
            implode('', $paths)
        );

        return sprintf(
            '<section class="election-scraper-vda-chart">' .
            '<h4 class="election-scraper-vda-chart__title">%s</h4>' .
            '<figure class="election-scraper-vda-chart__figure">%s<figcaption class="election-scraper-vda-chart__caption"><ul class="election-scraper-vda-chart__legend">%s</ul></figcaption></figure>' .
            '</section>',
            \esc_html($title),
            $svg,
            implode('', $legendItems)
        );
    }

    private function normalizeVotes(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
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
