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

namespace Lemonade\Cms\Page;

use Lemonade\Admin\Action\Presentation\AdminActionFormDefinition;
use Lemonade\Admin\Authorization\AuthorizationService;
use Lemonade\Admin\DataGrid\DataGridIndexViewModel;
use Lemonade\Admin\DataGrid\DataGridPrimaryAction;
use Lemonade\Admin\Editor\AdminEditor\Header\AdminEditorHeaderContextDefinition;
use Lemonade\Admin\Editor\AdminEditor\Header\AdminEditorHeaderContextItem;
use Lemonade\Admin\Editor\AdminEditor\Rendering\AdminEditorRenderContext;
use Lemonade\Admin\Editor\EditorLoaded;
use Lemonade\Admin\Editor\Exception\EditorEntityNotFoundException;
use Lemonade\Admin\Icon\AdminIcon;
use Lemonade\Admin\Identity\LocalUserDirectory;
use Lemonade\Admin\Localization\LanguageRegistry;
use Lemonade\Admin\Module\AdminModuleRouteResolver;
use Lemonade\Admin\Page\Contract\ModuleEditorPageProviderInterface;
use Lemonade\Admin\Page\Contract\ModuleIndexPageProviderInterface;
use Lemonade\Admin\Page\ModulePage;
use Lemonade\Admin\Presentation\AdminFileUploadComponent;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Page\DataGrid\PageDataGrid;
use Lemonade\Cms\Page\Editor\PageAdminEditorDefinitionFactory;
use Lemonade\Cms\Page\Hierarchy\PageHierarchy;
use Lemonade\Cms\Page\Models\PageModel;
use Lemonade\Cms\Page\Template\PageTemplateProviderInterface;
use Lemonade\Framework\Localization\TranslatorInterface;
use Lemonade\Framework\Routing\UrlGenerator;

/**
 * Builds the page index and full-page editor
 */
