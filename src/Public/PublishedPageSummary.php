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

namespace Lemonade\Cms\Page\Public;

/**
 * Searchable text and canonical URL of one visible page
 */
final readonly class PublishedPageSummary
{
    public function __construct(
        private int $id,
        private string $title,
        private string $publicUrl,
        private string $description,
        private string $additionalContent = '',
    ) {}

    public function getId(): int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getPublicUrl(): string
    {
        return $this->publicUrl;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Returns the page body when it was not used as the description
     */
    public function getAdditionalContent(): string
    {
        return $this->additionalContent;
    }
}
