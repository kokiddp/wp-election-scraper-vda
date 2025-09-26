<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks\Concerns;

/**
 * Shared logic to render circular pie charts for election blocks.
 */
trait RendersPieCharts
{
    /**
     * @param array<int,array{label:string,percent:float,value:?int}> $segments
     */
    protected function renderPieChart(array $segments, string $title, string $chartSlug, ?string $valueLabel = null): string
    {
        if (empty($segments)) {
            return $this->renderErrorMessage(\__('Nessun dato disponibile per generare il grafico.', 'election-scraper-vda'));
        }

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
        $label = $valueLabel ?? \__('voti', 'election-scraper-vda');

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

            $tooltipParts = [
                $segment['label'],
                sprintf('%s%%', $this->formatFloat($segment['percent']))
            ];

            if ($segment['value'] !== null) {
                $tooltipParts[] = sprintf(
                    '%s %s',
                    $this->formatInteger((int) $segment['value']),
                    $label
                );
            }

            $tooltipText = implode(' — ', $tooltipParts);

            $paths[] = sprintf(
                '<path class="election-scraper-vda-chart__segment" d="%s" fill="%s" stroke="#ffffff" stroke-width="1" data-tooltip="%s"><title>%s</title></path>',
                $pathD,
                \esc_attr($color),
                \esc_attr($tooltipText),
                \esc_html($tooltipText)
            );

            $percentText = $this->formatFloat($segment['percent']);
            $percentSpan = sprintf(
                '<span class="election-scraper-vda-chart__percent">%s%%</span>',
                \esc_html($percentText)
            );

            $valueSpan = '';
            if ($segment['value'] !== null) {
                $valueSpan = sprintf(
                    '<span class="election-scraper-vda-chart__metric">%s %s</span>',
                    \esc_html($this->formatInteger((int) $segment['value'])),
                    \esc_html($label)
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
                $valueSpan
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

    protected function normalizeChartValue(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) round($value);
        }

        if (is_string($value)) {
            $normalized = preg_replace('/[^0-9]/', '', $value);
            if ($normalized === '') {
                return null;
            }

            return (int) $normalized;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
