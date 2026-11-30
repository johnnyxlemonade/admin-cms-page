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
 * Identifies one published, localized page link without loading its content
 */
final readonly class PublishedPageLink
{
    public function __construct(
        private int $pageId,
        private string $locale,
        private string $templateKey,
        private string $publicUrl,
    ) {}

    public function getPageId(): int
    {
        return $this->pageId;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getTemplateKey(): string
    {
        return $this->templateKey;
    }

    public function getPublicUrl(): string
    {
        return $this->publicUrl;
    }
}
