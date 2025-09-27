<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks\Concerns;

/**
 * Shared logic to render circular pie charts for election blocks.
 */
trait RendersPieCharts
{
    private const DEFAULT_MIN_COLOR_DISTANCE = 8200;

    /**
     * @param array<int,array{label:string,percent:float,value:?int,color?:string}> $segments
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

        $segmentCount = count($segments);

        $centerX = 110;
        $centerY = 110;
        $radius = 100;
        $viewBox = '0 0 220 220';
        $currentAngle = -\pi() / 2;
        $usedFraction = 0.0;
        $paths = [];
        $legendItems = [];
        $chartId = 'esvda_chart_' . $chartSlug . '_' . uniqid();
        $label = $valueLabel ?? \__('voti', 'election-scraper-vda');
        $assignedColors = [];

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

            $color = null;
            $providedColor = $segment['color'] ?? null;
            if (is_string($providedColor)) {
                $color = $this->sanitizeProvidedColor($providedColor);
                if ($color !== null) {
                    $assignedColors[] = $color;
                }
            }

            if ($color === null) {
                $color = $this->generateSegmentColor($chartSlug, (string) $segment['label'], $index, $assignedColors);
            }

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
            '<figure class="election-scraper-vda-chart__figure"><div class="election-scraper-vda-chart__visual">%s</div><figcaption class="election-scraper-vda-chart__caption"><ul class="election-scraper-vda-chart__legend">%s</ul></figcaption></figure>' .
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

    /**
     * @param string[] $assigned
     */
    private function generateSegmentColor(string $chartSlug, string $label, int $index, array &$assigned, int $minDistance = self::DEFAULT_MIN_COLOR_DISTANCE): string
    {
        $baseHash = crc32($chartSlug . '|' . strtolower($label));
        $hue = (float) (($baseHash % 360 + ($index * 137)) % 360);
    $saturation = 0.55 + (($baseHash >> 8) & 0xff) / 255 * 0.35; // range ≈ 0.55 - 0.90
    $lightness = 0.35 + (($baseHash >> 16) & 0xff) / 255 * 0.35; // range ≈ 0.35 - 0.70

        $hue = fmod($hue + 360.0, 360.0);
        $saturation = max(0.45, min(0.95, $saturation));
        $lightness = max(0.30, min(0.75, $lightness));

        $attempts = 0;
        $currentHue = $hue;
        $currentSaturation = $saturation;
        $currentLightness = $lightness;

        while ($attempts < 18) {
            $color = $this->hslToHex($currentHue, $currentSaturation, $currentLightness);

            if (!$this->isColorTooClose($color, $assigned, $minDistance) || $attempts === 17) {
                $assigned[] = $color;

                return $color;
            }

            $currentHue = fmod($currentHue + 47.0 + ($attempts * 13.0), 360.0);
            $currentSaturation = max(0.42, min(0.96, $currentSaturation + (($attempts % 2 === 0) ? 0.09 : -0.07)));
            $currentLightness = max(0.26, min(0.80, $currentLightness + ((($attempts % 3) - 1) * 0.09)));
            $attempts++;
        }

        $assigned[] = $color;

        return $color;
    }

    /**
     * @param array<int,string> $labels
     * @return array<string,string>
     */
    protected function buildColorPalette(string $groupKey, array $labels, int $minDistance = self::DEFAULT_MIN_COLOR_DISTANCE): array
    {
        if (empty($labels)) {
            return [];
        }

        $palette = [];
        $assigned = [];
        $unique = [];

        foreach ($labels as $label) {
            $normalized = (string) $label;
            if ($normalized === '' || isset($palette[$normalized])) {
                continue;
            }

            $unique[] = $normalized;
            $palette[$normalized] = $this->generateSegmentColor($groupKey, $normalized, count($unique) - 1, $assigned, $minDistance);
        }

        return $palette;
    }