final readonly class PageModulePageProvider implements ModuleIndexPageProviderInterface, ModuleEditorPageProviderInterface
{
    /**
     * Creates the page provider with its grid, editor and template dependencies
     */
    public function __construct(
        private PageDataGrid $grid,
        private AuthorizationService $authorization,
        private TranslatorInterface $translator,
        private UrlGenerator $urls,
        private AdminModuleRouteResolver $routes,
        private PageAdminEditorDefinitionFactory $adminEditorDefinitions,
        private AdminFileUploadComponent $files,
        private PageModel $pages,
        private PageTemplateProviderInterface $templates,
        private LanguageRegistry $languages,
        private LocalUserDirectory $users,
    ) {}

    /**
     * Returns the permission required to open the page index
     */
    public function indexPermission(): string
    {
        return 'cms.page.view_own';
    }

    /**
     * Builds the page index with an authorized create action
     */
    public function index(string $locale): ModulePage
    {
        $primaryAction = $this->authorization->hasPermission('cms.page.create')
            ? DataGridPrimaryAction::action(
                translationKey: 'page.actions.create',
                icon: AdminIcon::PlusLg,
                form: new AdminActionFormDefinition(
                    id: 'page-create-draft-form',
                    action: $this->urls->route(
                        name: $this->routes->managementRouteName('pages', 'store'),
                        params: ['module' => 'pages'],
                    ),
                    actionUrl: $this->urls->route(
                        name: $this->routes->managementRouteName('pages', 'ajax.create'),
                        params: ['module' => 'pages'],
                    ),
                    actionKey: 'create',
                    navigateToEditAfterCreate: true,
                ),
            )
            : null;
        $viewModel = new DataGridIndexViewModel(
            moduleCode: 'page',
            title: $this->translator->get('page.list.title'),
            description: $this->translator->get('page.list.description'),
            endpoint: $this->urls->route(
                name: 'admin.api.datagrid.index',
                params: ['module' => 'pages'],
            ),
            definition: $this->grid->dataGridDefinition(),
            primaryAction: $primaryAction,
            loadingText: $this->translator->get('page.list.loading'),
            emptyText: $this->translator->get('page.list.empty'),
            errorText: $this->translator->get('admin.datagrid.errorDescription'),
            gridClass: 'lm-datagrid--hierarchical',
        );

        return new ModulePage(
            view: 'admin::datagrid.index',
            title: $viewModel->title(),
            data: ['dataGrid' => $viewModel, 'locale' => $locale],
        );
    }

    /**
     * Rejects the unused full-page create route because the action creates a draft
     *
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     * @param array<string,mixed> $query
     */
    public function create(EditorLoaded $editor, array $errors, array $input, string $locale, array $query = []): ModulePage
    {
        throw new EditorEntityNotFoundException('CMS Page does not provide a full-page create editor.');
    }

    /**
     * Builds the editor for the selected page translation
     *
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     * @param array<string,mixed> $query
     */
    public function editor(EditorLoaded $editor, array $errors, array $input, string $locale, array $query = []): ModulePage
    {
        $locales = $editor->data()['locales'];
        $selected = $this->resolveContentLocale($locales, $query);
        $page = $editor->data()['page'];
        $otherPublishedLocale = array_filter(
            $page['translations'],
            static fn(array $translation): bool => $translation['locale'] !== $selected['code']
                && (int) $translation['publication_state'] === CmsPublicationState::Published->value,
        ) !== [];
        $page['translations'] = array_values(array_filter(
            $page['translations'],
            static fn(array $translation): bool => $translation['locale'] === $selected['code'],
        ));
        $translation = $page['translations'][0] ?? [];
        $canonicalPath = trim((string) ($translation['canonical_path'] ?? ''), '/');
        $context = count($locales) > 1
            ? $this->localeContext($locales, $selected['code'], (int) $page['id'])
            : null;
        $ownerId = $page['owner_id'] === null ? null : (int) $page['owner_id'];
        $canAssignOwner = $this->authorization->hasPermission('cms.page.assign_owner')
            && $this->authorization->canForOwner('cms.page.view', 'cms.page.view_own', $ownerId);
        $templateSelect = $this->templateSelect((string) ($page['template_key'] ?? ''));

        return new ModulePage(
            view: 'admin::editor',
            title: $this->translator->get('page.editor.title'),
            data: [
                'adminEditor' => $this->adminEditorDefinitions->create(
                    page: $page,
                    contentLocale: $selected['code'],
                    canPublish: $this->authorization->canForOwner(
                        'cms.page.publish',
                        'cms.page.publish_own',
                        $ownerId,
                    ),
                    parentOptions: $this->parentOptions((int) $page['id']),
                    templateOptions: $templateSelect['options'],
                    canAssignOwner: $canAssignOwner,
                    ownerOptions: $canAssignOwner ? $this->ownerOptions() : [],
                    context: $context,
                    featuredImageUpload: $this->files->collection(
                        module: 'cms.page',
                        entityId: (int) $page['id'],
                        usage: 'thumbnail',
                        labelKey: 'page.fields.thumbnail',
                        helpKey: 'page.editor.thumbnail.help',
                        alt: (string) ($translation['title'] ?? ''),
                    ),
                    galleryUpload: $this->files->collection(
                        module: 'cms.page',
                        entityId: (int) $page['id'],
                        usage: 'gallery',
                        labelKey: 'admin.file_upload.gallery',
                        helpKey: 'admin.file_upload.gallery_help',
                    ),
                    attachmentUpload: $this->files->collection(
                        module: 'cms.page',
                        entityId: (int) $page['id'],
                        usage: 'attachment',
                        labelKey: 'admin.file_upload.attachments',
                        helpKey: 'admin.file_upload.attachments_help',
                    ),
                    otherPublishedLocale: $otherPublishedLocale,
                    templateOptionLabelKeys: $templateSelect['optionLabelKeys'],
                ),
                'adminEditorContext' => new AdminEditorRenderContext(
                    values: [
                        'title' => (string) ($translation['title'] ?? ''),
                        'summary' => (string) ($translation['summary'] ?? ''),
                        'content' => (string) ($translation['content'] ?? ''),
                        'page_title' => (string) ($translation['page_title'] ?? ''),
                        'meta_description' => (string) ($translation['meta_description'] ?? ''),
                        'keywords' => (string) ($translation['keywords'] ?? ''),
                        'url_segment' => $canonicalPath === '' ? '' : basename($canonicalPath),
                        'parent_id' => $page['parent_id'] === null ? '' : 'page-' . (int) $page['parent_id'],
                        'template_key' => (string) ($page['template_key'] ?? ''),
                        'publication_state' => CmsPublicationState::from((int) ($translation['publication_state'] ?? CmsPublicationState::New->value))->getEditorValue(),
                        'published_at' => (string) ($translation['published_at'] ?? ''),
                        'created_by_name' => (string) ($page['created_by_name'] ?? '—'),
                        'created_at' => (string) ($page['created_at'] ?? ''),
                        'updated_by_name' => (string) ($page['updated_by_name'] ?? '—'),
                        'updated_at' => (string) ($page['updated_at'] ?? ''),
                        'owner_name' => (string) ($page['owner_name'] ?? '—'),
                        'owner_id' => $ownerId === null ? '' : (string) $ownerId,
                        'deleted_by_name' => (string) ($page['deleted_by_name'] ?? '—'),
                        'deleted_at' => (string) ($page['deleted_at'] ?? ''),
                    ],
                    oldInput: $input,
                    errors: $errors,
                    mode: 'edit',
                    moduleCode: 'cms.page',
                    entityId: (int) $page['id'],
                ),
                'locale' => $locale,
            ],
        );
    }

    /**
     * Returns assignable local users as owner options
     *
     * @return array<int,string>
     */
    private function ownerOptions(): array
    {
        $options = [];
        foreach ($this->users->assignableUsers() as $user) {
            $options[$user['id']] = $user['label'];
        }

        return $options;
    }

    /**
     * Resolves an available content locale from the editor query
     *
     * @param list<array<string,mixed>> $locales
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    private function resolveContentLocale(array $locales, array $query): array
    {
        $requested = strtolower(trim((string) ($query['locale'] ?? '')));
        if ($requested !== '') {
            foreach ($locales as $locale) {
                if ($locale['code'] === $requested) {
                    return $locale;
                }
            }

            throw new EditorEntityNotFoundException('Page content locale is not available.');
        }

        foreach ($locales as $locale) {
            if ((int) ($locale['is_default'] ?? 0) === 1) {
                return $locale;
            }
        }

        return $locales[0] ?? throw new EditorEntityNotFoundException('Page content locale is not available.');
    }

    /**
     * Builds links for the available content locales
     *
     * @param list<array<string,mixed>> $locales
     */
    private function localeContext(array $locales, string $selectedLocale, int $pageId): AdminEditorHeaderContextDefinition
    {
        $items = [];
        foreach ($locales as $locale) {
            $code = (string) $locale['code'];
            $enabled = (int) ($locale['enabled'] ?? 1) === 1;
            $hasTranslation = (int) ($locale['has_translation'] ?? 0) === 1;
            $translationStatus = $hasTranslation
                ? 'page.editor.locale.existing_translation'
                : 'page.editor.locale.new_translation';
            $items[] = new AdminEditorHeaderContextItem(
                label: (string) $locale['name'],
                href: $this->urls->route(
                    name: $this->routes->managementRouteName('pages', 'edit'),
                    params: ['module' => 'pages', 'id' => $pageId, 'locale' => $code],
                ),
                active: $code === $selectedLocale,
                secondary: $this->translator->get($enabled ? $translationStatus : 'page.editor.locale.disabled'),
                code: $code,
                translationExists: $hasTranslation,
            );
        }

        return new AdminEditorHeaderContextDefinition(
            label: $this->translator->get('page.editor.locale.label'),
            items: $items,
        );
    }

    /**
     * Builds parent options without the current page subtree
     *
     * @return array<string,string>
     */
    private function parentOptions(int $pageId): array
    {
        $locale = $this->languages->defaultLocale();
        $rows = $this->pages->activeTree();
        $hierarchy = new PageHierarchy($rows);
        $excluded = $hierarchy->descendantIds($pageId);
        $translations = $this->pages->translationsForLocale($locale);
        $options = ['' => $this->translator->get('page.editor.root')];
        foreach ($hierarchy->preorder() as $id) {
            if (in_array($id, $excluded, true)) {
                continue;
            }
            $title = trim((string) ($translations[$id]['title'] ?? ''));
            $label = $title === ''
                ? $this->translator->get('page.list.untitled_locale', ['locale' => $locale]) . ' #' . $id
                : $title;
            $options['page-' . $id] = str_repeat('— ', $hierarchy->depth($id)) . $label;
        }

        return $options;
    }

    /**
     * Builds template options and preserves an unavailable stored key
     *
     * @return array{options:array<string,string>,optionLabelKeys:array<string,string>}
     */
    private function templateSelect(string $currentTemplateKey): array
    {
        $options = ['' => $this->translator->get('page.editor.template_none')];
        $labelKeys = ['' => 'page.editor.template_none'];
        foreach ($this->templates->templates() as $template) {
            $options[$template->getKey()] = $this->translator->get($template->getLabelKey());
            $labelKeys[$template->getKey()] = $template->getLabelKey();
        }
        if ($currentTemplateKey !== '' && !isset($options[$currentTemplateKey])) {
            $options[$currentTemplateKey] = $currentTemplateKey . ' — ' . $this->translator->get('page.editor.template_unavailable');
        }

        return [
            'options' => $options,
            'optionLabelKeys' => $labelKeys,
        ];
    }
}
