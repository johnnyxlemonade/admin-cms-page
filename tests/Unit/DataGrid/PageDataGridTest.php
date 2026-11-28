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

namespace Lemonade\Cms\Page\Tests\Unit\DataGrid;

use Lemonade\Admin\Action\ModuleActionRegistry;
use Lemonade\Admin\Action\Presentation\ModuleActionPresentationFactory;
use Lemonade\Admin\Auth\AuthenticatedUser;
use Lemonade\Admin\Authorization\AuthorizationService;
use Lemonade\Admin\Authorization\CurrentPrincipalProviderInterface;
use Lemonade\Admin\DataGrid\DataGridRowDefinition;
use Lemonade\Admin\DataGrid\Query\DataGridQuery;
use Lemonade\Admin\File\FileReadModel;
use Lemonade\Admin\Localization\LanguageRegistry;
use Lemonade\Admin\Module\AdminModuleRegistry;
use Lemonade\Admin\Module\AdminModuleRouteResolver;
use Lemonade\Admin\Navigation\AdminNavigationGroupRegistry;
use Lemonade\Admin\Presentation\AdminThumbnailComponent;
use Lemonade\Admin\Presentation\Models\AdminFileModel;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Page\Actions\PageActionRegistrar;
use Lemonade\Cms\Page\DataGrid\PageDataGrid;
use Lemonade\Cms\Page\Models\PageModel;
use Lemonade\Cms\Page\ModuleManifest;
use Lemonade\Cms\Page\Template\PageTemplateDefinition;
use Lemonade\Cms\Page\Template\PageTemplateProviderInterface;
use Lemonade\Framework\Cache\CacheManager;
use Lemonade\Framework\Cache\Store\ArrayCacheItemPool;
use Lemonade\Framework\Database\Connection\ConnectionInterface;
use Lemonade\Framework\Database\Database;
use Lemonade\Framework\Database\DatabaseDriverInterface;
use Lemonade\Framework\Database\DatabaseResultInterface;
use Lemonade\Framework\Image\Value\ImageDimensions;
use Lemonade\Framework\Image\Value\ImageFormat;
use Lemonade\Framework\Image\Value\ImageQuality;
use Lemonade\Framework\Image\Value\ImageVariantDefinition;
use Lemonade\Framework\Localization\TranslatorInterface;
use Lemonade\Framework\Routing\ControllerAction;
use Lemonade\Framework\Routing\Router;
use Lemonade\Framework\Routing\UrlGenerator;
use Lemonade\Image\ImageUrlGenerator;
use Lemonade\Image\ImageVariantRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Overuje Pages specificky kontrakt hierarchickeho DataGridu
 */
final class PageDataGridTest extends TestCase
{
    /**
     * Grid bez strankovani zachovava pozadovanou page size i pro prazdny vysledek
     */
    public function testResultPreservesRequestedPageSize(): void
    {
        $grid = $this->grid([[], []]);

        $page = $grid->execute($this->query());

        self::assertSame(5000, $page->perPage());
        self::assertSame(0, $page->total());
    }

    /**
     * Titulek stranky pouziva shared thumbnail z file usage
     */
    public function testTitleCellContainsPageThumbnail(): void
    {
        $grid = $this->grid([
            [[
                'id' => 7,
                'owner_id' => 0,
                'parent_id' => null,
                'sort_order' => 0,
                'template_key' => 'content',
                'updated_at' => '2026-10-19 10:00:00',
                'deleted_at' => null,
            ]],
            [[
                'page_id' => 7,
                'title' => 'Kontakt',
                'publication_state' => 1,
                'published_at' => null,
                'canonical_path' => 'kontakt',
            ]],
            [[
                'id' => 31,
                'module_code' => 'cms.page',
                'entity_id' => 7,
                'usage' => 'thumbnail',
                'kind' => 'image',
                'media_category' => 'image',
                'original_filename' => 'kontakt.jpg',
                'display_name' => null,
                'caption' => null,
                'extension' => 'jpg',
                'mime_type' => 'image/jpeg',
                'file_size' => 1024,
                'width' => 1200,
                'height' => 800,
                'sort_order' => 0,
            ]],
        ]);

        $page = $grid->execute($this->query());
        $row = $page->items()[0]->toArray();
        $titleCell = $row['cells']['title'];
        self::assertIsArray($titleCell);
        self::assertArrayHasKey(0, $titleCell);
        $title = $titleCell[0];
        self::assertIsArray($title);
        self::assertArrayHasKey('secondary', $title);
        self::assertArrayHasKey('thumbnail', $title);
        $thumbnail = $title['thumbnail'] ?? null;
        self::assertIsArray($thumbnail);
        self::assertArrayHasKey('url', $thumbnail);

        self::assertSame('thumbnail', $title['type']);
        self::assertSame('Kontakt', $title['value']);
        self::assertSame('/kontakt', $title['secondary'] ?? null);
        self::assertSame('/api/image/admin-datagrid/31', $thumbnail['url']);
        self::assertSame('page_template.content', $row['cells']['template']);
    }

