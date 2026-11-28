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

namespace Lemonade\Cms\Page\Publication;

use InvalidArgumentException;
use Lemonade\Cms\CmsPublicationChange;
use Lemonade\Cms\CmsPublicationState;
use Lemonade\Cms\Content\CmsContentValidationException;

/**
 * Resolves page publication metadata and detects publish events
 */
final readonly class PagePublicationPlanResolver
{
    /**
     * Resolves the requested state against an existing translation
     *
     * @param array<string,mixed>|null $existing
     */
    public function resolve(
        ?CmsPublicationState $requestedState,
        string $publishedAt,
        ?array $existing,
        string $now,
    ): PagePublicationPlan {
        $currentState = (int) ($existing['publication_state'] ?? CmsPublicationState::New->value);
        try {
            [$state, $resolvedPublishedAt, $publicationChanged] = CmsPublicationChange::resolve(
                $requestedState !== null,
                $requestedState?->value,
                $publishedAt,
                $currentState,
                $existing['published_at'] ?? null,
                $now,
            );
        } catch (InvalidArgumentException $exception) {
            throw new CmsContentValidationException(str_contains($exception->getMessage(), 'date')
                ? ['published_at' => 'page.validation.published_at_invalid']
                : ['publication_state' => 'page.validation.publication_invalid']);
        }

        return new PagePublicationPlan(
            state: $state,
            publishedAt: $resolvedPublishedAt,
            changed: $publicationChanged,
            requiresPublicationEvent: $publicationChanged
                && ($state === CmsPublicationState::Published || $currentState === CmsPublicationState::Published->value),
        );
    }
}
