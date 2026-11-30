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

use Lemonade\Cms\Page\Tests\Integration\Support\PageIntegrationTestCase;

/**
 * Verifies Page draft, SEO, publication and no-op behavior through the real Admin transport
 */
final class PageLifecycleIntegrationTest extends PageIntegrationTestCase
{
    public function testDraftSeoPublicationAndNoOpPersistence(): void
    {
        $environment = $this->environment();
        $database = $environment->getDatabase();
        $pageId = $environment->create();

        self::assertSame('default', ($database->table('cms_page')->where('id', $pageId)->first() ?? [])['template_key']);

        $empty = $this->pagePayload();
        $environment->save($pageId, $empty);
        self::assertSame([], $database->table('cms_route')->getArray());

        $snapshot = $environment->contentSnapshot();
        $environment->save($pageId, $empty);
        self::assertSame($snapshot, $environment->contentSnapshot());

        $environment->save($pageId, [
            'title' => 'Contact',
            'summary' => 'Contact summary',
            'page_title' => 'Contact page',
            'meta_description' => 'Contact description',
            'keywords' => 'archive, contact',
        ] + $empty);
        $translation = $database->table('cms_page_translation')
            ->where('page_id', $pageId)
            ->where('locale', 'cs')
            ->first();
        self::assertNotNull($translation);
        self::assertSame('archive, contact', $translation['keywords']);
        self::assertSame('contact', ($database->table('cms_route')->where('entity_id', $pageId)->first() ?? [])['path']);

        $environment->save($pageId, ['title' => 'Contact'] + $empty);
        self::assertNull(($database->table('cms_page_translation')->where('page_id', $pageId)->first() ?? [])['keywords']);

        $published = [
            'publication_state' => '2',
            'published_at' => '2028-01-01T12:00',
        ] + $this->pagePayload('Contact', 'content');
        $environment->save($pageId, $published);
        self::assertSame(2, (int) ($database->table('cms_page_translation')->where('page_id', $pageId)->first() ?? [])['publication_state']);

        unset($published['publication_state'], $published['published_at']);
        $snapshot = $environment->contentSnapshot();
        $environment->save($pageId, $published);
        self::assertSame($snapshot, $environment->contentSnapshot());

        $environment->save($pageId, ['publication_state' => '1'] + $published);
        self::assertContains(
            'cms.page.unpublished',
            array_column($database->table('system_audit_log')->getArray(), 'event_code'),
        );
        $snapshot = $environment->contentSnapshot();
        $environment->save($pageId, ['publication_state' => '1'] + $published);
        self::assertSame($snapshot, $environment->contentSnapshot());
    }
}
