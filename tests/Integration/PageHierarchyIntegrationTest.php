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
 * Verifies hierarchy publication invariants and subtree routing
 */
final class PageHierarchyIntegrationTest extends PageIntegrationTestCase
{
    public function testRemovingAndRestoringParentReloadsEditorWithMovedCanonicalSubtree(): void
    {
        $environment = $this->environment();
        $a = $environment->create();
        $b = $environment->create();
        $c = $environment->create();
        $child = $this->pagePayload('B', 'content');
        $underA = ['parent_id' => 'page-' . $a] + $child;
        $environment->save($a, $this->pagePayload('A', 'content'));
        $environment->save($b, $underA);
        $environment->save($c, ['parent_id' => 'page-' . $b] + $this->pagePayload('C', 'content'));
        $this->assertEditorLocation($b, $a, 'a/b');

        $response = $environment->save($b, $child);
        $this->assertEditorLocation($b, null, 'b');
        $this->assertEditorLocation($c, $b, 'b/c');
        self::assertSame($response['data']['editUrl'], $response['data']['successUrl']);

        $environment->changeUrl($b, 'cs', 'b');
        $environment->save($b, $underA);
        $this->assertEditorLocation($b, $a, 'a/b');
        $this->assertEditorLocation($c, $b, 'a/b/c');
    }

    private function assertEditorLocation(int $pageId, ?int $parentId, string $path): void
    {
        $page = $this->environment()->getEditor()->updateData('cms.page', $pageId)->data()['page'];
        self::assertSame($parentId, $page['parent_id']);
        self::assertSame($path, array_column($page['translations'], 'canonical_path', 'locale')['cs']);
    }

    public function testPublishedChildCanMoveUnderDraftParentAndParentCanBeUnpublished(): void
    {
        $environment = $this->environment();
        $database = $environment->getDatabase();
        $parentId = $environment->create();
        $childId = $environment->create();
        $parent = $this->pagePayload('Parent', 'content');
        $child = [
            'publication_state' => '2',
            'published_at' => '2028-01-01T12:00',
        ] + $this->pagePayload('Contact', 'content');

        $environment->save($parentId, $parent);
        $environment->save($childId, $child);
        $environment->save($childId, ['parent_id' => 'page-' . $parentId] + $child);
        $this->assertEditorLocation($childId, $parentId, 'parent/contact');

        $environment->save($parentId, [
            'publication_state' => '2',
            'published_at' => '2027-01-01T12:00',
        ] + $parent);
        $environment->save($childId, ['parent_id' => 'page-' . $parentId] + $child);
        self::assertSame(
            'parent/contact',
            ($database->table('cms_route')->where('entity_id', $childId)->where('locale', 'cs')->first() ?? [])['path'],
        );

        $environment->save($parentId, ['publication_state' => '1'] + $parent);
        $environment->save($parentId, ['parent_id' => 'page-' . $childId] + $parent, 422);
    }

    public function testPublishedPageCanMoveUnderScheduledParent(): void
    {
        $environment = $this->environment();
        $parentId = $environment->create();
        $childId = $environment->create();
        $parent = ['publication_state' => '2'] + $this->pagePayload('A', 'content');
        $child = ['publication_state' => '2', 'published_at' => '2020-11-24T19:03']
            + $this->pagePayload('B', 'content');
        $underParent = ['parent_id' => 'page-' . $parentId] + $child;

        $environment->save($parentId, ['published_at' => '2099-11-24T19:04'] + $parent);
        $environment->save($childId, $child);
        $environment->save($childId, $underParent);
        $this->assertEditorLocation($childId, $parentId, 'a/b');
    }

    public function testSharedTreeAndTemplateRemainValidAcrossLocales(): void
    {
        $environment = $this->environment();
        $parentId = $environment->create();
        $childId = $environment->create();
        $parent = $this->pagePayload('Parent', 'content');
        $environment->save($parentId, [
            'publication_state' => '2',
            'published_at' => '2027-01-01T12:00',
        ] + $parent);
        $environment->save($childId, [
            'parent_id' => 'page-' . $parentId,
            'publication_state' => '2',
            'published_at' => '2028-01-01T12:00',
        ] + $this->pagePayload('Child', 'content'));

        $english = $this->pagePayload('', 'content', 'en');
        $english['parent_id'] = 'page-' . $parentId;
        $environment->save($childId, $english);
        $environment->save($childId, ['template_key' => ''] + $english, 422);

        $draftParentId = $environment->create();
        $environment->save($draftParentId, $this->pagePayload('Draft parent', 'content'));
        $environment->save($childId, ['parent_id' => 'page-' . $draftParentId] + $english);
        $this->assertEditorLocation($childId, $draftParentId, 'draft-parent/child');
    }
}
