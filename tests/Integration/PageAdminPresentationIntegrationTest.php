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

use DOMDocument;
use DOMXPath;
use Lemonade\Admin\Editor\AdminEditor\AdminEditorBuilder;
use Lemonade\Admin\Editor\AdminEditor\Rendering\AdminEditorRenderContext;
use Lemonade\Admin\Editor\AdminEditor\Rendering\AdminEditorRenderer;
use Lemonade\Cms\Page\Tests\Integration\Support\PageIntegrationTestCase;

/**
 * Verifies that Page validation survives the shared AdminEditor presentation boundary
 */
final class PageAdminPresentationIntegrationTest extends PageIntegrationTestCase
{
    public function testPublicationErrorsRemainAttachedToRequiredPageFields(): void
    {
        $environment = $this->environment();
        $pageId = $environment->create();
        $payload = ['publication_state' => '2'] + $this->pagePayload();
        $outcome = $environment->getEditor()->update('cms.page', $pageId, $payload);
        self::assertFalse($outcome->isSaved());

        $definition = $environment->getEditorDefinitionFactory()->create(
            $environment->getEditor()->updateData('cms.page', $pageId)->data()['page'],
            'cs',
            true,
            ['' => 'Root'],
            ['' => 'No template', 'content' => 'Content'],
        );
        $form = AdminEditorBuilder::create('page-validation')
            ->form($definition->form())
            ->tab($definition->tabs()[0])
            ->tab($definition->tabs()[2])
            ->build();
        $html = (new AdminEditorRenderer())->render(
            $form,
            new AdminEditorRenderContext(
                values: ['publication_state' => '1'],
                oldInput: $outcome->input(),
                errors: $outcome->validation()->errors(),
            ),
        );
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        foreach (['title', 'template_key'] as $field) {
            $errors = $xpath->query('//*[@data-lemonade-field-error="' . $field . '"]');
            $required = $xpath->query('//*[@data-lemonade-field="' . $field . '" and @required]');
            self::assertNotFalse($errors);
            self::assertNotFalse($required);
            self::assertSame(1, $errors->length);
            self::assertSame(1, $required->length);
        }
        self::assertStringNotContainsString('data-lemonade-field-error="_form"', $html);
    }
}
