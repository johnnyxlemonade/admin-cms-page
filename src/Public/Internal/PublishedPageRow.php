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

use DateTimeImmutable;

/**
 * Carries one selected published page translation into tree evaluation and hydration
 *
 * @internal
 */
final readonly class PublishedPageRow
{
    private function __construct(
        private int $id,
        private ?int $parentId,
        private int $sortOrder,
        private string $templateKey,
        private string $locale,
        private string $title,
        private ?string $summary,
        private ?string $content,
        private ?string $pageTitle,
        private ?string $metaDescription,
        private ?string $keywords,
        private DateTimeImmutable $publishedAt,
        private DateTimeImmutable $updatedAt,
        private string $canonicalPath,
    ) {}

    public function getId(): int
    {
        return $this->id;
    }

    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getTemplateKey(): string
    {
        return $this->templateKey;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function getPageTitle(): ?string
    {
        return $this->pageTitle;
    }

    public function getMetaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function getKeywords(): ?string
    {
        return $this->keywords;
    }

    public function getPublishedAt(): DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getCanonicalPath(): string
    {
        return $this->canonicalPath;
    }

    /**
     * Converts one raw database row at the selection boundary
     *
     * @param array<string,mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            parentId: $row['parent_id'] === null ? null : (int) $row['parent_id'],
            sortOrder: (int) $row['sort_order'],
            templateKey: (string) $row['template_key'],
            locale: (string) $row['locale'],
            title: (string) $row['title'],
            summary: $row['summary'] === null ? null : (string) $row['summary'],
            content: $row['content'] === null ? null : (string) $row['content'],
            pageTitle: $row['page_title'] === null ? null : (string) $row['page_title'],
            metaDescription: $row['meta_description'] === null ? null : (string) $row['meta_description'],
            keywords: $row['keywords'] === null ? null : (string) $row['keywords'],
            publishedAt: new DateTimeImmutable((string) $row['published_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
            canonicalPath: (string) $row['canonical_path'],
        );
    }
}
