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
    public function testPublishedChildRequiresPublishedParentAndMovesItsCanonicalSubtree(): void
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
        $snapshot = $environment->contentSnapshot();

        $response = $environment->save(
            $childId,
            ['parent_id' => 'page-' . $parentId] + $child,
            422,
        );
        self::assertArrayHasKey('parent_id', $response['errors']);
        self::assertSame($snapshot, $environment->contentSnapshot());

        $environment->save($parentId, [
            'publication_state' => '2',
            'published_at' => '2027-01-01T12:00',
        ] + $parent);
        $environment->save($childId, ['parent_id' => 'page-' . $parentId] + $child);
        self::assertSame(
            'parent/contact',
            ($database->table('cms_route')->where('entity_id', $childId)->where('locale', 'cs')->first() ?? [])['path'],
        );

        $environment->save($parentId, ['publication_state' => '1'] + $parent, 422);
        $environment->save($parentId, ['parent_id' => 'page-' . $childId] + $parent, 422);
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
        $snapshot = $environment->contentSnapshot();
        $environment->save(
            $childId,
            ['parent_id' => 'page-' . $draftParentId] + $english,
            422,
        );
        self::assertSame($snapshot, $environment->contentSnapshot());
    }
}
