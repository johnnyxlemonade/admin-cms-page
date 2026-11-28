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

use DomainException;
use Lemonade\Admin\Action\Contract\ModuleActionAccessPolicyInterface;
use Lemonade\Admin\Action\Contract\ModuleActionHandlerInterface;
use Lemonade\Admin\Action\Exception\ModuleActionException;
use Lemonade\Admin\Action\ModuleActionResult;
use Lemonade\Admin\Authorization\AuthorizationService;
use Lemonade\Admin\Http\AdminErrorCode;
use Lemonade\Admin\Identity\LocalActorGuard;
use Lemonade\Admin\Identity\LocalActorRequiredException;
use Lemonade\Cms\Page\Models\PageModel;
use Lemonade\Cms\Page\Services\PageService;
use Lemonade\Framework\Http\HttpStatus;

/**
 * Handles explicit URL changes through the shared Admin action transport
 */
final readonly class PageChangeUrlAction implements ModuleActionHandlerInterface, ModuleActionAccessPolicyInterface
{
    /**
     * Creates the action with page routes and local actor identity
     */
    public function __construct(
        private PageService $pages,
        private LocalActorGuard $actors,
        private PageModel $model,
        private AuthorizationService $authorization,
    ) {}

    /**
     * Authorizes URL changes using global or owner permission
     */
    public function accessDecision(?int $id): bool
    {
        return $id !== null && $this->authorization->canForOwner(
            'cms.page.edit',
            'cms.page.edit_own',
            $this->model->ownerId($id),
        );
    }

    /**
     * Changes one URL segment and atomically updates the subtree
     *
     * @param array<string,mixed> $payload
     */
    public function execute(?int $id, array $payload): ModuleActionResult
    {
        if ($id === null) {
            throw new ModuleActionException(
                HttpStatus::NOT_FOUND,
                AdminErrorCode::NOT_FOUND,
                'Page not found.',
            );
        }
        $locale = $payload['locale'] ?? null;
        $segment = $payload['url_segment'] ?? null;
        if (!is_string($locale) || !is_string($segment)) {
            return ModuleActionResult::invalid(['url_segment' => 'admin.url_segment.invalid']);
        }

        try {
            $urlSegment = $this->pages->changeUrlSegment(
                $this->actors->requireAuditActor(),
                $id,
                $locale,
                $segment,
            );
        } catch (LocalActorRequiredException $exception) {
            throw new ModuleActionException(
                HttpStatus::FORBIDDEN,
                AdminErrorCode::LOCAL_ACTOR_REQUIRED,
                $exception->getMessage(),
            );
        } catch (DomainException $exception) {
            return ModuleActionResult::invalid(['url_segment' => $exception->getMessage()]);
        }

        return ModuleActionResult::success(
            'admin.url_segment.updated',
            ['urlSegment' => $urlSegment],
        );
    }
}
