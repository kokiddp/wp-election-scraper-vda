<?php
/**
 * Plugin Name:       Election Scraper VdA Blocks
 * Plugin URI:        https://github.com/kokiddp/election-scraper-vda
 * Description:       Blocchi Gutenberg che espongono i dati elettorali di kokiddp/election-scraper-vda per la Valle d'Aosta.
 * Version:           0.1.0
 * Author:            kokiddp
 * Author URI:        https://github.com/kokiddp
 * Text Domain:       election-scraper-vda
 * Domain Path:       /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

ElectionScraperVdaPlugin\Plugin::bootstrap(__FILE__);
