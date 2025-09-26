# Election Scraper VdA Blocks

WordPress plugin that exposes the [`kokiddp/election-scraper-vda`](https://github.com/kokiddp/election-scraper-vda) PHP library through a collection of server-rendered Gutenberg blocks.

## Features

- ✅ One block per supported election type: Referendum, Regional, Municipal, Municipal Coalitions, and Run-off elections.
- ✅ Server-side rendering powered by the upstream scraper library (frontend rendering still in progress).
- ✅ Editor-side controls for headline, source URL, and caching preferences.
- ✅ Shared styling and JavaScript registered with WordPress asset APIs—no build tooling required.

## Development

The plugin relies on Composer for autoloading:

```bash
composer install
```

Activate it like any other plugin in your WordPress installation. Blocks will appear in the block inserter under the **Widgets** category.

Further iterations will implement the actual HTML transformers that map scraper DTOs to frontend markup and enrich caching strategies.
