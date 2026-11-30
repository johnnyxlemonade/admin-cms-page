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
 * Verifies owner-scoped edit, publication and editor-lock boundaries
 */
final class PageAuthorizationIntegrationTest extends PageIntegrationTestCase
{
    public function testEditorWithoutPublishPermissionPreservesPublicationAndRejectsPublishFields(): void
    {
        $environment = $this->environment();
        $database = $environment->getDatabase();
        $pageId = $environment->create();
        $published = [
            'publication_state' => '2',
            'published_at' => '2028-01-01T12:00',
        ] + $this->pagePayload('Contact', 'content');
        $environment->save($pageId, $published);

        $environment->usePermissions(['cms.page.view_own', 'cms.page.edit_own']);
        unset($published['publication_state'], $published['published_at']);
        $environment->save($pageId, $published);
        self::assertSame(
            2,
            (int) ($database->table('cms_page_translation')->where('page_id', $pageId)->first() ?? [])['publication_state'],
        );
        $environment->save($pageId, ['publication_state' => '1'] + $published, 403);
    }

    public function testForeignEditorLockRejectsSave(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();
        $environment->save($pageId, $this->pagePayload('Contact', 'content'));
        $environment->lockByOtherUser($pageId);

        $environment->save($pageId, $this->pagePayload('Changed', 'content'), 409);
        self::assertSame(
            'Contact',
            ($environment->getDatabase()->table('cms_page_translation')->where('page_id', $pageId)->first() ?? [])['title'],
        );
    }
}
