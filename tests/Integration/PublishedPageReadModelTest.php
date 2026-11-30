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

namespace Lemonade\Cms\Page\Tests\Integration;

use Lemonade\Admin\File\PublishedMediaInterface;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Page\Public\PublishedPage;
use Lemonade\Cms\Page\Public\PublishedPageReadModel;
use Lemonade\Cms\Page\Tests\Integration\Support\PublishedPageIntegrationEnvironment;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;
use Lemonade\Framework\Database\Database;
use Lemonade\Framework\Database\Instrumentation\DatabaseObserverInterface;
use Lemonade\Framework\Database\Instrumentation\Internal\DatabaseMeasurements;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Verifies public Page composition, hierarchy visibility and batched media against MySQL
 */
final class PublishedPageReadModelTest extends TestCase
{
    private ?PublishedPageIntegrationEnvironment $environment = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->environment = new PublishedPageIntegrationEnvironment();
    }

    protected function tearDown(): void
    {
        if ($this->environment !== null) {
            $this->environment->close();
        }

        parent::tearDown();
    }

    public function testRecordComposesPageContentSeoHierarchyTemplateAndMedia(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addRoot(1, null, 0, 'default');
        $this->addRoot(2, 1, 0, 'content');
        $this->addTranslation(
            1,
            'cs',
            CmsPublicationState::Published,
            'Kořen',
            '2020-01-01 00:00:00',
            summary: 'Úvod',
            content: '<p>Obsah</p>',
            pageTitle: 'SEO název',
            metaDescription: 'SEO popis',
            keywords: 'archiv, kořen',
        );
        $this->addTranslation(2, 'cs', CmsPublicationState::Published, 'Dítě', '2020-01-01 00:00:00');
        $this->addRoute(1, 'cs', 'root');
        $this->addRoute(2, 'cs', 'root/child');
        $this->addFile(19, 1, 'gallery', 'image', 0, 'asset-19', 'v1');
        $this->addFile(39, 1, 'attachment', 'file', 0, storagePath: 'docs/39.pdf');
        $this->addFile(20, 2, 'thumbnail', 'image', 0, 'asset-20', 'v1');
        $this->addFile(30, 2, 'gallery', 'image', 2, 'asset-30', 'v1');
        $this->addFile(31, 2, 'gallery', 'image', 1, 'asset-31', 'v1');
        $this->addFile(32, 2, 'gallery', 'image', 3);
        $this->addFile(40, 2, 'attachment', 'file', 2, storagePath: 'docs/40.pdf');
        $this->addFile(41, 2, 'attachment', 'file', 1, storagePath: 'docs/41.pdf');

        $reader = $this->reader();
        $locale = $this->locale();
        $page = $reader->record(2, $locale);
        self::assertNotNull($page);
        self::assertInstanceOf(PublishedMediaInterface::class, $page);
        self::assertSame(1, $page->getParentId());
        self::assertSame('content', $page->getTemplateKey());
        self::assertSame('/root/child', $page->getPublicUrl());
        self::assertSame(20, $page->getThumbnail()?->id());
        self::assertSame([31, 30], array_map(static fn($file): int => $file->id(), $page->getGallery()));
        self::assertSame([41, 40], array_map(static fn($file): int => $file->id(), $page->getAttachments()));

        $root = $reader->record(1, $locale);
        self::assertNotNull($root);
        self::assertSame('Úvod', $root->getSummary());
        self::assertSame('<p>Obsah</p>', $root->getContent());
        self::assertSame('SEO název', $root->getPageTitle());
        self::assertSame('SEO popis', $root->getMetaDescription());
        self::assertSame('archiv, kořen', $root->getKeywords());
    }

    public function testVisibilityUsesOwnPublicationAndRejectsInvalidHierarchy(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        foreach ([
            [1, null],
            [2, 1],
            [3, 1],
            [4, 1],
            [5, 4],
            [6, null],
            [7, null],
            [8, null],
            [9, null],
            [10, null],
        ] as [$id, $parentId]) {
            $this->addRoot($id, $parentId, 0, 'content', deletedAt: $id === 9 ? '2025-01-01 00:00:00' : null);
        }
        $this->database()->statement('UPDATE cms_page SET parent_id = 7 WHERE id = 6');
        $this->database()->statement('UPDATE cms_page SET parent_id = 6 WHERE id = 7');
        $this->addTranslation(1, 'cs', CmsPublicationState::Published, 'Root', '2020-01-01 00:00:00');
        $this->addTranslation(2, 'cs', CmsPublicationState::Published, 'Child', '2020-01-01 00:00:00');
        $this->addTranslation(3, 'cs', CmsPublicationState::Published, 'Future', '2999-01-01 00:00:00');
        $this->addTranslation(4, 'cs', CmsPublicationState::Draft, 'Draft', null);
        $this->addTranslation(5, 'cs', CmsPublicationState::Published, 'Public child', '2020-01-01 00:00:00');
        $this->addTranslation(6, 'cs', CmsPublicationState::Published, 'Cycle A', '2020-01-01 00:00:00');
        $this->addTranslation(7, 'cs', CmsPublicationState::Published, 'Cycle B', '2020-01-01 00:00:00');
        $this->addTranslation(8, 'cs', CmsPublicationState::Published, 'No route', '2020-01-01 00:00:00');
        $this->addTranslation(9, 'cs', CmsPublicationState::Published, 'Deleted', '2020-01-01 00:00:00');
        $this->addTranslation(10, 'cs', CmsPublicationState::Published, 'Deleted route', '2020-01-01 00:00:00');
        foreach ([1, 2, 3, 4, 5, 6, 7, 9] as $id) {
            $this->addRoute($id, 'cs', 'page-' . $id);
        }
        $this->addRoute(10, 'cs', 'page-10', deletedAt: '2025-01-01 00:00:00');

        $reader = $this->reader();
        self::assertNotNull($reader->record(2, $this->locale()));
        self::assertSame([5], $this->ids($reader->children(4, $this->locale())));
        foreach ([3, 4, 6, 7, 8, 9, 10] as $hiddenId) {
            self::assertNull($reader->record($hiddenId, $this->locale()), 'Hidden page ' . $hiddenId);
        }

        $this->database()->statement('UPDATE cms_page SET parent_id = 3 WHERE id = 5');
        $this->database()->statement("UPDATE cms_route SET path = 'page-3/child' WHERE entity_id = 5");
        self::assertSame('/page-3/child', $reader->record(5, $this->locale())?->getPublicUrl());
        self::assertNull($reader->record(3, $this->locale()));

        $this->database()->statement("UPDATE cms_route SET deleted_at = '2025-01-05 00:00:00' WHERE entity_id = 1");
        self::assertNotNull($reader->record(2, $this->locale()));
    }

    public function testRecordRequiresOwnTranslationInAnEnabledLanguage(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addLanguage('en', enabled: false, default: false, order: 2);
        $this->addLanguage('de', enabled: true, default: false, order: 3);
        $this->addRoot(1, null, 0, 'content');
        $this->addTranslation(1, 'cs', CmsPublicationState::Published, 'Page', '2020-01-01');
        $this->addTranslation(1, 'en', CmsPublicationState::Published, 'Page', '2020-01-01');
        foreach (['cs', 'en', 'de'] as $language) {
            $this->addRoute(1, $language, 'page');
        }

        $reader = $this->reader();
        self::assertNotNull($reader->record(1, $this->locale()));
        self::assertNull($reader->record(999, $this->locale()));
        self::assertNull($reader->record(1, PublicLocaleResolution::route('cs', 'en', 'page')));
        self::assertNull($reader->record(1, PublicLocaleResolution::route('cs', 'de', 'page')));

        $this->database()->statement("UPDATE cms_page_translation SET title = ' ' WHERE page_id = 1");
        self::assertNull($reader->record(1, $this->locale()));
    }

    public function testRecordFollowsMovesAcrossStructuralAncestors(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addRoot(1, null, 0, 'content');
        $this->addRoot(2, 1, 0, 'content');
        $this->addRoot(3, 2, 0, 'content');
        $this->addRoot(4, null, 0, 'content', deletedAt: '2020-01-01');
        $this->addTranslation(2, 'cs', CmsPublicationState::Draft, 'Draft parent', null);
        $this->addTranslation(3, 'cs', CmsPublicationState::Published, 'Child', '2020-01-01');
        $this->addRoute(3, 'cs', 'child');

        $reader = $this->reader();
        self::assertSame('/child', $reader->record(3, $this->locale())?->getPublicUrl());
        $this->database()->statement('UPDATE cms_page SET parent_id = 4 WHERE id = 2');
        self::assertNull($reader->record(3, $this->locale()));
    }

    public function testRecordSelectsOneContentRowAsTheNumberOfPublishedPagesGrows(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $reader = $this->reader();
        for ($id = 1; $id <= 1000; $id++) {
            $this->addRoot($id, $id === 1 ? null : 1, 0, 'content');
            $this->addTranslation($id, 'cs', CmsPublicationState::Published, 'Page ' . $id, '2020-01-01', content: '<p>' . $id . '</p>');
            $this->addRoute($id, 'cs', 'page-' . $id);
            if (!in_array($id, [25, 250, 1000], true)) {
                continue;
            }

            $queries = [];
            $observer = self::createStub(DatabaseObserverInterface::class);
            $observer->method('queryCompleted')->willReturnCallback(
                static function (string $sql, float $durationMs, bool $successful, array $bindings) use (&$queries): void {
                    $queries[] = [$sql, $bindings];
                },
            );
            $page = $this->environment()->getInstrumentation()->collect(
                fn() => $reader->record($id, $this->locale()),
                $observer,
            );

            self::assertSame('<p>' . $id . '</p>', $page?->getContent());
            self::assertCount(2, $queries);
            [$sql, $bindings] = $queries[0];
            $contentRows = $this->database()->select($sql, $bindings);
            self::assertCount(1, $contentRows, 'Published pages: ' . $id);
            self::assertSame($page->getContent(), $contentRows[0]['content']);
        }
    }

    public function testTreeNavigationPreservesSiblingOrderAndBatchesHydration(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        foreach ([
            [1, null, 0, 'Root'],
            [2, 1, 0, 'First child'],
            [3, 1, 1, 'Second child'],
            [4, 2, 0, 'Grandchild'],
        ] as [$id, $parentId, $sortOrder, $title]) {
            $this->addRoot($id, $parentId, $sortOrder, 'content');
            $this->addTranslation($id, 'cs', CmsPublicationState::Published, $title, '2020-01-01 00:00:00');
            $this->addRoute($id, 'cs', 'page-' . $id);
        }
        $reader = $this->reader();
        $locale = $this->locale();
        $grandchild = $reader->record(4, $locale);
        self::assertNotNull($grandchild);

        $children = $this->environment()->getInstrumentation()->collect(
            static function (DatabaseMeasurements $measurements) use ($reader, $locale): array {
                $children = $reader->children(1, $locale);
                self::assertSame(2, $measurements->queryCount());

                return $children;
            },
        );
        self::assertSame([2, 3], $this->ids($children));

        $ancestors = $this->environment()->getInstrumentation()->collect(
            static function (DatabaseMeasurements $measurements) use ($reader, $locale, $grandchild): array {
                $ancestors = $reader->ancestors($grandchild, $locale);
                self::assertSame(2, $measurements->queryCount());

                return $ancestors;
            },
        );
        self::assertSame([1, 2], $this->ids($ancestors));
        self::assertSame([1], $this->ids($reader->children(null, $locale)));
        self::assertSame(2, $reader->parent($grandchild, $locale)?->getId());
    }

    public function testSearchUsesVisibleContentOnly(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addRoot(1, null, 0, 'content');
        $this->addRoot(2, null, 1, 'content');
        $this->addTranslation(1, 'cs', CmsPublicationState::Published, 'Public', '2020-01-01 00:00:00', content: '<p>Archive body</p>');
        $this->addTranslation(2, 'cs', CmsPublicationState::Draft, 'Draft', null, content: '<p>Archive body</p>');
        $this->addRoute(1, 'cs', 'public');
        $this->addRoute(2, 'cs', 'draft');

        $this->addRoot(3, 2, 0, 'content');
        $this->addTranslation(3, 'cs', CmsPublicationState::Published, 'Child', '2020-01-01 00:00:00', 'Archive 50%');
        $this->addRoute(3, 'cs', 'child');
        $this->addRoot(4, null, 0, 'content', deletedAt: '2025-01-01 00:00:00');
        $this->addRoot(5, 4, 0, 'content');
        $this->addTranslation(5, 'cs', CmsPublicationState::Published, 'Archive', '2020-01-01 00:00:00');
        $this->addRoute(5, 'cs', 'hidden-child');

        $reader = $this->reader();
        self::assertSame([1, 3], $this->ids($reader->search($this->locale(), 'Archive')));
        $matches = $reader->searchSummaries($this->locale(), ' Archive ', limit: 1);
        self::assertCount(1, $matches);
        self::assertSame(1, $matches[0]->getId());
        self::assertSame('<p>Archive body</p>', $matches[0]->getDescription());
        $escaped = $reader->searchSummaries($this->locale(), '%');
        self::assertCount(1, $escaped);
        self::assertSame(3, $escaped[0]->getId());
        self::assertSame('/child', $escaped[0]->getPublicUrl());
        self::assertSame('Archive 50%', $escaped[0]->getDescription());
        self::assertSame([], $reader->searchSummaries($this->locale(), 'Draft'));
        self::assertSame([], $reader->search($this->locale(), 'Draft'));
    }

    public function testLanguageAlternativesAndSitemapKeepHierarchyAndRouteSemantics(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addLanguage('en', enabled: true, default: false, order: 2);
        foreach ([1, 2] as $id) {
            $this->addRoot($id, $id === 1 ? null : 1, 0, $id === 1 ? 'default' : 'content');
            foreach (['cs', 'en'] as $locale) {
                $this->addTranslation($id, $locale, CmsPublicationState::Published, 'Page ' . $id, '2020-01-01 00:00:00');
                $this->addRoute($id, $locale, $id === 1 ? 'root' : 'root/child');
            }
        }
        $reader = $this->reader();
        $locale = $this->locale();

        $links = $this->environment()->getInstrumentation()->collect(
            static function (DatabaseMeasurements $measurements) use ($reader, $locale): array {
                $links = iterator_to_array($reader->links($locale));
                self::assertSame(1, $measurements->queryCount());

                return $links;
            },
        );
        self::assertSame(['/root', '/root/child', '/en/root', '/en/root/child'], array_map(static fn($link): string => $link->getPublicUrl(), $links));

        $alternatives = $reader->languageAlternatives(2, $locale);
        self::assertSame(['cs', 'en'], array_map(static fn($alternative): string => $alternative->getLocale(), $alternatives));
        self::assertSame(['/root/child', '/en/root/child'], array_map(static fn($alternative): string => $alternative->getPublicUrl(), $alternatives));
        self::assertTrue($reader->isPublicInAnyLocale(2));

        $entries = $this->environment()->getInstrumentation()->collect(
            static function (DatabaseMeasurements $measurements) use ($reader, $locale): array {
                $entries = iterator_to_array($reader->sitemapEntries($locale));
                self::assertSame(1, $measurements->queryCount());

                return $entries;
            },
        );
        self::assertSame(['/root', '/root/child'], array_map(static fn($entry): string => $entry->getPublicUrl(), $entries));
        self::assertSame('content', $entries[1]->getTemplateKey());
        self::assertSame('2026-01-04', $entries[1]->getUpdatedAt()->format('Y-m-d'));
    }

    public function testTargetedLinksReadOnlyAvailableTranslationsInOneBatch(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addLanguage('en', enabled: false, default: false, order: 2);
        $this->addRoot(1, null, 0, 'untranslated-parent');
        $this->addRoot(2, 1, 0, 'rules');
        $this->addRoot(3, null, 0, 'deleted-parent', deletedAt: '2020-01-01');
        $this->addRoot(4, 3, 0, 'hidden-child');
        $this->addRoot(5, null, 0, 'other');
        foreach ([2, 4, 5] as $id) {
            foreach (['cs', 'en'] as $locale) {
                $this->addTranslation($id, $locale, CmsPublicationState::Published, 'Page', '2020-01-01');
                $this->addRoute($id, $locale, 'page-' . $id);
            }
        }
        $this->addRoot(6, null, 0, 'draft');
        $this->addTranslation(6, 'cs', CmsPublicationState::Draft, 'Draft', null);
        $this->addRoute(6, 'cs', 'draft');
        $reader = $this->reader();
        $resolution = $this->locale();

        $this->environment()->getInstrumentation()->collect(
            static function (DatabaseMeasurements $measurements) use ($reader, $resolution): void {
                $links = iterator_to_array($reader->links($resolution, ['rules', 2, 2, 4, 6, 999]));
                self::assertCount(1, $links);
                self::assertSame('/page-2', $links[0]->getPublicUrl());
                self::assertSame(1, $measurements->queryCount());
            },
        );
    }

    public function testUnavailableModuleShortCircuitsEveryPublicProjection(): void
    {
        $this->addLanguage('cs', enabled: true, default: true, order: 1);
        $this->addRoot(1, null, 0, 'content');
        $this->addTranslation(1, 'cs', CmsPublicationState::Published, 'Page', '2020-01-01');
        $this->addRoute(1, 'cs', 'page');
        $reader = $this->environment()->createReader(moduleEnabled: false);

        self::assertNull($reader->record(1, $this->locale()));
        self::assertSame([], $reader->children(null, $this->locale()));
        self::assertSame([], iterator_to_array($reader->sitemapEntries($this->locale())));
        self::assertFalse($reader->isPublicInAnyLocale(1));
    }

    private function environment(): PublishedPageIntegrationEnvironment
    {
        return $this->environment ?? throw new LogicException('Public integration environment is not initialized.');
    }

    private function database(): Database
    {
        return $this->environment()->getDatabase();
    }

    private function reader(): PublishedPageReadModel
    {
        return $this->environment()->createReader();
    }

    private function locale(): PublicLocaleResolution
    {
        return PublicLocaleResolution::route('cs', 'cs', '');
    }

    private function addLanguage(string $code, bool $enabled, bool $default, int $order): void
    {
        $this->database()->statement(
            'INSERT INTO system_language VALUES (?,?,?,?)',
            [$code, $enabled ? 1 : 0, $order, $default ? 1 : 0],
        );
    }

    private function addRoot(
        int $pageId,
        ?int $parentId,
        int $sortOrder,
        string $templateKey,
        ?string $deletedAt = null,
    ): void {
        $this->database()->statement(
            'INSERT INTO cms_page (id,parent_id,sort_order,template_key,created_at,updated_at,deleted_at) VALUES (?,?,?,?,?,?,?)',
            [$pageId, $parentId, $sortOrder, $templateKey, '2026-01-01 00:00:00', '2026-01-02 00:00:00', $deletedAt],
        );
    }

    private function addTranslation(
        int $pageId,
        string $locale,
        CmsPublicationState $state,
        string $title,
        ?string $publishedAt,
        ?string $summary = null,
        ?string $content = null,
        ?string $pageTitle = null,
        ?string $metaDescription = null,
        ?string $keywords = null,
    ): void {
        $this->database()->statement(
            'INSERT INTO cms_page_translation (page_id,locale,publication_state,title,summary,content,page_title,meta_description,keywords,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$pageId, $locale, $state->value, $title, $summary, $content, $pageTitle, $metaDescription, $keywords, $publishedAt, '2026-01-01 00:00:00', '2026-01-03 00:00:00'],
        );
    }

    private function addRoute(int $pageId, string $locale, string $path, ?string $deletedAt = null): void
    {
        $this->database()->statement(
            'INSERT INTO cms_route (module_code,entity_id,locale,path,created_at,updated_at,deleted_at) VALUES (?,?,?,?,?,?,?)',
            ['cms.page', $pageId, $locale, $path, '2026-01-01 00:00:00', '2026-01-04 00:00:00', $deletedAt],
        );
    }

    private function addFile(
        int $fileId,
        int $pageId,
        string $usage,
        string $kind,
        int $sortOrder,
        ?string $assetId = null,
        ?string $sourceVersion = null,
        ?string $storagePath = null,
    ): void {
        $this->database()->statement(
            'INSERT INTO system_file (id,module_code,entity_id,`usage`,kind,media_category,asset_id,source_version,storage_path,original_filename,extension,mime_type,file_size,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$fileId, 'cms.page', $pageId, $usage, $kind, $kind === 'image' ? 'image' : 'document', $assetId, $sourceVersion, $storagePath, (string) $fileId, $kind === 'image' ? 'jpg' : 'pdf', $kind === 'image' ? 'image/jpeg' : 'application/pdf', 123, $sortOrder, '2026-01-01 00:00:00', '2026-01-02 00:00:00'],
        );
    }

    /**
     * @param list<PublishedPage> $pages
     * @return list<int>
     */
    private function ids(array $pages): array
    {
        return array_map(static fn(PublishedPage $page): int => $page->getId(), $pages);
    }
}
