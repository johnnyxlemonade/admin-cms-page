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

namespace Lemonade\Cms\Page\Actions;

use Lemonade\Admin\Action\ModuleActionDefinition;
use Lemonade\Admin\Action\ModuleActionRegistry;
use Lemonade\Admin\Action\Presentation\ConfirmationDefinition;
use Lemonade\Cms\Page\ModuleManifest;

/**
 * Registers page editor and lifecycle actions
 */
final readonly class PageActionRegistrar
{
    public const string CREATE_HANDLER = 'admin.cms.page.action.create';
    public const string SAVE_HANDLER = 'admin.cms.page.action.save';
    public const string MOVE_UP_HANDLER = 'admin.cms.page.action.move_up';
    public const string MOVE_DOWN_HANDLER = 'admin.cms.page.action.move_down';

    /**
     * Creates the action registrar with the shared registry
     */
    public function __construct(
        private ModuleActionRegistry $actions,
    ) {}

    /**
     * Registers authorized create, save, reorder and lifecycle actions
     */
    public function register(): void
    {
        $moduleCode = ModuleManifest::CODE;
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'create',
                permission: 'cms.page.create',
                labelKey: 'page.actions.create',
                refreshGrid: true,
            ),
            handlerServiceId: self::CREATE_HANDLER,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'save',
                permission: 'cms.page.edit_own',
                labelKey: 'admin.common.save',
            ),
            handlerServiceId: self::SAVE_HANDLER,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'change-url',
                permission: 'cms.page.edit_own',
                labelKey: 'admin.url_segment.save',
            ),
            handlerServiceId: PageChangeUrlAction::class,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'move-up',
                permission: 'cms.page.edit',
                labelKey: 'page.actions.move_up',
                refreshGrid: true,
            ),
            handlerServiceId: self::MOVE_UP_HANDLER,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'move-down',
                permission: 'cms.page.edit',
                labelKey: 'page.actions.move_down',
                refreshGrid: true,
            ),
            handlerServiceId: self::MOVE_DOWN_HANDLER,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'delete',
                permission: 'cms.page.delete_own',
                labelKey: 'page.actions.delete',
                confirmation: new ConfirmationDefinition('page.confirm.delete'),
                refreshGrid: true,
            ),
            handlerServiceId: PageDeleteAction::class,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'restore',
                permission: 'cms.page.restore_own',
                labelKey: 'page.actions.restore',
                confirmation: new ConfirmationDefinition('page.confirm.restore'),
                refreshGrid: true,
            ),
            handlerServiceId: PageRestoreAction::class,
        );
        $this->actions->register(
            moduleCode: $moduleCode,
            definition: new ModuleActionDefinition(
                key: 'assign-owner',
                permission: 'cms.page.assign_owner',
                labelKey: 'page.actions.assign_owner',
            ),
            handlerServiceId: PageAssignOwnerAction::class,
        );
    }
}
