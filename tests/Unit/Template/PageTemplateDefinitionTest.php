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

namespace Lemonade\Cms\Page\Tests\Unit\Template;

use InvalidArgumentException;
use Lemonade\Cms\Page\Template\PageTemplateDefinition;
use PHPUnit\Framework\TestCase;

/**
 * Overuje minimalni host kontrakt page templates
 */
final class PageTemplateDefinitionTest extends TestCase
{
    /**
     * Prijme stabilni template klic a hostem vlastneny prekladovy klic
     */
    public function testAcceptsStableTemplateKey(): void
    {
        $template = new PageTemplateDefinition('news-list', 'page_template.news_list');

        self::assertSame('news-list', $template->getKey());
        self::assertSame('page_template.news_list', $template->getLabelKey());
    }

    /**
     * Odmitne template klic ktery nelze bezpecne ulozit
     */
    public function testRejectsInvalidTemplateKey(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PageTemplateDefinition('News list', 'page_template.news_list');
    }
}
