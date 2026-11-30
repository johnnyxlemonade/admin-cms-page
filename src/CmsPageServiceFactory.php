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

use Lemonade\Admin\Action\StandardEditorAction;
use Lemonade\Admin\Editor\EditorDispatcher;
use Lemonade\Admin\Identity\LocalActorGuard;
use Lemonade\Cms\Page\Actions\PageReorderAction;
use Lemonade\Cms\Page\Services\PageService;
use Lemonade\Framework\Container\ContainerInterface;

/**
 * Constructs Page-specific Admin action services
 *
 * @internal
 */
final readonly class CmsPageServiceFactory
{
    public static function makeCreateAction(ContainerInterface $container): StandardEditorAction
    {
        return StandardEditorAction::create(
            $container->get(EditorDispatcher::class),
            ModuleManifest::CODE,
        );
    }

    public static function makeSaveAction(ContainerInterface $container): StandardEditorAction
    {
        return StandardEditorAction::save(
            $container->get(EditorDispatcher::class),
            ModuleManifest::CODE,
        );
    }

    public static function makeMoveUpAction(ContainerInterface $container): PageReorderAction
    {
        return self::makeReorderAction($container, -1);
    }

    public static function makeMoveDownAction(ContainerInterface $container): PageReorderAction
    {
        return self::makeReorderAction($container, 1);
    }

    private static function makeReorderAction(ContainerInterface $container, int $direction): PageReorderAction
    {
        return new PageReorderAction(
            $container->get(PageService::class),
            $container->get(LocalActorGuard::class),
            $direction,
        );
    }
}
