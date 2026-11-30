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

namespace Lemonade\Cms\Page\Editor;

use Lemonade\Cms\CmsPublicationState;
use Lemonade\Framework\Localization\TranslatorInterface;
use Lemonade\Framework\Validation\ValidationSchema;

/**
 * Builds validation for the page editor payload
 */
final readonly class PageEditorValidationSchema
{
    /**
     * Creates the validation schema with translated error messages
     */
    public function __construct(private TranslatorInterface $translator) {}

    /**
     * Allows immediate draft creation without form values
     */
    public function forCreate(): ValidationSchema
    {
        return ValidationSchema::create();
    }

    /**
     * Validates the flat payload for a translation and global settings
     */
    public function forUpdate(): ValidationSchema
    {
        return ValidationSchema::create()
            ->field('locale', $this->translator->get('page.fields.locale'))
                ->required($this->translator->get('page.validation.locale_invalid'))
            ->field('title', $this->translator->get('page.fields.title'))
                ->maxLength(180, $this->translator->get('page.validation.title_max_length'))
            ->field('page_title', $this->translator->get('admin.seo.page_title'))
                ->maxLength(180, $this->translator->get('page.validation.page_title_max_length'))
            ->field('meta_description', $this->translator->get('admin.seo.meta_description'))
                ->maxLength(255, $this->translator->get('page.validation.meta_description_max_length'))
            ->field('keywords', $this->translator->get('admin.seo.keywords'))
                ->maxLength(180, $this->translator->get('page.validation.keywords_max_length'))
            ->field('parent_id', $this->translator->get('page.fields.parent'))
            ->field('template_key', $this->translator->get('page.fields.template'))
            ->field('publication_state', $this->translator->get('page.fields.publication_state'))
                ->inList(array_keys(CmsPublicationState::editorOptionLabelKeys()), $this->translator->get('page.validation.publication_invalid'))
            ->field('published_at', $this->translator->get('page.fields.published_at'))
            ->field('summary', $this->translator->get('page.fields.summary'))
            ->field('content', $this->translator->get('page.fields.content'))
            ->end();
    }
}
