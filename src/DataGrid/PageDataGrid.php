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

namespace Lemonade\Cms\Page\DataGrid;

use DateTimeImmutable;
use Lemonade\Admin\Action\Presentation\ModuleActionPresentationFactory;
use Lemonade\Admin\Authorization\AuthorizationService;
use Lemonade\Admin\DataGrid\Action\DataGridRowActionDefinition;
use Lemonade\Admin\DataGrid\Cell\ScalarCell;
use Lemonade\Admin\DataGrid\Cell\StackedCell;
use Lemonade\Admin\DataGrid\Cell\StatusCell;
use Lemonade\Admin\DataGrid\Cell\StatusVariant;
use Lemonade\Admin\DataGrid\Cell\ThumbnailCell;
use Lemonade\Admin\DataGrid\Contract\DataGridProviderInterface;
use Lemonade\Admin\DataGrid\DataGridColumnDefinition;
use Lemonade\Admin\DataGrid\DataGridDefinition;
use Lemonade\Admin\DataGrid\DataGridFilterDefinition;
use Lemonade\Admin\DataGrid\DataGridResult;
use Lemonade\Admin\DataGrid\DataGridRowDefinition;
use Lemonade\Admin\DataGrid\DataGridTreeRowDefinition;
use Lemonade\Admin\DataGrid\Query\DataGridQuery;
use Lemonade\Admin\Icon\AdminIcon;
use Lemonade\Admin\Localization\LanguageRegistry;
use Lemonade\Admin\Module\AdminModuleRouteResolver;
use Lemonade\Admin\Presentation\AdminThumbnailComponent;
use Lemonade\Admin\Presentation\Models\AdminFileModel;
use Lemonade\Admin\Select\SelectOptionDefinition;
use Lemonade\Admin\Select\StaticSelectOptionSource;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Page\Hierarchy\PageHierarchy;
use Lemonade\Cms\Page\Models\PageModel;
use Lemonade\Cms\Page\Template\PageTemplateProviderInterface;
use Lemonade\Framework\Localization\TranslatorInterface;
use Lemonade\Framework\Routing\UrlGenerator;

/**
 * Projects the page hierarchy into the shared DataGrid
 */
