<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdA\BallottaggioScraper;
use ElectionScraperVdA\Model\BallottaggioCandidate;
use ElectionScraperVdA\Model\BallottaggioResult;
use ElectionScraperVdaPlugin\Blocks\Concerns\RendersPieCharts;

final class BallottaggioBlock extends AbstractElectionBlock
{
    use RendersPieCharts;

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

        if (!$result instanceof BallottaggioResult) {
            return $this->renderErrorMessage(\__('Risposta inattesa dallo scraper.', 'election-scraper-vda'));
        }

        $layout = isset($attributes['layout']) ? strtolower((string) $attributes['layout']) : 'detailed';
        if ($layout === 'chart') {
            return $this->renderChartLayout($result);
        }

        $sections = [];
        $sections[] = $this->renderSummary($result);
        $sections[] = $this->renderCandidates($result, $validatedUrl);

        return implode('', array_filter($sections));
    }

    private function renderSummary(BallottaggioResult $result): string
    {
        $result->ensureAffluenza();

        $winner = $result->getCandidatoVincitore();
        $items = [
            [\__('Comune', 'election-scraper-vda'), $result->nomeComune !== '' ? $result->nomeComune : \__('Comune sconosciuto', 'election-scraper-vda')],
            [\__('Elettori', 'election-scraper-vda'), $this->formatInteger($result->elettori)],
            [\__('Votanti', 'election-scraper-vda'), $this->formatInteger($result->votanti)],
            [\__('Affluenza', 'election-scraper-vda'), $this->formatFloat($result->affluenzaPercent) . '%'],
            [\__('Schede scrutinate', 'election-scraper-vda'), sprintf('%s (%s%%)', $this->formatInteger($result->schedeScrutinate), $this->formatFloat($result->schedeScrutinatePercent))],
            [\__('Schede bianche', 'election-scraper-vda'), sprintf('%s (%s%%)', $this->formatInteger($result->schedeBianche), $this->formatFloat($result->schedeBianchePercent))],
            [\__('Schede nulle', 'election-scraper-vda'), sprintf('%s (%s%%)', $this->formatInteger($result->schedeNulle), $this->formatFloat($result->schedeNullePercent))],
        ];

        if ($result->isBallottaggioCompleto()) {
            $items[] = [\__('Margine di vittoria (voti)', 'election-scraper-vda'), $this->formatInteger($result->getMargineVittoria())];
            $items[] = [\__('Margine di vittoria (%)', 'election-scraper-vda'), $this->formatFloat($result->getMargineVittoriaPercent()) . '%'];
        }

        if ($winner instanceof BallottaggioCandidate) {
            $items[] = [
                \__('Sindaco eletto', 'election-scraper-vda'),
                $winner->getNomeCompleto(),
            ];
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
            \esc_html__('Riepilogo ballottaggio', 'election-scraper-vda'),
            implode('', $cards)
        );
    }

    private function renderCandidates(BallottaggioResult $result, string $sourceUrl): string
    {
        if (empty($result->candidati)) {
            return $this->renderErrorMessage(\__('Nessun candidato disponibile per questo ballottaggio.', 'election-scraper-vda'));
        }

        $winner = $result->getCandidatoVincitore();

        $cards = array_map(
            function (BallottaggioCandidate $candidate) use ($winner, $sourceUrl): string {
                $isWinner = $winner && $candidate === $winner;
                $classes = ['election-scraper-vda-runoff__card'];
                $badgeAttr = '';
                if ($isWinner) {
                    $classes[] = 'election-scraper-vda-runoff__card--winner';
                    $badgeAttr = ' data-badge="' . \esc_attr(\__('Vincitore', 'election-scraper-vda')) . '"';
                }

                $symbol = $candidate->simboloUrl !== ''
                    ? $this->renderSymbol($candidate->simboloUrl, $sourceUrl, $candidate->nomeLista ?: $candidate->getNomeCompleto())
                    : '';

                $meta = [];
                if ($candidate->nomeLista !== '') {
                    $meta[] = sprintf('<span class="election-scraper-vda-runoff__meta-item">%s</span>', \esc_html($candidate->nomeLista));
                }
                if ($candidate->viceSindaco !== '') {
                    $meta[] = sprintf('<span class="election-scraper-vda-runoff__meta-item">%s: %s</span>', \esc_html__('Vice sindaco', 'election-scraper-vda'), \esc_html($candidate->viceSindaco));
                }

                $contestati = $candidate->votiContestati > 0
                    ? \esc_html($this->formatInteger($candidate->votiContestati))
                    : '—';

                return sprintf(
                    '<article class="%s"%s>' .
                    '<header class="election-scraper-vda-runoff__header">%s<h5 class="election-scraper-vda-runoff__name">%s</h5>%s</header>' .
                    '<dl class="election-scraper-vda-runoff__stats">' .
                    '<div><dt>%s</dt><dd>%s</dd></div>' .
                    '<div><dt>%s</dt><dd>%s%%</dd></div>' .
                    '<div><dt>%s</dt><dd>%s</dd></div>' .
                    '</dl>' .
                    '</article>',
                    \esc_attr(implode(' ', $classes)),
                    $badgeAttr,
                    $symbol,
                    \esc_html($candidate->sindaco),
                    !empty($meta) ? '<p class="election-scraper-vda-runoff__meta">' . implode('<span class="election-scraper-vda-runoff__meta-sep">·</span>', $meta) . '</p>' : '',
                    \esc_html__('Voti', 'election-scraper-vda'),
                    \esc_html($this->formatInteger($candidate->voti)),
                    \esc_html__('Percentuale voti', 'election-scraper-vda'),
                    \esc_html($this->formatFloat($candidate->percentualeVoti)),
                    \esc_html__('Contestati', 'election-scraper-vda'),
                    $contestati
                );
            },
            $result->candidati
        );

        return sprintf(
            '<section class="election-scraper-vda-runoff">' .
            '<h5 class="election-scraper-vda-runoff__heading">%s</h5>' .
            '<div class="election-scraper-vda-runoff__grid">%s</div>' .
            '</section>',
            \esc_html__('Confronto candidati', 'election-scraper-vda'),
            implode('', $cards)
        );
    }

    private function renderSymbol(string $url, string $sourceUrl, string $label): string
    {
        $absolute = $this->absoluteUrl($url, $sourceUrl);
        $safe = \esc_url($absolute);
        if ($safe === '') {
            return '';
        }

        return sprintf('<img class="election-scraper-vda-runoff__symbol" src="%s" alt="%s" loading="lazy" />', $safe, \esc_attr($label));
    }

    private function renderChartLayout(BallottaggioResult $result): string
    {
        if (empty($result->candidati)) {
            return $this->renderErrorMessage(\__('Nessun candidato disponibile per questo ballottaggio.', 'election-scraper-vda'));
        }

        $segments = [];
        foreach ($result->candidati as $candidate) {
            $percent = max(0.0, (float) $candidate->percentualeVoti);
            if ($percent <= 0.0) {
                continue;
            }

            $segments[] = [
                'label' => $candidate->sindaco !== '' ? $candidate->sindaco : \__('Candidato', 'election-scraper-vda'),
                'percent' => $percent,
                'value' => $this->normalizeChartValue($candidate->voti),
            ];
        }

        if (empty($segments)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico.', 'election-scraper-vda'));
        }

        return '<div class="election-scraper-vda-chart-layout">' .
            $this->renderPieChart(
                $segments,
                \__('Ripartizione voti ballottaggio', 'election-scraper-vda'),
                'runoff-votes',
                \__('voti', 'election-scraper-vda')
            ) .
            '</div>';
    }
}