    /**
     * Root bez zvolene jazykove mutace nevystupuje jako novy zaznam
     */
    public function testMissingLocaleTranslationIsNotPresentedAsNewRecord(): void
    {
        $grid = $this->grid([
            [$this->pageRow(7)],
            [],
        ]);

        $result = $grid->execute($this->query(locale: 'en'));

        self::assertSame(0, $result->total());
        self::assertSame([], $result->items());
    }

    /**
     * Prazdna existujici mutace pouziva shared placeholder a ulozeny stav
     */
    public function testExistingEmptyTranslationUsesSharedPlaceholderAndPersistedState(): void
    {
        $grid = $this->grid([
            [$this->pageRow(7)],
            [$this->translationRow(7, null, CmsPublicationState::New)],
            [],
        ]);

        $row = $grid->execute($this->query(locale: 'en'))->items()[0]->toArray();

        self::assertSame('admin.datagrid.untitled', $this->cellValue($row, 'title'));
        self::assertSame('admin.status.new', $this->cellValue($row, 'state'));
    }

    /**
     * Draft i publikovana mutace zustavaji ve zvolenem locale viditelne
     */
    public function testDraftAndPublishedTranslationsKeepTheirPublicationState(): void
    {
        $grid = $this->grid([
            [
                $this->pageRow(7, sortOrder: 0),
                $this->pageRow(8, sortOrder: 1),
            ],
            [
                $this->translationRow(7, 'Draft', CmsPublicationState::Draft),
                $this->translationRow(8, 'Published', CmsPublicationState::Published),
            ],
            [],
        ]);

        $rows = array_map(
            static fn(DataGridRowDefinition $row): array => $row->toArray(),
            $grid->execute($this->query(locale: 'en'))->items(),
        );

        self::assertSame('admin.status.draft', $this->cellValue($rows[0], 'state'));
        self::assertSame('admin.status.published', $this->cellValue($rows[1], 'state'));
    }

    /**
     * Grid vzdy zachova canonical preorder podle poradi sourozencu
     */
    public function testRowsFollowCanonicalSiblingPreorder(): void
    {
        $grid = $this->grid([
            [
                $this->pageRow(4, parentId: 1, sortOrder: 1),
                $this->pageRow(2, sortOrder: 1),
                $this->pageRow(3, parentId: 1, sortOrder: 0),
                $this->pageRow(1, sortOrder: 0),
            ],
            [
                $this->translationRow(1, 'Z root', CmsPublicationState::Draft),
                $this->translationRow(2, 'A root', CmsPublicationState::Draft),
                $this->translationRow(3, 'Z child', CmsPublicationState::Draft),
                $this->translationRow(4, 'A child', CmsPublicationState::Draft),
            ],
            [],
        ]);

        $ids = array_map(
            static fn(DataGridRowDefinition $row): int => (int) $row->toArray()['id'],
            $grid->execute($this->query())->items(),
        );

        self::assertSame([1, 3, 4, 2], $ids);
    }

