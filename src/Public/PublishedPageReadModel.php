<?php

declare(strict_types=1);

/*
 * This file is part of the Lemonade Framework.
 *
 * (c) Jan Mudrak <honzamudrak@gmail.com>
 *
 * This source file is licensed under the Apache License, Version 2.0.
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Lemonade\Cms\Page\Public;

use Lemonade\Admin\File\FileReadModel;
use Lemonade\Cms\Page\Public\Internal\PublishedPageHydrator;
use Lemonade\Cms\Page\Public\Internal\PublishedPageSelector;
use Lemonade\Cms\Routing\Cms\PublicCmsUrlBuilder;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;
use Lemonade\Cms\Routing\Module\PublicModuleStateResolverInterface;
use Lemonade\Framework\Database\Database;

/**
 * Reads published page translations and their visible hierarchy
 */
final readonly class PublishedPageReadModel
{
    private PublishedPageSelector $selector;

    private PublishedPageHydrator $hydrator;

    /**
     * Preserves public construction while separating hierarchy selection from hydration
     */
    public function __construct(
        Database $database,
        FileReadModel $files,
        PublicCmsUrlBuilder $urls,
        PublicModuleStateResolverInterface $modules,
    ) {
        $this->selector = new PublishedPageSelector($database, $urls, $modules);
        $this->hydrator = new PublishedPageHydrator($files, $urls);
    }

    /**
     * Returns one visible page translation or null when the page is unavailable
     */
    public function record(int $pageId, PublicLocaleResolution $locale): ?PublishedPage
    {
        $language = $this->selector->visibleLocale($locale);
        if ($language === null) {
            return null;
        }

        $row = $this->selector->record($pageId, $language, date('Y-m-d H:i:s'));

        return $row === null ? null : $this->hydrator->hydrate([$row], $locale)[0];
    }

    /**
     * Searches visible pages in their requested locale and ancestor hierarchy
     *
     * @return list<PublishedPage>
     */
    public function search(PublicLocaleResolution $locale, string $term, int $limit = 50): array
    {
        return $this->hydrator->hydrate($this->selector->search($locale, $term, $limit), $locale);
    }

    /**
     * Returns matching page titles, URLs and summary text without loading media
     *
     * @return list<PublishedPageSummary>
     */
    public function searchSummaries(PublicLocaleResolution $locale, string $term, int $limit = 50): array
    {
        return $this->selector->searchSummaries($locale, $term, $limit);
    }

    /**
     * Returns the visible parent in the page's content locale
     */
    public function parent(PublishedPage $page, PublicLocaleResolution $locale): ?PublishedPage
    {
        if ($page->getLocale() !== $locale->getLocale()) {
            return null;
        }

        $parentId = $page->getParentId();
        if ($parentId === null) {
            return null;
        }

        return $this->record($parentId, $locale);
    }

    /**
     * Returns visible children in sibling order or root pages for a null parent
     *
     * @return list<PublishedPage>
     */
    public function children(?int $parentId, PublicLocaleResolution $locale): array
    {
        $language = $this->selector->visibleLocale($locale);
        if ($language === null) {
            return [];
        }

        $rows = $this->selector->tree($language, date('Y-m-d H:i:s'))->children($parentId);

        return $this->hydrator->hydrate($rows, $locale);
    }

    /**
     * Returns visible ancestors from the root to the direct parent
     *
     * @return list<PublishedPage>
     */
    public function ancestors(PublishedPage $page, PublicLocaleResolution $locale): array
    {
        if ($page->getLocale() !== $locale->getLocale()) {
            return [];
        }

        $tree = $this->selector->tree($page->getLocale(), date('Y-m-d H:i:s'));

        return $this->hydrator->hydrate($tree->ancestors($page->getId()), $locale);
    }

    /**
     * Returns enabled language alternatives whose complete page paths are visible
     *
     * @return list<PublishedPageLanguageAlternative>
     */
    public function languageAlternatives(int $pageId, PublicLocaleResolution $locale): array
    {
        if ($locale->getLocale() === null) {
            return [];
        }

        $alternatives = [];
        $now = date('Y-m-d H:i:s');
        foreach ($this->selector->enabledLocales() as $language) {
            $row = $this->selector->tree($language, $now)->get($pageId);
            if ($row === null) {
                continue;
            }
            $alternatives[] = new PublishedPageLanguageAlternative(
                $language,
                $this->selector->publicUrl($locale, $row),
            );
        }

        return $alternatives;
    }

    /**
     * Returns canonical URLs of published page translations in enabled language order
     *
     * @return array<string,string>
     */
    public function languageAlternativeUrls(int $pageId, PublicLocaleResolution $locale): array
    {
        if ($locale->getLocale() === null) {
            return [];
        }

        $alternatives = [];
        foreach ($this->selector->links($locale, [$pageId]) as $link) {
            $alternatives[$link->getLocale()] = $link->getPublicUrl();
        }

        return $alternatives;
    }

    /**
     * Yields lightweight canonical links across enabled locales, in language order
     *
     * @param list<int|string>|null $targets Page IDs or template keys, null selects all links
     * @return iterable<PublishedPageLink>
     */
    public function links(PublicLocaleResolution $resolution, ?array $targets = null): iterable
    {
        yield from $this->selector->links($resolution, $targets);
    }

    /**
     * Yields visible page candidates with host template and last update time
     *
     * @return iterable<PublishedPageSitemapEntry>
     */
    public function sitemapEntries(PublicLocaleResolution $locale): iterable
    {
        $language = $this->selector->visibleLocale($locale);
        if ($language === null) {
            return;
        }

        yield from $this->selector->sitemapEntries($locale, $language, date('Y-m-d H:i:s'));
    }

    /**
     * Reports whether any enabled locale makes the complete page path publicly visible
     */
    public function isPublicInAnyLocale(int $pageId): bool
    {
        return $this->selector->isPublicInAnyLocale($pageId, date('Y-m-d H:i:s'));
    }
}
