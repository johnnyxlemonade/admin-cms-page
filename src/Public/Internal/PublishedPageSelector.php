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

namespace Lemonade\Cms\Page\Public\Internal;

use DateTimeImmutable;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Page\ModuleManifest;
use Lemonade\Cms\Page\Public\PublishedPageLink;
use Lemonade\Cms\Page\Public\PublishedPageSitemapEntry;
use Lemonade\Cms\Page\Public\PublishedPageSummary;
use Lemonade\Cms\Routing\Cms\PublicCmsUrlBuilder;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;
use Lemonade\Cms\Routing\Module\PublicModuleStateResolverInterface;
use Lemonade\Framework\Database\Database;
use Lemonade\Framework\Database\QueryBuilder;

/**
 * Selects published pages by their own localized publication and structural integrity
 *
 * @internal
 */
final readonly class PublishedPageSelector
{
    private const string ROOTED_PAGE_CONDITION = 'page.id IN (
        WITH RECURSIVE rooted AS (
            SELECT id FROM cms_page WHERE parent_id IS NULL AND deleted_at IS NULL
            UNION ALL
            SELECT child.id FROM cms_page child JOIN rooted ON child.parent_id = rooted.id
            WHERE child.deleted_at IS NULL
        )
        SELECT id FROM rooted
    )';

    public function __construct(
        private Database $database,
        private PublicCmsUrlBuilder $urls,
        private PublicModuleStateResolverInterface $modules,
    ) {}

    public function visibleLocale(PublicLocaleResolution $locale): ?string
    {
        $language = $locale->getLocale();

        return $language !== null && $this->modules->isDiscoveredInstalledAndEnabled(ModuleManifest::CODE)
            ? $language
            : null;
    }

    /**
     * Reads one published translation and checks its structural path to an active root
     */
    public function record(int $pageId, string $locale, string $now): ?PublishedPageRow
    {
        $row = $this->pageQuery($locale, $now)
            ->where('page.id', $pageId)
            ->whereRaw(self::ROOTED_PAGE_CONDITION)
            ->first();

        return $row === null ? null : PublishedPageRow::fromRow($row);
    }

    public function tree(string $locale, string $now): PublishedPageTree
    {
        return new PublishedPageTree(array_map(
            PublishedPageRow::fromRow(...),
            array_values($this->visibleRows($locale, $now)),
        ));
    }

    public function publicUrl(PublicLocaleResolution $locale, PublishedPageRow $row): string
    {
        return $this->urls->build($locale, $row->getLocale(), $row->getCanonicalPath());
    }

    /**
     * @return list<PublishedPageRow>
     */
    public function search(PublicLocaleResolution $locale, string $term, int $limit): array
    {
        $language = $this->searchLocale($locale, $term, $limit);
        if ($language === null) {
            return [];
        }

        $query = $this->pageQuery($language, date('Y-m-d H:i:s'));
        return array_map(PublishedPageRow::fromRow(...), $this->matchingPages($query, $term, $limit)->getArray());
    }

    /**
     * @return list<PublishedPageSummary>
     */
    public function searchSummaries(PublicLocaleResolution $locale, string $term, int $limit): array
    {
        $language = $this->searchLocale($locale, $term, $limit);
        if ($language === null) {
            return [];
        }

        $query = $this->publishedQuery(date('Y-m-d H:i:s'), $language)
            ->select(['page.id', 'translation.title', 'route.path'])
            ->selectRaw("COALESCE(translation.summary, translation.content, '') AS description");

        return array_map(fn(array $row): PublishedPageSummary => new PublishedPageSummary(
            (int) $row['id'],
            (string) $row['title'],
            $this->urls->build($locale, $language, (string) $row['path']),
            (string) $row['description'],
        ), $this->matchingPages($query, $term, $limit)->getArray());
    }

    private function searchLocale(PublicLocaleResolution $locale, string $term, int $limit): ?string
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException('Page search limit must be positive.');
        }

        return trim($term) === '' ? null : $this->visibleLocale($locale);
    }

    private function matchingPages(QueryBuilder $query, string $term, int $limit): QueryBuilder
    {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term)) . '%';
        return $query->whereRaw(self::ROOTED_PAGE_CONDITION)
            ->whereRaw(
                "(translation.title LIKE ? ESCAPE '!' OR translation.summary LIKE ? ESCAPE '!' OR translation.content LIKE ? ESCAPE '!')",
                [$pattern, $pattern, $pattern],
            )
            ->orderBy('page.id', 'ASC')
            ->limit($limit);
    }

    /**
     * @return iterable<PublishedPageSitemapEntry>
     */
    public function sitemapEntries(PublicLocaleResolution $locale, string $language, string $now): iterable
    {
        foreach ($this->visibleRows($language, $now, sitemap: true) as $row) {
            yield new PublishedPageSitemapEntry(
                $this->urls->build($locale, $language, (string) $row['canonical_path']),
                (string) $row['template_key'],
                new DateTimeImmutable((string) $row['last_modified_at']),
            );
        }
    }

    /**
     * @param list<int|string>|null $targets Page IDs or template keys, null selects all links
     * @return iterable<PublishedPageLink>
     */
    public function links(PublicLocaleResolution $resolution, ?array $targets = null): iterable
    {
        if ($targets === [] || !$this->modules->isDiscoveredInstalledAndEnabled(ModuleManifest::CODE)) {
            return;
        }

        $query = $this->publishedQuery(date('Y-m-d H:i:s'))
            ->select(['page.id', 'page.template_key', 'translation.locale', 'route.path'])
            ->whereRaw(self::ROOTED_PAGE_CONDITION);
        if ($targets !== null) {
            $ids = array_values(array_unique(array_filter($targets, is_int(...))));
            $templates = array_values(array_unique(array_filter($targets, is_string(...))));
            $matchingPages = $this->database->table('cms_page')->select(['id'])
                ->whereIn('id', $ids)
                ->orWhereIn('template_key', $templates);
            $query = $query->whereInSubquery('page.id', $matchingPages);
        }

        $rows = $query
            ->orderBy('language.sort_order', 'ASC')
            ->orderBy('language.code', 'ASC')
            ->orderBy('page.id', 'ASC')
            ->getArray();

        foreach ($rows as $row) {
            $locale = (string) $row['locale'];
            yield new PublishedPageLink(
                (int) $row['id'],
                $locale,
                (string) $row['template_key'],
                $this->urls->build($resolution, $locale, (string) $row['path']),
            );
        }
    }

    public function isPublicInAnyLocale(int $pageId, string $now): bool
    {
        if (!$this->modules->isDiscoveredInstalledAndEnabled(ModuleManifest::CODE)) {
            return false;
        }

        foreach ($this->enabledLocales() as $language) {
            if (isset($this->visibleRows($language, $now)[$pageId])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function enabledLocales(): array
    {
        $rows = $this->database->table('system_language')
            ->select(['code'])
            ->where('enabled', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('code', 'ASC')
            ->getArray();

        return array_map(static fn(array $row): string => (string) $row['code'], $rows);
    }

    /**
     * Returns active rows keyed by identifier after rejecting broken ancestor chains and cycles
     *
     * @return array<int,array<string,mixed>>
     */
    private function visibleRows(string $locale, string $now, bool $sitemap = false): array
    {
        if (!$this->modules->isDiscoveredInstalledAndEnabled(ModuleManifest::CODE)) {
            return [];
        }

        $rows = $this->pageQuery($locale, $now, $sitemap)
            ->selectRaw('GREATEST(page.updated_at, translation.updated_at, route.updated_at) AS last_modified_at')
            ->orderBy('page.id', 'ASC')
            ->getArray();

        $byId = [];
        foreach ($this->withValidHierarchy($rows) as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    private function pageQuery(string $locale, string $now, bool $sitemap = false): QueryBuilder
    {
        $columns = ['page.id', 'page.parent_id', 'page.template_key'];
        if (!$sitemap) {
            $columns = [
                ...$columns, 'page.sort_order',
                'translation.locale', 'translation.title', 'translation.summary', 'translation.content',
                'translation.page_title', 'translation.meta_description', 'translation.keywords',
                'translation.published_at', 'translation.updated_at',
            ];
        }

        return $this->publishedQuery($now, $locale)
            ->select($columns)
            ->selectRaw('route.path AS canonical_path');
    }

    private function publishedQuery(string $now, ?string $locale = null): QueryBuilder
    {
        $query = $this->database->table('cms_page page')
            ->joinOn('cms_page_translation translation', 'translation.page_id', '=', 'page.id')
            ->joinOn('system_language language', 'language.code', '=', 'translation.locale')
            ->joinRaw(
                'cms_route route',
                'route.module_code = ? AND route.entity_id = page.id AND route.locale = translation.locale AND route.deleted_at IS NULL AND route.path <> ?',
                [ModuleManifest::CODE, ''],
            )
            ->where('page.deleted_at', null);
        if ($locale !== null) {
            $query = $query->where('translation.locale', $locale);
        }

        return $query
            ->where('language.enabled', 1)
            ->where('translation.publication_state', CmsPublicationState::Published->value)
            ->where('translation.published_at !=', null)
            ->where('translation.published_at <=', $now)
            ->whereRaw("TRIM(translation.title) <> ''");
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function withValidHierarchy(array $rows): array
    {
        // A non-public ancestor still participates in structural checks.
        $parents = array_column($rows, 'parent_id', 'id');
        foreach ($parents as $parentId) {
            if ($parentId !== null && !array_key_exists((int) $parentId, $parents)) {
                $structure = $this->database->table('cms_page')
                    ->select(['id', 'parent_id'])
                    ->where('deleted_at', null)
                    ->getArray();
                $parents = array_column($structure, 'parent_id', 'id');
                break;
            }
        }

        $valid = [];
        $visiting = [];
        $hasValidHierarchy = static function (int $pageId) use (&$hasValidHierarchy, &$valid, &$visiting, $parents): bool {
            if (isset($valid[$pageId])) {
                return $valid[$pageId];
            }
            if (!array_key_exists($pageId, $parents) || isset($visiting[$pageId])) {
                return false;
            }

            $visiting[$pageId] = true;
            $parentId = $parents[$pageId];
            $result = $parentId === null || $hasValidHierarchy((int) $parentId);
            unset($visiting[$pageId]);
            $valid[$pageId] = $result;

            return $result;
        };

        return array_values(array_filter($rows, static fn(array $row): bool => $hasValidHierarchy((int) $row['id'])));
    }
}