final readonly class PageDataGrid implements DataGridProviderInterface
{
    /**
     * Creates the grid with page persistence and Admin presentation dependencies
     */
    public function __construct(
        private PageModel $pages,
        private LanguageRegistry $languages,
        private AuthorizationService $authorization,
        private TranslatorInterface $translator,
        private ModuleActionPresentationFactory $actionPresentation,
        private AdminModuleRouteResolver $routes,
        private UrlGenerator $urls,
        private AdminFileModel $files,
        private AdminThumbnailComponent $thumbnails,
        private PageTemplateProviderInterface $templates,
    ) {}

    /**
     * Returns the permission required to read the page grid
     */
    public function permission(): string
    {
        return 'cms.page.view_own';
    }

    /**
     * Defines hierarchical columns, views and filters without pagination
     */
    public function dataGridDefinition(): DataGridDefinition
    {
        return new DataGridDefinition(
            id: 'cms-page',
            columns: [
                new DataGridColumnDefinition('title', 'page.fields.title'),
                new DataGridColumnDefinition('state', 'page.fields.publication_state'),
                new DataGridColumnDefinition('template', 'page.fields.template', configurable: true),
                new DataGridColumnDefinition('sortOrder', 'page.fields.sort_order', configurable: true, visibleByDefault: false),
                new DataGridColumnDefinition('owner', 'page.fields.owner', class: 'd-none d-xl-table-cell', configurable: true, visibleByDefault: false),
                new DataGridColumnDefinition('createdAt', 'page.fields.created_at', configurable: true, visibleByDefault: false),
                new DataGridColumnDefinition('updatedAt', 'page.fields.updated_at', class: 'd-none d-xl-table-cell', configurable: true, visibleByDefault: false),
                new DataGridColumnDefinition('deletedAt', 'page.fields.deleted_at', configurable: true, visibleByDefault: false),
                new DataGridColumnDefinition('actions', 'admin.common.actions'),
            ],
            searchEnabled: true,
            filters: [
                new DataGridFilterDefinition('status', new StaticSelectOptionSource([
                    new SelectOptionDefinition('active', $this->translator->get('page.list.active')),
                    new SelectOptionDefinition('deleted', $this->translator->get('page.list.deleted')),
                ])),
                new DataGridFilterDefinition('state', new StaticSelectOptionSource([
                    new SelectOptionDefinition('new', $this->translator->get('admin.status.new')),
                    new SelectOptionDefinition('draft', $this->translator->get('admin.status.draft')),
                    new SelectOptionDefinition('published', $this->translator->get('admin.status.published')),
                ])),
                new DataGridFilterDefinition('locale', new StaticSelectOptionSource(array_map(
                    fn(array $language): SelectOptionDefinition => new SelectOptionDefinition($language['code'], $language['name']),
                    $this->pages->dataGridLocales(),
                ))),
                new DataGridFilterDefinition('parent', new StaticSelectOptionSource($this->parentFilterOptions())),
            ],
            defaultPageSize: 5000,
            maximumPageSize: 5000,
            defaultView: 'active',
            showAllView: false,
            treeColumnKey: 'title',
            paginationEnabled: false,
        );
    }

    /**
     * Returns filtered rows with the ancestors needed for tree context
     */
    public function execute(DataGridQuery $query): DataGridResult
    {
        $canViewAll = $this->authorization->hasPermission('cms.page.view');
        $ownerId = $canViewAll ? null : $this->authorization->currentUserId();
        if (!$canViewAll && $ownerId === null) {
            return new DataGridResult([], 1, $query->pageSize(), 0);
        }
        $locale = $query->filter('locale') ?? $this->languages->defaultLocale();
        $allRows = $this->pages->treeWithDeleted($ownerId);
        $translations = $this->pages->translationsForLocale(
            $locale,
            array_map(static fn(array $row): int => (int) $row['id'], $allRows),
        );
        $filtered = $this->filteredRows($allRows, $translations, $query, $canViewAll, $ownerId);
        $rows = $filtered['rows'];
        $hierarchyRows = array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'sort_order' => (int) $row['sort_order'],
            ],
            $rows,
        );
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $featuredImages = $this->files->findForEntities(
            module: 'cms.page',
            entityIds: array_map(static fn(array $page): int => (int) $page['id'], $rows),
            usage: 'thumbnail',
        );
        $templateLabels = [];
        foreach ($this->templates->templates() as $template) {
            $templateLabels[$template->getKey()] = $this->translator->get($template->getLabelKey());
        }
        $siblingMoves = $this->siblingMoves($allRows);
        $orderedRows = [];
        foreach ((new PageHierarchy($hierarchyRows))->preorder() as $id) {
            if (isset($byId[$id])) {
                $orderedRows[] = $this->row(
                    $byId[$id],
                    $translations[$id] ?? null,
                    $locale,
                    $siblingMoves[$id] ?? ['up' => false, 'down' => false],
                    $featuredImages[$id] ?? null,
                    $canViewAll || (int) ($byId[$id]['owner_id'] ?? 0) === $ownerId,
                    $templateLabels,
                );
            }
        }
        return new DataGridResult($orderedRows, 1, $query->pageSize(), $filtered['total']);
    }

    /**
     * Selects matching rows and adds their ancestors for tree context
     *
     * @param list<array<string,mixed>> $rows
     * @param array<int,array<string,mixed>> $translations
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    private function filteredRows(
        array $rows,
        array $translations,
        DataGridQuery $query,
        bool $canViewAll,
        ?int $ownerId,
    ): array {
        $matchingIds = [];
        foreach ($rows as $row) {
            if (!$canViewAll && (int) ($row['owner_id'] ?? 0) !== $ownerId) {
                continue;
            }
            $deleted = $row['deleted_at'] !== null;
            if (($query->filter('status') === 'deleted') !== $deleted) {
                continue;
            }
            $translation = $translations[(int) $row['id']] ?? null;
            if ($translation === null) {
                continue;
            }
            $state = (int) $translation['publication_state'];
            $requiredState = match ($query->filter('state')) {
                'new' => CmsPublicationState::New,
                'draft' => CmsPublicationState::Draft,
                'published' => CmsPublicationState::Published,
                default => null,
            };
            if ($requiredState !== null && $state !== $requiredState->value) {
                continue;
            }
            $parentFilter = $query->filter('parent');
            $parentId = $row['parent_id'] === null ? null : (int) $row['parent_id'];
            if ($parentFilter === 'root' && $parentId !== null) {
                continue;
            }
            if (is_string($parentFilter) && str_starts_with($parentFilter, 'page-')) {
                if ($parentId !== (int) substr($parentFilter, 5)) {
                    continue;
                }
            }
            $search = mb_strtolower(trim($query->search()));
            if ($search !== '' && !str_contains(mb_strtolower(
                (string) ($translation['title'] ?? '') . ' ' . (string) ($translation['canonical_path'] ?? ''),
            ), $search)) {
                continue;
            }
            $matchingIds[(int) $row['id']] = true;
        }
        $hierarchyRows = array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'sort_order' => (int) $row['sort_order'],
            ],
            $rows,
        );
        $hierarchy = new PageHierarchy($hierarchyRows);
        $total = count($matchingIds);
        foreach (array_keys($matchingIds) as $pageId) {
            foreach ($hierarchy->ancestorIds($pageId) as $ancestorId) {
                $matchingIds[$ancestorId] = true;
            }
        }

        return [
            'rows' => array_values(array_filter(
                $rows,
                static fn(array $row): bool => isset($matchingIds[(int) $row['id']]),
            )),
            'total' => $total,
        ];
    }

    /**
     * Builds a typed row with its tree parent metadata
     *
     * @param array<string,mixed> $page
     * @param array<string,mixed>|null $translation
     * @param array{up:bool,down:bool} $siblingMoves
     * @param array<string,string> $templateLabels
     * @param array{
     *     id:int,
     *     module_code:string,
     *     entity_id:int,
     *     usage:string,
     *     kind:string,
     *     original_filename:string,
     *     display_name:string|null,
     *     caption:string|null,
     *     extension:string,
     *     mime_type:string,
     *     file_size:int,
     *     width:int|null,
     *     height:int|null,
     * }|null $featuredImage
     */
    private function row(
        array $page,
        ?array $translation,
        string $locale,
        array $siblingMoves,
        ?array $featuredImage,
        bool $accessible,
        array $templateLabels,
    ): DataGridRowDefinition {
        $pageId = (int) $page['id'];
        $deleted = $page['deleted_at'] !== null;
        $ownerId = $page['owner_id'] === null ? null : (int) $page['owner_id'];
        $editable = $accessible && !$deleted && $this->authorization->canForOwner(
            'cms.page.edit',
            'cms.page.edit_own',
            $ownerId,
        );
        $hasTranslation = $translation !== null;
        $title = trim((string) ($translation['title'] ?? ''));
        $title = $hasTranslation
            ? ($title === '' ? $this->translator->get('admin.datagrid.untitled') : $title)
            : $this->translator->get('page.list.structural_context', ['locale' => $locale]);
        $state = $hasTranslation
            ? CmsPublicationState::tryFrom((int) $translation['publication_state']) ?? CmsPublicationState::New
            : null;
        $templateKey = (string) ($page['template_key'] ?? '');
        $templateLabel = $templateLabels[$templateKey]
            ?? ($templateKey === '' ? '—' : $templateKey . ' — ' . $this->translator->get('page.editor.template_unavailable'));

        return new DataGridRowDefinition(
            id: $pageId,
            cells: [
                'title' => new ThumbnailCell(
                    value: $title,
                    thumbnail: $featuredImage === null
                        ? $this->thumbnails->fallback(
                            fallback: null,
                            size: 'compact',
                            shape: 'rounded',
                        )
                        : $this->thumbnails->image(
                            fileId: (int) $featuredImage['id'],
                            alt: $title,
                            fallback: null,
                            size: 'compact',
                            shape: 'rounded',
                            presentation: 'datagrid',
                        ),
                    secondary: isset($translation['canonical_path']) && trim((string) $translation['canonical_path']) !== ''
                        ? '/' . ltrim((string) $translation['canonical_path'], '/')
                        : '',
                    url: $editable ? $this->editUrl($pageId, $locale) : null,
                ),
                'state' => $state === null
                    ? new StatusCell(
                        $this->translator->get('page.list.structural_context_state'),
                        StatusVariant::Muted,
                    )
                    : new StatusCell(
                        $this->translator->get('admin.status.' . match ($state) {
                            CmsPublicationState::New => 'new',
                            CmsPublicationState::Draft => 'draft',
                            CmsPublicationState::Published => 'published',
                        }),
                        $state === CmsPublicationState::Published ? StatusVariant::Success : StatusVariant::Muted,
                    ),
                'template' => new ScalarCell($templateLabel),
                'sortOrder' => new ScalarCell((int) $page['sort_order']),
                'owner' => new ScalarCell((string) ($page['owner_name'] ?? '—')),
                'createdAt' => $this->auditMetadataCell($page['created_at'] ?? null, $page['created_by_name'] ?? null),
                'updatedAt' => $this->auditMetadataCell($page['updated_at'] ?? null, $page['updated_by_name'] ?? null),
                'deletedAt' => $this->auditMetadataCell($page['deleted_at'] ?? null, $page['deleted_by_name'] ?? null),
            ],
            actions: $this->rowActions(
                $pageId,
                $deleted,
                $locale,
                $siblingMoves['up'],
                $siblingMoves['down'],
                $ownerId,
                $accessible,
            ),
            tree: new DataGridTreeRowDefinition($page['parent_id'] === null ? null : (int) $page['parent_id']),
        );
    }

    /**
     * Builds authorized edit, reorder and lifecycle actions
     *
     * @return list<DataGridRowActionDefinition>
     */
    private function rowActions(
        int $pageId,
        bool $deleted,
        string $locale,
        bool $canMoveUp,
        bool $canMoveDown,
        ?int $ownerId,
        bool $accessible,
    ): array {
        $actions = [];
        if ($accessible && !$deleted && $this->authorization->canForOwner('cms.page.edit', 'cms.page.edit_own', $ownerId)) {
            $actions[] = (new DataGridRowActionDefinition(
                key: 'edit',
                label: $this->translator->get('admin.common.edit'),
                url: $this->editUrl($pageId, $locale),
                method: 'GET',
            ))->withIcon(AdminIcon::PencilSquare);
            foreach (['move-up' => $canMoveUp, 'move-down' => $canMoveDown] as $actionKey => $visible) {
                if (!$visible || !$this->authorization->hasPermission('cms.page.edit')) {
                    continue;
                }
                $move = $this->actionPresentation->rowAction('cms.page', $actionKey, $pageId);
                if ($move !== null) {
                    $actions[] = $move;
                }
            }
        }
        $canChangeLifecycle = $accessible && ($deleted
            ? $this->authorization->canForOwner('cms.page.restore', 'cms.page.restore_own', $ownerId)
            : $this->authorization->canForOwner('cms.page.delete', 'cms.page.delete_own', $ownerId));
        if ($canChangeLifecycle) {
            $lifecycle = $this->actionPresentation->rowAction(
                'cms.page',
                $deleted ? 'restore' : 'delete',
                $pageId,
            );
            if ($lifecycle !== null) {
                $actions[] = $lifecycle;
            }
        }

        return $actions;
    }

    /**
     * Builds an edit URL that preserves the content locale
     */
    private function editUrl(int $pageId, string $locale): string
    {
        return $this->urls->route(
            $this->routes->managementRouteName('pages', 'edit'),
            ['module' => 'pages', 'id' => $pageId],
        ) . '?locale=' . rawurlencode($locale);
    }

    /**
     * Builds parent filter options in the default content locale
     *
     * @return list<SelectOptionDefinition>
     */
    private function parentFilterOptions(): array
    {
        $locale = $this->languages->defaultLocale();
        $rows = array_values(array_filter(
            $this->visibleTreeRows(),
            static fn(array $row): bool => $row['deleted_at'] === null,
        ));
        $translations = $this->pages->translationsForLocale(
            $locale,
            array_map(static fn(array $row): int => (int) $row['id'], $rows),
        );
        $hierarchy = new PageHierarchy(array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'sort_order' => (int) ($row['sort_order'] ?? 0),
            ],
            $rows,
        ));
        $options = [new SelectOptionDefinition('root', $this->translator->get('page.editor.root'))];
        foreach ($hierarchy->preorder() as $pageId) {
            $title = trim((string) ($translations[$pageId]['title'] ?? ''));
            $label = $title === ''
                ? $this->translator->get('page.list.untitled_locale', ['locale' => $locale]) . ' #' . $pageId
                : $title;
            $options[] = new SelectOptionDefinition(
                'page-' . $pageId,
                str_repeat('— ', $hierarchy->depth($pageId)) . $label,
            );
        }

        return $options;
    }

    /**
     * Returns owned pages with required ancestors without per-row queries
     *
     * @return list<array<string,mixed>>
     */
    private function visibleTreeRows(): array
    {
        $ownerId = $this->authorization->hasPermission('cms.page.view')
            ? null
            : $this->authorization->currentUserId();

        return $ownerId === null && !$this->authorization->hasPermission('cms.page.view')
            ? []
            : $this->pages->treeWithDeleted($ownerId);
    }

    /**
     * Displays an audit date with its actor
     */
    private function auditMetadataCell(mixed $date, mixed $actor): StackedCell
    {
        $date = trim((string) $date);
        $actor = trim((string) $actor);

        return new StackedCell(
            value: $this->formatDateTime($date),
            secondary: $date === '' || $actor === '' ? '—' : $actor,
        );
    }

    /**
     * Formats a date without seconds in the Admin locale
     */
    private function formatDateTime(mixed $value): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return '—';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text);
        if ($date === false) {
            return $text;
        }

        return $date->format(match ($this->translator->locale()) {
            'en' => 'M j, Y H:i',
            default => 'd. m. Y H:i',
        });
    }

    /**
     * Determines reorder availability from each active sibling group
     *
     * @param list<array<string,mixed>> $rows
     * @return array<int,array{up:bool,down:bool}>
     */
    private function siblingMoves(array $rows): array
    {
        $siblings = [];
        foreach ($rows as $row) {
            if ($row['deleted_at'] !== null) {
                continue;
            }
            $parentKey = $row['parent_id'] === null ? 'root' : 'page-' . (int) $row['parent_id'];
            $siblings[$parentKey][] = $row;
        }
        $moves = [];
        foreach ($siblings as $group) {
            usort(
                $group,
                static fn(array $left, array $right): int => [
                    (int) $left['sort_order'],
                    (int) $left['id'],
                ] <=> [
                    (int) $right['sort_order'],
                    (int) $right['id'],
                ],
            );
            $last = count($group) - 1;
            foreach ($group as $position => $row) {
                $moves[(int) $row['id']] = ['up' => $position > 0, 'down' => $position < $last];
            }
        }

        return $moves;
    }
}
