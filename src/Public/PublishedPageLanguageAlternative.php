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
 * Provides one available language and its canonical page URL
 */
final readonly class PublishedPageLanguageAlternative
{
    /**
     * Creates a visible language alternative
     */
    public function __construct(
        private string $locale,
        private string $publicUrl,
    ) {}

    /**
     * Returns the content locale
     */
    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * Returns the localized canonical URL path
     */
    public function getPublicUrl(): string
    {
        return $this->publicUrl;
    }
}
