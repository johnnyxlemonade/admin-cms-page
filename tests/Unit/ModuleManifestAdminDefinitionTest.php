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

namespace Lemonade\Cms\Page\Tests\Unit;

use Lemonade\Admin\Module\Contract\AdminModuleFileCapabilitiesInterface;
use Lemonade\Admin\Presentation\AdminFilePresentation;
use Lemonade\Admin\Presentation\AdminFileUsageRegistry;
use Lemonade\Cms\Page\ModuleManifest;
use PHPUnit\Framework\TestCase;

/**
 * Overuje file capability a shared usage kontrakty CMS stranek
 */
final class ModuleManifestAdminDefinitionTest extends TestCase
{
    /**
     * Deklaruje stejne file capability jako ostatni plny CMS content modul
     */
    public function testDefinesCompleteFileCapabilities(): void
    {
        $definition = new ModuleManifest();

        self::assertInstanceOf(AdminModuleFileCapabilitiesInterface::class, $definition);
        self::assertSame(AdminFilePresentation::Landscape, $definition->fileCapabilities()->thumbnail);
        self::assertTrue($definition->fileCapabilities()->gallery);
        self::assertTrue($definition->fileCapabilities()->attachments);
        self::assertTrue($definition->fileCapabilities()->richTextImages);
        self::assertTrue($definition->fileCapabilities()->richTextFiles);
    }

    /**
     * Bootstrap capability rozvine vsechny upload usages pod canonical module kodem
     */
    public function testRegistersAllFileUsagesForCanonicalModuleCode(): void
    {
        $definition = new ModuleManifest();
        $registry = new AdminFileUsageRegistry();
        $registry->registerCapabilities($definition->code(), $definition->fileCapabilities());

        self::assertSame(AdminFilePresentation::Landscape, $registry->require('cms.page', 'thumbnail')->presentation());
        self::assertTrue($registry->require('cms.page', 'gallery')->sortable());
        self::assertTrue($registry->require('cms.page', 'attachment')->sortable());
        self::assertSame('content_image', $registry->richTextImage('cms.page')->usage());
        self::assertSame('content_file', $registry->richTextFile('cms.page')->usage());
    }
}
