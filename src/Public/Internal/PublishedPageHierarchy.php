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

/**
 * Identifies one page node within the shared localized hierarchy
 *
 * @internal
 */
final readonly class PublishedPageHierarchy
{
    public function __construct(
        private ?int $parentId,
        private int $sortOrder,
    ) {}

    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }
}
