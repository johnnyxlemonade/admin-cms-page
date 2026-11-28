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

use Lemonade\Cms\Page\Actions\PageActionRegistrar;
use Lemonade\Cms\Page\CmsPageServiceProvider;
use Lemonade\Cms\Page\Public\PublishedPageReadModel;
use Lemonade\Framework\Container\Container;
use Lemonade\Framework\Routing\RouteRegistrarInterface;
use PHPUnit\Framework\TestCase;

/**
 * Overuje oddeleni administracniho Page modulu od verejneho routingu hosta
 */
final class CmsPageServiceProviderTest extends TestCase
{
    /**
     * Registers the public reader without installing a host route handler
     */
    public function testItDoesNotActivatePublicPageRouting(): void
    {
        $container = new Container();

        (new CmsPageServiceProvider())->register($container);

        self::assertTrue($container->isBound(PageActionRegistrar::CREATE_HANDLER));
        self::assertTrue($container->isBound(PublishedPageReadModel::class));
        self::assertSame([], iterator_to_array($container->tagged(RouteRegistrarInterface::class)));
    }
}
