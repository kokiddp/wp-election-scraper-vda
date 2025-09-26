<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin;

use ElectionScraperVdaPlugin\Blocks\BlockRegistrar;

final class Plugin
{
    private static ?self $instance = null;

    private string $pluginFile;

    private string $pluginDir;

    private string $pluginUrl;

    private BlockRegistrar $blockRegistrar;

    private function __construct(string $pluginFile)
    {
        $this->pluginFile = $pluginFile;
        $this->pluginDir = \plugin_dir_path($pluginFile);
        $this->pluginUrl = \plugin_dir_url($pluginFile);
        $this->blockRegistrar = new BlockRegistrar($this->pluginDir, $this->pluginUrl);
    }

    public static function bootstrap(string $pluginFile): void
    {
        if (!self::$instance instanceof self) {
            self::$instance = new self($pluginFile);
            self::$instance->register_hooks();
        }
    }

    private function register_hooks(): void
    {
        \add_action('plugins_loaded', [$this, 'load_textdomain']);
        \add_action('init', [$this, 'on_init']);
    }

    public function load_textdomain(): void
    {
        \load_plugin_textdomain(
            'election-scraper-vda',
            false,
            dirname(\plugin_basename($this->pluginFile)) . '/languages'
        );
    }

    public function on_init(): void
    {
        $this->blockRegistrar->register();
    }

    public function plugin_dir(): string
    {
        return $this->pluginDir;
    }

    public function plugin_url(): string
    {
        return $this->pluginUrl;
    }
}
