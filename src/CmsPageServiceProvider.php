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

use Lemonade\Admin\Action\ModuleActionRegistry;
use Lemonade\Admin\DataGrid\DataGridRegistry;
use Lemonade\Admin\Editor\EditorRegistry;
use Lemonade\Admin\Localization\ClientTranslationGroupRegistry;
use Lemonade\Admin\Page\ModulePageRegistry;
use Lemonade\Cms\Page\Actions\PageActionRegistrar;
use Lemonade\Cms\Page\DataGrid\PageDataGrid;
use Lemonade\Cms\Page\Editor\PageEditor;
use Lemonade\Cms\Page\Public\PublishedPageReadModel;
use Lemonade\Cms\Page\Template\PageTemplateProvider;
use Lemonade\Cms\Page\Template\PageTemplateProviderInterface;
use Lemonade\Framework\Container\ContainerBuilderInterface;
use Lemonade\Framework\Container\ContainerInterface;
use Lemonade\Framework\Core\BootableServiceProviderInterface;
use Lemonade\Framework\Core\ServiceProviderInterface;
use Lemonade\Framework\Localization\TranslationResourceRegistry;

/**
 * Registers CMS Page contributions with the shared Admin runtime
 */
final readonly class CmsPageServiceProvider implements ServiceProviderInterface, BootableServiceProviderInterface
{
    /**
     * Registers service definitions for the page module
     */
    public function register(ContainerBuilderInterface $container): void
    {
        $container->singleton(PageTemplateProviderInterface::class, PageTemplateProvider::class);
        $container->scoped(PublishedPageReadModel::class, PublishedPageReadModel::class);
        $container->scoped(
            PageActionRegistrar::CREATE_HANDLER,
            CmsPageServiceFactory::makeCreateAction(...),
        );
        $container->scoped(
            PageActionRegistrar::SAVE_HANDLER,
            CmsPageServiceFactory::makeSaveAction(...),
        );
        $container->scoped(
            PageActionRegistrar::MOVE_UP_HANDLER,
            CmsPageServiceFactory::makeMoveUpAction(...),
        );
        $container->scoped(
            PageActionRegistrar::MOVE_DOWN_HANDLER,
            CmsPageServiceFactory::makeMoveDownAction(...),
        );
    }

    /**
     * Adds page resources and runtime contributions after container freeze
     */
    public function boot(ContainerInterface $container): void
    {
        $container->get(TranslationResourceRegistry::class)->register(
            __DIR__ . '/Resources/lang',
            ModuleManifest::CODE,
        );

        $clientTranslations = $container->get(ClientTranslationGroupRegistry::class);
        $clientTranslations->register('page');
        $this->registerTemplateTranslationGroups(
            $clientTranslations,
            $container->get(PageTemplateProviderInterface::class),
        );

        $container->get(DataGridRegistry::class)->register(ModuleManifest::CODE, PageDataGrid::class);
        $container->get(ModulePageRegistry::class)->registerIndex(ModuleManifest::CODE, PageModulePageProvider::class);
        $container->get(ModulePageRegistry::class)->registerEditor(ModuleManifest::CODE, PageModulePageProvider::class);
        $container->get(EditorRegistry::class)->register(ModuleManifest::CODE, PageEditor::class);
        (new PageActionRegistrar($container->get(ModuleActionRegistry::class)))->register();
    }

    /**
     * Exposes translation groups used by host-contributed page templates
     */
    private function registerTemplateTranslationGroups(
        ClientTranslationGroupRegistry $groups,
        PageTemplateProviderInterface $templates,
    ): void {
        foreach ($templates->templates() as $template) {
            $separator = strpos($template->getLabelKey(), '.');
            if ($separator === false) {
                continue;
            }

            $group = substr($template->getLabelKey(), 0, $separator);
            if (preg_match('/^[a-z][a-z0-9_-]*$/D', $group) !== 1) {
                continue;
            }

            $groups->register($group);
        }
    }
}