    /**
     * Auditni metadata oddeli datum a uzivatele pro smazany zaznam
     */
    public function testDeletedRowUsesStackedAuditMetadata(): void
    {
        $page = array_replace($this->pageRow(7), [
            'created_at' => '2026-10-20 08:00:00',
            'created_by_name' => 'Creator',
            'updated_at' => '2026-10-21 09:00:00',
            'updated_by_name' => 'Editor',
            'deleted_at' => '2026-10-22 10:00:00',
            'deleted_by_name' => 'Deleter',
        ]);
        $grid = $this->grid([
            [$page],
            [$this->translationRow(7, 'Deleted', CmsPublicationState::Draft)],
            [],
        ]);

        $row = $grid->execute($this->query(status: 'deleted'))->items()[0]->toArray();

        self::assertSame(['value' => '20. 10. 2026 08:00', 'secondary' => 'Creator'], $this->stackedCell($row, 'createdAt'));
        self::assertSame(['value' => '21. 10. 2026 09:00', 'secondary' => 'Editor'], $this->stackedCell($row, 'updatedAt'));
        self::assertSame(['value' => '22. 10. 2026 10:00', 'secondary' => 'Deleter'], $this->stackedCell($row, 'deletedAt'));
    }

    /**
     * Obnoveny zaznam zobrazi obnovujiciho uzivatele a prazdne smazani
     */
    public function testRestoredRowUsesUpdatedMetadataAndDeletedFallback(): void
    {
        $page = array_replace($this->pageRow(7), [
            'created_at' => '2026-10-20 08:00:00',
            'created_by_name' => 'Creator',
            'updated_at' => '2026-10-22 11:00:00',
            'updated_by_name' => 'Restorer',
            'deleted_at' => null,
            'deleted_by_name' => null,
        ]);
        $grid = $this->grid([
            [$page],
            [$this->translationRow(7, 'Restored', CmsPublicationState::Draft)],
            [],
        ]);

        $row = $grid->execute($this->query())->items()[0]->toArray();

        self::assertSame(['value' => '22. 10. 2026 11:00', 'secondary' => 'Restorer'], $this->stackedCell($row, 'updatedAt'));
        self::assertSame(['value' => '—', 'secondary' => '—'], $this->stackedCell($row, 'deletedAt'));
    }

    /**
     * Chybejici mutace rodice je zobrazena pouze jako stromovy kontext potomka
     */
    public function testMissingAncestorTranslationIsMarkedAsStructuralContext(): void
    {
        $grid = $this->grid([
            [
                $this->pageRow(7, sortOrder: 0),
                $this->pageRow(8, parentId: 7, sortOrder: 0),
            ],
            [$this->translationRow(8, 'Child', CmsPublicationState::Draft)],
            [],
        ]);

        $result = $grid->execute($this->query(locale: 'en'));
        $rows = array_map(
            static fn(DataGridRowDefinition $row): array => $row->toArray(),
            $result->items(),
        );

        self::assertSame(1, $result->total());
        self::assertSame('page.list.structural_context', $this->cellValue($rows[0], 'title'));
        self::assertSame('page.list.structural_context_state', $this->cellValue($rows[0], 'state'));
        self::assertSame('Child', $this->cellValue($rows[1], 'title'));
        $tree = $rows[1]['tree'] ?? null;
        self::assertIsArray($tree);
        self::assertSame(7, $tree['parentId']);
    }

    /**
     * Explicitni locale filtr zachova existujici mutaci i bez enabled lookupu
     */
    public function testExistingTranslationRemainsVisibleForExplicitDisabledLocale(): void
    {
        $grid = $this->grid([
            [$this->pageRow(7)],
            [$this->translationRow(7, 'Archiv', CmsPublicationState::Draft)],
            [],
        ]);

        $row = $grid->execute($this->query(locale: 'de'))->items()[0]->toArray();

        self::assertSame('Archiv', $this->cellValue($row, 'title'));
        self::assertSame('admin.status.draft', $this->cellValue($row, 'state'));
    }

