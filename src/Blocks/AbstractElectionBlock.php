<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

use ElectionScraperVdaPlugin\Service\ScraperFactory;

abstract class AbstractElectionBlock
{
    private const CACHE_FILTER = 'election_scraper_vda_cache_ttl';

    protected ScraperFactory $scraperFactory;

    public function __construct(?ScraperFactory $scraperFactory = null)
    {
        $this->scraperFactory = $scraperFactory ?? new ScraperFactory();
    }

    /**
     * Returns the full block name (namespace/slug).
     */
    abstract public function name(): string;

    /**
     * Human readable block title for the editor.
     */
    abstract public function label(): string;

    abstract public function description(): string;

    abstract public function icon(): string;

    /**
     * Fully qualified scraper class name provided by kokiddp/election-scraper-vda.
     */
    abstract public function scraperClass(): string;

    public function category(): string
    {
        return 'widgets';
    }

    /**
     * @return string[]
     */
    public function keywords(): array
    {
        return [
            \__('elezioni', 'election-scraper-vda'),
            \__('valle d\'aosta', 'election-scraper-vda'),
        ];
    }

    public function supports(): array
    {
        return [
            'html' => false,
            'align' => ['wide', 'full'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => [
                'type' => 'string',
                'default' => '',
            ],
            'sourceUrl' => [
                'type' => 'string',
                'default' => '',
            ],
            'enableCache' => [
                'type' => 'boolean',
                'default' => true,
            ],
            'layout' => [
                'type' => 'string',
                'default' => 'detailed',
            ],
        ];
    }

    public function editorDefinition(): array
    {
        return [
            'name' => $this->name(),
            'title' => $this->label(),
            'description' => $this->description(),
            'icon' => $this->icon(),
            'category' => $this->category(),
            'keywords' => $this->keywords(),
            'supports' => $this->supports(),
            'attributes' => $this->attributes(),
            'apiVersion' => 2,
        ];
    }

    public function registrationArgs(string $editorScriptHandle, string $styleHandle): array
    {
        $args = [
            'api_version' => 2,
            'render_callback' => [$this, 'render'],
            'attributes' => $this->attributes(),
            'supports' => $this->supports(),
            'editor_script' => $editorScriptHandle,
        ];

        if ($styleHandle !== '') {
            $args['style'] = $styleHandle;
        }

        return $args;
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public function render(array $attributes = [], string $content = '', ?\WP_Block $block = null): string
    {
        $title = isset($attributes['title']) ? (string) $attributes['title'] : '';
        $sourceUrl = isset($attributes['sourceUrl']) ? trim((string) $attributes['sourceUrl']) : '';
        $enableCache = !empty($attributes['enableCache']);
        $layout = isset($attributes['layout']) ? (string) $attributes['layout'] : 'detailed';

        $layoutSlug = strtolower(preg_replace('/[^a-z0-9\-]/', '', $layout)) ?: 'detailed';

        $classes = [
            'election-scraper-vda-block',
            'election-scraper-vda-block--' . $this->slug(),
            'election-scraper-vda-block--layout-' . $layoutSlug,
        ];

        $heading = $title !== ''
            ? '<h3 class="election-scraper-vda-block__title">' . \esc_html($title) . '</h3>'
            : '';

        $intro = $this->renderIntro($sourceUrl);

        $body = $this->renderBody($sourceUrl, $enableCache, $attributes);
        if ($body === '') {
            $body = $this->renderPlaceholder($sourceUrl === '', $layoutSlug);
        }

        $attrs = sprintf(
            ' data-block-name="%s" data-scraper="%s" data-source-url="%s" data-enable-cache="%s" data-layout="%s"',
            \esc_attr($this->name()),
            \esc_attr($this->scraperClass()),
            \esc_attr($sourceUrl !== '' ? \esc_url_raw($sourceUrl) : ''),
            $enableCache ? 'true' : 'false',
            \esc_attr($layoutSlug)
        );

        return sprintf(
            '<div class="%s"%s>%s%s%s</div>',
            \esc_attr(implode(' ', $classes)),
            $attrs,
            $heading,
            $intro,
            $body
        );
    }

    public function slug(): string
    {
        $parts = explode('/', $this->name());
        return $parts[1] ?? $parts[0];
    }

    protected function renderIntro(string $sourceUrl): string
    {
        if ($sourceUrl === '') {
            return '<p class="election-scraper-vda-block__source--missing">' .
                \esc_html__('Aggiungi un URL sorgente per recuperare i dati elettorali.', 'election-scraper-vda') .
                '</p>';
        }

        $safeHref = \esc_url($sourceUrl);
        if ($safeHref === '') {
            return sprintf(
                '<p class="election-scraper-vda-block__source">%s <span>%s</span></p>',
                \esc_html__('URL sorgente:', 'election-scraper-vda'),
                \esc_html($sourceUrl)
            );
        }

        return sprintf(
            '<p class="election-scraper-vda-block__source">%s <a href="%s" target="_blank" rel="noopener">%s</a></p>',
            \esc_html__('URL sorgente:', 'election-scraper-vda'),
            $safeHref,
            \esc_html($sourceUrl)
        );
    }

    protected function renderPlaceholder(bool $missingSource, string $layout): string
    {
        if ($missingSource) {
            return '<p class="election-scraper-vda-block__placeholder">' .
                \esc_html__('Fornisci un URL sorgente per mostrare i dati elettorali.', 'election-scraper-vda') .
                '</p>';
        }

        if ($layout === 'chart') {
            return '<p class="election-scraper-vda-block__placeholder">' .
                \esc_html__('Salva il blocco per generare il grafico a emiciclo.', 'election-scraper-vda') .
                '</p>';
        }

        return '<p class="election-scraper-vda-block__placeholder">' .
            \esc_html__('I risultati elettorali verranno generati automaticamente dopo il salvataggio del blocco.', 'election-scraper-vda') .
            '</p>';
    }

    /**
     * @param array<string,mixed> $attributes
     */
    protected function renderBody(string $sourceUrl, bool $enableCache, array $attributes): string
    {
        return '';
    }

    protected function renderErrorMessage(string $message): string
    {
        return sprintf(
            '<p class="election-scraper-vda-block__error" role="alert">%s</p>',
            \esc_html($message)
        );
    }

    protected function fetchResult(string $url, bool $enableCache): mixed
    {
        if ($enableCache) {
            $cached = $this->getCachedResult($url);
            if ($cached !== false) {
                return $cached;
            }
        }

        $scraper = $this->scraperFactory->create($this->scraperClass());
        if (!\is_object($scraper) || !\method_exists($scraper, 'fetch')) {
            throw new \RuntimeException('Lo scraper configurato non implementa il metodo fetch().');
        }

        $result = $scraper->fetch($url);

        if ($enableCache) {
            $this->setCachedResult($url, $result);
        }

        return $result;
    }

    protected function getCachedResult(string $url): mixed
    {
        if (!\function_exists('get_transient')) {
            return false;
        }

        $cached = \get_transient($this->cacheKey($url));

        if ($cached === false) {
            return false;
        }

        return $cached;
    }

    protected function setCachedResult(string $url, mixed $value): void
    {
        if (!\function_exists('set_transient')) {
            return;
        }

        $ttl = $this->cacheTtl();
        \set_transient($this->cacheKey($url), $value, $ttl);
    }

    protected function cacheKey(string $url): string
    {
        return 'esvda_' . md5($this->name() . '|' . $url);
    }

    protected function cacheTtl(): int
    {
        $default = \defined('MINUTE_IN_SECONDS') ? 20 * MINUTE_IN_SECONDS : 1200;
        /** @var int $ttl */
        $ttl = (int) \apply_filters(self::CACHE_FILTER, $default, $this->name());

        return $ttl > 0 ? $ttl : $default;
    }

    protected function formatInteger(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    protected function formatFloat(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    protected function absoluteUrl(string $url, string $sourceUrl): string
    {
        if ($url === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        $sourceParts = parse_url($sourceUrl);
        if (!$sourceParts || empty($sourceParts['scheme']) || empty($sourceParts['host'])) {
            return $url;
        }

        $scheme = $sourceParts['scheme'];
        $host = $sourceParts['host'];
        $port = isset($sourceParts['port']) ? ':' . $sourceParts['port'] : '';
        $basePath = isset($sourceParts['path']) ? $sourceParts['path'] : '/';

        if (strpos($url, '/') === 0) {
            return sprintf('%s://%s%s%s', $scheme, $host, $port, $url);
        }

        $dir = rtrim(str_replace(basename($basePath), '', $basePath), '/');
        $dir = $dir === '' ? '/' : $dir . '/';

        return sprintf('%s://%s%s%s', $scheme, $host, $port, $dir . ltrim($url, '/'));
    }
}