    protected function deriveRelatedColor(string $baseColor, int $index, int $total): string
    {
        if ($total <= 1) {
            return $baseColor;
        }

        $baseRgb = $this->hexToRgb($baseColor);
        $baseHsl = $this->rgbToHsl($baseRgb);

        $normalized = $total > 1 ? $index / max(1, $total - 1) : 0.5;
        $lightnessRange = 0.28;
        $saturationRange = 0.18;

        $lightnessOffset = ($normalized - 0.5) * $lightnessRange;
        $saturationOffset = ($normalized - 0.5) * $saturationRange;

        $newLightness = max(0.18, min(0.82, $baseHsl[2] + $lightnessOffset));
        $newSaturation = max(0.35, min(0.9, $baseHsl[1] + $saturationOffset));

        return $this->hslToHex($baseHsl[0], $newSaturation, $newLightness);
    }

    /**
     * @param string[] $assigned
     */
    private function isColorTooClose(string $candidate, array $assigned, int $minDistance): bool
    {
        $candidateRgb = $this->hexToRgb($candidate);

        foreach ($assigned as $color) {
            $distance = $this->colorDistance($candidateRgb, $this->hexToRgb($color));
            if ($distance < $minDistance) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{0:int,1:int,2:int} $a
     * @param array{0:int,1:int,2:int} $b
     */
    private function colorDistance(array $a, array $b): float
    {
        $dr = $a[0] - $b[0];
        $dg = $a[1] - $b[1];
        $db = $a[2] - $b[2];

        return $dr * $dr + $dg * $dg + $db * $db;
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = sprintf('%1$s%1$s%2$s%2$s%3$s%3$s', $hex[0], $hex[1], $hex[2]);
        }

        if (strlen($hex) !== 6) {
            return [0, 0, 0];
        }

        $rgb = sscanf($hex, '%02x%02x%02x');
        if (!is_array($rgb) || count($rgb) !== 3) {
            return [0, 0, 0];
        }

        return [
            (int) $rgb[0],
            (int) $rgb[1],
            (int) $rgb[2],
        ];
    }

    private function hslToHex(float $hue, float $saturation, float $lightness): string
    {
        $c = (1 - abs(2 * $lightness - 1)) * $saturation;
        $hPrime = $hue / 60;
        $x = $c * (1 - abs(fmod($hPrime, 2) - 1));

        $r = 0.0;
        $g = 0.0;
        $b = 0.0;

        if ($hPrime >= 0 && $hPrime < 1) {
            [$r, $g, $b] = [$c, $x, 0];
        } elseif ($hPrime < 2) {
            [$r, $g, $b] = [$x, $c, 0];
        } elseif ($hPrime < 3) {
            [$r, $g, $b] = [0, $c, $x];
        } elseif ($hPrime < 4) {
            [$r, $g, $b] = [0, $x, $c];
        } elseif ($hPrime < 5) {
            [$r, $g, $b] = [$x, 0, $c];
        } else {
            [$r, $g, $b] = [$c, 0, $x];
        }

        $m = $lightness - ($c / 2);

        $r = (int) round(($r + $m) * 255);
        $g = (int) round(($g + $m) * 255);
        $b = (int) round(($b + $m) * 255);

        return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    /**
     * @return array{0:float,1:float,2:float}
     */
    private function rgbToHsl(array $rgb): array
    {
        $r = max(0.0, min(1.0, $rgb[0] / 255));
        $g = max(0.0, min(1.0, $rgb[1] / 255));
        $b = max(0.0, min(1.0, $rgb[2] / 255));

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $lightness = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, $lightness];
        }

        $delta = $max - $min;
        $saturation = $lightness > 0.5
            ? $delta / (2.0 - $max - $min)
            : $delta / ($max + $min);

        if ($max === $r) {
            $hue = (($g - $b) / $delta) + ($g < $b ? 6 : 0);
        } elseif ($max === $g) {
            $hue = (($b - $r) / $delta) + 2;
        } else {
            $hue = (($r - $g) / $delta) + 4;
        }

        $hue *= 60;
        if ($hue < 0) {
            $hue += 360;
        }

        return [$hue, $saturation, $lightness];
    }

    private function sanitizeProvidedColor(string $color): ?string
    {
        $normalized = trim($color);
        if ($normalized === '') {
            return null;
        }

        if ($normalized[0] !== '#') {
            $normalized = '#' . $normalized;
        }

        if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $normalized)) {
            return null;
        }

        return strtolower($normalized);
    }
}
