<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Blocks;

final class BlockRegistrar
{
    private const EDITOR_SCRIPT_HANDLE = 'election-scraper-vda-blocks-editor';
    private const STYLE_HANDLE = 'election-scraper-vda-blocks-style';
    private const FRONTEND_SCRIPT_HANDLE = 'election-scraper-vda-blocks-frontend';

    private string $pluginDir;
    private string $pluginUrl;

    /** @var AbstractElectionBlock[] */
    private array $blocks;

    public function __construct(string $pluginDir, string $pluginUrl)
    {
        $this->pluginDir = rtrim($pluginDir, '/');
        $this->pluginUrl = rtrim($pluginUrl, '/');
        $this->blocks = $this->instantiateBlocks();
    }

    public function register(): void
    {
        if (empty($this->blocks)) {
            return;
        }

        $this->registerAssets();

        $definitions = [];
        foreach ($this->blocks as $block) {
            $definitions[] = $block->editorDefinition();
            \register_block_type(
                $block->name(),
                $block->registrationArgs(self::EDITOR_SCRIPT_HANDLE, self::STYLE_HANDLE, self::FRONTEND_SCRIPT_HANDLE)
            );
        }

        $this->localizeEditorScript($definitions);
    }

    private function registerAssets(): void
    {
    $scriptPath = $this->pluginDir . '/assets/js/blocks.js';
    $frontendScriptPath = $this->pluginDir . '/assets/js/frontend.js';
    $stylePath = $this->pluginDir . '/assets/css/blocks.css';

        \wp_register_script(
            self::EDITOR_SCRIPT_HANDLE,
            $this->pluginUrl . '/assets/js/blocks.js',
            ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor'],
            $this->fileVersion($scriptPath),
            true
        );

        \wp_set_script_translations(self::EDITOR_SCRIPT_HANDLE, 'election-scraper-vda');

        \wp_register_style(
            self::STYLE_HANDLE,
            $this->pluginUrl . '/assets/css/blocks.css',
            [],
            $this->fileVersion($stylePath)
        );

        \wp_register_script(
            self::FRONTEND_SCRIPT_HANDLE,
            $this->pluginUrl . '/assets/js/frontend.js',
            [],
            $this->fileVersion($frontendScriptPath),
            true
        );
    }

    /**
     * @param array<int,array<string,mixed>> $definitions
     */
    private function localizeEditorScript(array $definitions): void
    {
        if (!\wp_script_is(self::EDITOR_SCRIPT_HANDLE, 'registered')) {
            return;
        }

        $data = [
            'blocks' => $definitions,
            'i18n' => [
                'settingsPanelTitle' => \__('Impostazioni blocco', 'election-scraper-vda'),
                'titleFieldLabel' => \__('Titolo (opzionale)', 'election-scraper-vda'),
                'urlFieldLabel' => \__('URL sorgente', 'election-scraper-vda'),
                'urlFieldHelp' => \__('Incolla la pagina dei risultati della Regione VdA che vuoi mostrare.', 'election-scraper-vda'),
                'cacheFieldLabel' => \__('Abilita cache', 'election-scraper-vda'),
                'editorPlaceholder' => \__('I risultati elettorali verranno mostrati nel front-end dopo la configurazione.', 'election-scraper-vda'),
                'layoutFieldLabel' => \__('Visualizzazione', 'election-scraper-vda'),
                'layoutDetailedLabel' => \__('Dettaglio completo', 'election-scraper-vda'),
                'layoutChartLabel' => \__('Grafico (emiciclo)', 'election-scraper-vda'),
            ],
        ];

        \wp_localize_script(self::EDITOR_SCRIPT_HANDLE, 'ElectionScraperVdAData', $data);
    }

    /**
     * @return AbstractElectionBlock[]
     */
    private function instantiateBlocks(): array
    {
        $blocks = [
            new ReferendumBlock(),
            new RegionalBlock(),
            new ComunalBlock(),
            new ComunalCoalitionBlock(),
            new BallottaggioBlock(),
        ];

        /** @var AbstractElectionBlock[] $filtered */
        $filtered = \apply_filters('election_scraper_vda_available_blocks', $blocks);

        return $filtered;
    }

    private function fileVersion(string $path): string
    {
        $mtime = @filemtime($path);
        if (is_int($mtime) && $mtime > 0) {
            return (string) $mtime;
        }

        return '1.0.0';
    }
}
