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

namespace Lemonade\Cms\Page\Tests\Integration\Support;

use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Provides a fresh technical Page environment for every integration scenario
 */
abstract class PageIntegrationTestCase extends TestCase
{
    private ?PageIntegrationEnvironment $environment = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->environment = new PageIntegrationEnvironment();
    }

    protected function tearDown(): void
    {
        if ($this->environment !== null) {
            $this->environment->close();
        }

        parent::tearDown();
    }

    protected function environment(): PageIntegrationEnvironment
    {
        return $this->environment ?? throw new LogicException('Integration environment is not initialized.');
    }

    /**
     * Returns a complete editable payload whose publication fields can be overridden explicitly
     *
     * @return array<string,mixed>
     */
    protected function pagePayload(string $title = '', string $templateKey = '', string $locale = 'cs'): array
    {
        return [
            'locale' => $locale,
            'title' => $title,
            'summary' => '',
            'content' => '',
            'page_title' => '',
            'meta_description' => '',
            'keywords' => '',
            'parent_id' => '',
            'template_key' => $templateKey,
        ];
    }
}
