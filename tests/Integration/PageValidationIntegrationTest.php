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
 * Verifies Page input and publication validation through the real Admin transport
 */
final class PageValidationIntegrationTest extends PageIntegrationTestCase
{
    public function testPublicationRequiresContentAndTemplateWithoutWriting(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();
        $snapshot = $environment->contentSnapshot();

        $response = $environment->save(
            $pageId,
            ['publication_state' => '2'] + $this->pagePayload(),
            422,
        );

        self::assertSame(['title', 'template_key'], array_keys($response['errors']));
        self::assertSame($snapshot, $environment->contentSnapshot());
    }

    public function testStructuredTextAndInvalidPublicationValuesAreRejected(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();

        $response = $environment->save(
            $pageId,
            ['summary' => ['invalid'], 'content' => ['invalid']] + $this->pagePayload(),
            422,
        );
        self::assertSame(['summary', 'content'], array_keys($response['errors']));

        foreach (['', '0', '2oops', []] as $state) {
            $response = $environment->save(
                $pageId,
                ['publication_state' => $state] + $this->pagePayload('Contact', 'content'),
                422,
            );
            self::assertArrayHasKey('publication_state', $response['errors']);
        }
    }

    public function testSeoLengthsUseSharedKeywordsLimit(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();

        $response = $environment->save(
            $pageId,
            [
                'page_title' => str_repeat('a', 181),
                'meta_description' => str_repeat('b', 256),
                'keywords' => str_repeat('c', 181),
            ] + $this->pagePayload('Contact', 'content'),
            422,
        );

        self::assertSame(
            ['page_title', 'meta_description', 'keywords'],
            array_keys($response['errors']),
        );
    }
}
