<?php

declare(strict_types=1);

namespace ElectionScraperVdaPlugin\Service;

final class ScraperFactory
{
    /**
     * @template T of object
     * @param class-string<T> $className
     * @return T
     */
    public function create(string $className): object
    {
        $className = \apply_filters('election_scraper_vda_scraper_class', $className);

        if (!\class_exists($className)) {
            throw new \RuntimeException(\sprintf('La classe dello scraper "%s" non è stata trovata.', $className));
        }

        $instance = new $className();

        /** @var T $instance */
        return \apply_filters('election_scraper_vda_scraper_instance', $instance, $className);
    }
}
