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
use Lemonade\Cms\Page\Public\PublishedPageSitemapEntry;
use Lemonade\Cms\Routing\Cms\PublicCmsUrlBuilder;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;
use Lemonade\Cms\Routing\Module\PublicModuleStateResolverInterface;
use Lemonade\Framework\Database\Database;

/**
 * Selects published pages by their own localized publication and structural integrity
 *
 * @internal
 */
final readonly class PublishedPageSelector
{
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
    public function search(PublishedPageTree $tree, string $locale, string $term, int $limit): array
    {
        $pageIds = array_map(
            static fn(PublishedPageRow $row): int => $row->getId(),
            $tree->rows(),
        );
        if ($pageIds === []) {
            return [];
        }

        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
        $matches = $this->database->table('cms_page_translation')
            ->select(['page_id'])
            ->where('locale', $locale)
            ->whereIn('page_id', $pageIds)
            ->whereRaw(
                "(title LIKE ? ESCAPE '!' OR summary LIKE ? ESCAPE '!' OR content LIKE ? ESCAPE '!')",
                [$pattern, $pattern, $pattern],
            )
            ->orderBy('page_id', 'ASC')
            ->limit($limit)
            ->getArray();

        $rows = [];
        foreach ($matches as $match) {
            $row = $tree->get((int) $match['page_id']);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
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

        $columns = ['page.id', 'page.parent_id', 'page.template_key'];
        if (!$sitemap) {
            $columns = [
                ...$columns, 'page.sort_order',
                'translation.locale', 'translation.title', 'translation.summary', 'translation.content',
                'translation.page_title', 'translation.meta_description', 'translation.keywords',
                'translation.published_at', 'translation.updated_at',
            ];
        }

        $rows = $this->database->table('cms_page page')
            ->select($columns)
            ->selectRaw('route.path AS canonical_path, GREATEST(page.updated_at, translation.updated_at, route.updated_at) AS last_modified_at')
            ->joinOn('cms_page_translation translation', 'translation.page_id', '=', 'page.id')
            ->joinOn('system_language language', 'language.code', '=', 'translation.locale')
            ->joinRaw(
                'cms_route route',
                'route.module_code = ? AND route.entity_id = page.id AND route.locale = translation.locale AND route.deleted_at IS NULL AND route.path <> ?',
                [ModuleManifest::CODE, ''],
            )
            ->where('page.deleted_at', null)
            ->where('translation.locale', $locale)
            ->where('language.enabled', 1)
            ->where('translation.publication_state', CmsPublicationState::Published->value)
            ->where('translation.published_at !=', null)
            ->where('translation.published_at <=', $now)
            ->whereRaw("TRIM(translation.title) <> ''")
            ->orderBy('page.id', 'ASC')
            ->getArray();

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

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

        return array_filter($byId, $hasValidHierarchy, ARRAY_FILTER_USE_KEY);
    }
}