    /**
     * Locale filtr nabizi aktivni jazyky i deaktivovany jazyk s mutaci
     */
    public function testDataGridLocalesIncludeDisabledLanguageWithTranslation(): void
    {
        $capturedSql = '';
        $result = self::createStub(DatabaseResultInterface::class);
        $result->method('result_array')->willReturn([
            ['code' => 'cs', 'name' => 'Čeština'],
            ['code' => 'en', 'name' => 'English'],
        ]);
        $driver = self::createStub(DatabaseDriverInterface::class);
        $driver->method('protect_identifiers')->willReturnCallback(
            static fn(string $identifier): string => $identifier,
        );
        $driver->method('query')->willReturnCallback(
            static function (string $sql) use (&$capturedSql, $result): DatabaseResultInterface {
                $capturedSql = $sql;

                return $result;
            },
        );

        $locales = (new PageModel($driver))->dataGridLocales();

        self::assertSame(['cs', 'en'], array_column($locales, 'code'));
        self::assertStringContainsString('LEFT JOIN cms_page_translation AS translation ON translation.locale = language.code', $capturedSql);
        self::assertStringContainsString('language.enabled = 1 OR translation.id IS NOT NULL', $capturedSql);
    }

    /**
     * Editor locale JOIN predava identitu stranky jako binding
     */
    public function testEditorLocalesBindPageIdentityInJoin(): void
    {
        $capturedSql = '';
        $capturedBindings = [];
        $result = self::createStub(DatabaseResultInterface::class);
        $result->method('result_array')->willReturn([]);
        $driver = self::createStub(DatabaseDriverInterface::class);
        $driver->method('protect_identifiers')->willReturnCallback(
            static fn(string $identifier): string => $identifier,
        );
        $driver->method('query')->willReturnCallback(
            static function (string $sql, array $bindings = []) use (&$capturedSql, &$capturedBindings, $result): DatabaseResultInterface {
                $capturedSql = $sql;
                $capturedBindings = $bindings;

                return $result;
            },
        );

        (new PageModel($driver))->editorLocales(37);

        self::assertStringContainsString('translation.page_id = ?', $capturedSql);
        self::assertSame([37], $capturedBindings);
    }

    /**
     * Canonical route JOIN predava stabilni kod modulu jako binding
     */
    public function testTranslationProjectionBindsModuleCodeInJoin(): void
    {
        $capturedSql = '';
        $capturedBindings = [];
        $result = self::createStub(DatabaseResultInterface::class);
        $result->method('result_array')->willReturn([]);
        $driver = self::createStub(DatabaseDriverInterface::class);
        $driver->method('protect_identifiers')->willReturnCallback(
            static fn(string $identifier): string => $identifier,
        );
        $driver->method('query')->willReturnCallback(
            static function (string $sql, array $bindings = []) use (&$capturedSql, &$capturedBindings, $result): DatabaseResultInterface {
                $capturedSql = $sql;
                $capturedBindings = $bindings;

                return $result;
            },
        );

        (new PageModel($driver))->translationsForLocale('cs');

        self::assertStringContainsString('route.module_code = ?', $capturedSql);
        self::assertSame(['cms.page', 'cs'], $capturedBindings);
    }

    /**
     * Own-only strom filtruje root zaznamy v SQL a cizi predky nacita davkove
     */
    public function testOwnershipTreeScopeLoadsOnlyOwnedRootsAndRequiredAncestors(): void
    {
        $queries = [];
        $rows = [
            [$this->pageRow(8, parentId: 7, ownerId: 42)],
            [$this->pageRow(7, ownerId: 9)],
        ];
        $driver = self::createStub(DatabaseDriverInterface::class);
        $driver->method('protect_identifiers')->willReturnCallback(
            static fn(string $identifier): string => $identifier,
        );
        $driver->method('query')->willReturnCallback(
            function (string $sql) use (&$queries, &$rows): DatabaseResultInterface {
                $queries[] = $sql;
                $resultRows = array_shift($rows);
                self::assertIsArray($resultRows);
                $result = self::createStub(DatabaseResultInterface::class);
                $result->method('result_array')->willReturn($resultRows);

                return $result;
            },
        );

        $tree = (new PageModel($driver))->treeWithDeleted(42);

        self::assertSame([8, 7], array_map(static fn(array $row): int => (int) $row['id'], $tree));
        self::assertCount(2, $queries);
        self::assertStringContainsString('owner_id = ?', $queries[0]);
        self::assertStringContainsString('id IN (?)', $queries[1]);
        self::assertStringNotContainsString('owner_id = ?', $queries[1]);
    }

