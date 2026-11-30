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

namespace Lemonade\Cms\Page\Tests\Integration;

use Lemonade\Admin\Audit\AuditActor;
use Lemonade\Admin\Audit\AuditLogWriterInterface;
use Lemonade\Admin\Event\DomainEvent;
use Lemonade\Cms\Page\Tests\Integration\Support\PageIntegrationTestCase;
use RuntimeException;

/**
 * Verifies Page aggregate rollback when audit persistence fails
 */
final class PageRollbackIntegrationTest extends PageIntegrationTestCase
{
    public function testAuditFailureRollsBackTranslationAndRouteChanges(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();
        $environment->save($pageId, $this->pagePayload('Contact', 'content'));
        $snapshot = $environment->contentSnapshot();
        $service = $environment->createService(new class implements AuditLogWriterInterface {
            public function record(DomainEvent $event, AuditActor $actor): void
            {
                throw new RuntimeException('Audit failure');
            }
        });

        try {
            $service->save(
                AuditActor::user(7),
                $pageId,
                $this->pagePayload('Must roll back', 'content', 'en'),
            );
            self::fail('Audit failure accepted.');
        } catch (RuntimeException $exception) {
            self::assertSame('Audit failure', $exception->getMessage());
        }

        self::assertSame($snapshot, $environment->contentSnapshot());
    }
}
