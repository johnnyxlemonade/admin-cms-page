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
 * Represents one locale-specific snapshot whose complete ancestor chains are publicly visible
 *
 * @internal
 */
final readonly class PublishedPageTree
{
    /**
     * @var array<int,PublishedPageRow>
     */
    private array $rowsById;

    /**
     * @param list<PublishedPageRow> $rows
     */
    public function __construct(array $rows)
    {
        $rowsById = [];
        foreach ($rows as $row) {
            $rowsById[$row->getId()] = $row;
        }

        $this->rowsById = $rowsById;
    }

    public function get(int $pageId): ?PublishedPageRow
    {
        return $this->rowsById[$pageId] ?? null;
    }

    /**
     * @return list<PublishedPageRow>
     */
    public function rows(): array
    {
        return array_values($this->rowsById);
    }

    /**
     * Returns children in stable sibling order, or root pages for a null parent
     *
     * @return list<PublishedPageRow>
     */
    public function children(?int $parentId): array
    {
        if ($parentId !== null && !isset($this->rowsById[$parentId])) {
            return [];
        }

        $children = array_values(array_filter(
            $this->rowsById,
            static fn(PublishedPageRow $row): bool => $row->getParentId() === $parentId,
        ));
        usort($children, static fn(PublishedPageRow $left, PublishedPageRow $right): int => [
            $left->getSortOrder(),
            $left->getId(),
        ] <=> [
            $right->getSortOrder(),
            $right->getId(),
        ]);

        return $children;
    }

    /**
     * Returns ancestors from the root to the direct parent
     *
     * @return list<PublishedPageRow>
     */
    public function ancestors(int $pageId): array
    {
        $row = $this->rowsById[$pageId] ?? null;
        if ($row === null) {
            return [];
        }

        $ancestors = [];
        $parentId = $row->getParentId();
        while ($parentId !== null) {
            $parent = $this->rowsById[$parentId] ?? null;
            if ($parent === null) {
                return [];
            }
            $ancestors[] = $parent;
            $parentId = $parent->getParentId();
        }

        return array_reverse($ancestors);
    }
}