    /**
     * Cizi predek vlastni stranky zustava pouze neinteraktivnim kontextem
     */
    public function testForeignAncestorHasNoUrlOrRowActions(): void
    {
        $grid = $this->grid([
            [$this->pageRow(8, parentId: 7, ownerId: 0)],
            [$this->pageRow(7, ownerId: 9)],
            [
                $this->translationRow(7, 'Foreign parent', CmsPublicationState::Draft),
                $this->translationRow(8, 'Owned child', CmsPublicationState::Draft),
            ],
            [],
        ], ['cms.page.view_own', 'cms.page.edit_own']);

        $result = $grid->execute($this->query(locale: 'en'));
        $rows = array_map(
            static fn(DataGridRowDefinition $row): array => $row->toArray(),
            $result->items(),
        );
        $parentTitle = $rows[0]['cells']['title'][0] ?? null;
        $childTitle = $rows[1]['cells']['title'][0] ?? null;

        self::assertSame(1, $result->total());
        self::assertIsArray($parentTitle);
        self::assertNull($parentTitle['url'] ?? null);
        self::assertSame([], $rows[0]['actions']);
        self::assertIsArray($childTitle);
        self::assertIsString($childTitle['url'] ?? null);
        self::assertSame('edit', $rows[1]['actions'][0]['key']);
    }

    /**
     * Vytvori grid nad predanymi DB-free vysledky dotazu
     *
     * @param list<list<array<string,mixed>>> $queryRows
     * @param list<string> $permissions
     */
    private function grid(array $queryRows, array $permissions = []): PageDataGrid
    {
        $results = [];
        foreach ($queryRows as $rows) {
            $result = self::createStub(DatabaseResultInterface::class);
            $result->method('result_array')->willReturn($rows);
            $results[] = $result;
        }
        $driver = self::createStub(DatabaseDriverInterface::class);
        $driver->method('protect_identifiers')->willReturnCallback(
            static fn(string $identifier): string => $identifier,
        );
        $driver->method('query')->willReturnCallback(
            static function () use (&$results): DatabaseResultInterface {
                $result = array_shift($results);
                if (!$result instanceof DatabaseResultInterface) {
                    throw new \LogicException('Unexpected PageDataGrid query.');
                }

                return $result;
            },
        );
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('select')->willReturnCallback(
            static function (string $sql) use ($permissions): array {
                if (!str_contains($sql, 'system_role_permission')) {
                    return [];
                }

                return array_map(
                    static fn(string $code): array => ['code' => $code, 'name_key' => $code, 'module_code' => 'cms.page'],
                    $permissions,
                );
            },
        );
        $database = new Database($connection, $driver);
        $languages = new LanguageRegistry(
            $database,
            new CacheManager(new ArrayCacheItemPool()),
        );
        $principal = self::createStub(CurrentPrincipalProviderInterface::class);
        $principal->method('currentUser')->willReturn(new AuthenticatedUser(0, 'fixture@example.test'));
        $authorization = new AuthorizationService($principal, $database);
        $translator = self::createStub(TranslatorInterface::class);
        $translator->method('get')->willReturnCallback(
            static fn(string $key): string => $key,
        );
        $moduleRegistry = new AdminModuleRegistry(new AdminNavigationGroupRegistry());
        $moduleRegistry->register(new ModuleManifest());
        $routes = new AdminModuleRouteResolver($moduleRegistry);
        $router = new Router();
        $router->getNamed(
            'admin.cms.module.edit',
            '/admin/cms/{module}/{id}/edit',
            ControllerAction::for('TestController', 'edit'),
        );
        $router->getNamed(
            'api.image.show',
            '/api/image/{variant}/{fileId}',
            ControllerAction::for('TestController', 'show'),
        );
        $urls = new UrlGenerator($router);
        $actions = new ModuleActionRegistry();
        (new PageActionRegistrar($actions))->register();
        $actionPresentation = new ModuleActionPresentationFactory(
            $actions,
            $routes,
            $authorization,
            $translator,
            $urls,
        );
        $variants = new ImageVariantRegistry();
        $variants->register(
            variant: 'admin-datagrid',
            definition: new ImageVariantDefinition(
                dimensions: new ImageDimensions(32, 32),
                format: ImageFormat::Webp,
                quality: ImageQuality::fromInt(82),
            ),
        );

        $templates = self::createStub(PageTemplateProviderInterface::class);
        $templates->method('templates')->willReturn([
            new PageTemplateDefinition('content', 'page_template.content'),
            new PageTemplateDefinition('auctions', 'page_template.auctions'),
            new PageTemplateDefinition('rentals', 'page_template.rentals'),
        ]);

        return new PageDataGrid(
            new PageModel($driver),
            $languages,
            $authorization,
            $translator,
            $actionPresentation,
            $routes,
            $urls,
            new AdminFileModel($driver, new FileReadModel($driver)),
            new AdminThumbnailComponent(new ImageUrlGenerator($urls, $variants)),
            $templates,
        );
    }

    /**
     * Vytvori vychozi dotaz stromoveho gridu
     */
    private function query(string $locale = 'cs', string $status = 'active'): DataGridQuery
    {
        return new DataGridQuery(
            page: 1,
            pageSize: 5000,
            sortKey: '',
            sortDirection: '',
            search: '',
            filters: ['locale' => $locale, 'status' => $status],
        );
    }

    /**
     * Vytvori lokalizovanou DataGrid projekci stranky
     *
     * @return array<string,mixed>
     */
    private function translationRow(int $pageId, ?string $title, CmsPublicationState $state): array
    {
        return [
            'page_id' => $pageId,
            'title' => $title,
            'publication_state' => $state->value,
            'published_at' => $state === CmsPublicationState::Published ? '2026-10-20 10:00:00' : null,
            'canonical_path' => $title === null ? null : strtolower($title),
        ];
    }

    /**
     * Vytvori root radek stromu pro DB-free DataGrid scenar
     *
     * @return array<string,mixed>
     */
    private function pageRow(
        int $pageId,
        ?int $parentId = null,
        int $sortOrder = 0,
        int $ownerId = 0,
    ): array {
        return [
            'id' => $pageId,
            'owner_id' => $ownerId,
            'parent_id' => $parentId,
            'sort_order' => $sortOrder,
            'template_key' => 'content',
            'updated_at' => '2026-10-20 10:00:00',
            'deleted_at' => null,
        ];
    }

    /**
     * Vrati textovou hodnotu serializovane typed bunky
     *
     * @param array<string,mixed> $row
     */
    private function cellValue(array $row, string $key): string
    {
        $cells = $row['cells'] ?? null;
        self::assertIsArray($cells);
        $cell = $cells[$key] ?? null;
        self::assertIsArray($cell);
        self::assertArrayHasKey(0, $cell);
        $presentation = $cell[0];
        self::assertIsArray($presentation);
        $value = $presentation['value'] ?? null;
        self::assertIsString($value);

        return $value;
    }

    /**
     * Vrati dva textove radky serializovane stacked bunky
     *
     * @param array<string,mixed> $row
     * @return array{value:string,secondary:string}
     */
    private function stackedCell(array $row, string $key): array
    {
        $cells = $row['cells'] ?? null;
        self::assertIsArray($cells);
        $cell = $cells[$key] ?? null;
        self::assertIsArray($cell);
        $presentation = $cell[0] ?? null;
        self::assertIsArray($presentation);
        self::assertSame('stacked', $presentation['type'] ?? null);
        self::assertIsString($presentation['value'] ?? null);
        self::assertIsString($presentation['secondary'] ?? null);

        return [
            'value' => $presentation['value'],
            'secondary' => $presentation['secondary'],
        ];
    }
}
