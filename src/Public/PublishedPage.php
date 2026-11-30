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

namespace Lemonade\Cms\Page\Public;

use DateTimeImmutable;
use Lemonade\Admin\File\FileMetadata;
use Lemonade\Admin\File\PublishedMedia;
use Lemonade\Admin\File\PublishedMediaInterface;
use Lemonade\Cms\Content\PublishedContentInterface;
use Lemonade\Cms\Content\PublishedIdentity;
use Lemonade\Cms\Content\PublishedPublication;
use Lemonade\Cms\Content\PublishedSeo;
use Lemonade\Cms\Page\Public\Internal\PublishedPageContent;
use Lemonade\Cms\Page\Public\Internal\PublishedPageHierarchy;
use Lemonade\Cms\Page\Public\Internal\PublishedPageRendering;

/**
 * Represents a publicly visible page while preserving its tree and rendering semantics
 */
final readonly class PublishedPage implements PublishedContentInterface, PublishedMediaInterface
{
    public function __construct(
        private PublishedIdentity $identity,
        private PublishedPageContent $content,
        private PublishedSeo $seo,
        private PublishedPublication $publication,
        private PublishedPageHierarchy $hierarchy,
        private PublishedPageRendering $rendering,
        private PublishedMedia $media,
    ) {}

    /**
     * Returns the stable page identifier
     */
    public function getId(): int
    {
        return $this->identity->getId();
    }

    /**
     * Returns the parent identifier or null for a root page
     */
    public function getParentId(): ?int
    {
        return $this->hierarchy->getParentId();
    }

    /**
     * Returns the host-interpreted template code
     */
    public function getTemplateKey(): string
    {
        return $this->rendering->getTemplateKey();
    }

    /**
     * Returns the published content locale
     */
    public function getLocale(): string
    {
        return $this->identity->getLocale();
    }

    /**
     * Returns the localized page title
     */
    public function getTitle(): string
    {
        return $this->content->getTitle();
    }

    /**
     * Returns the optional system summary
     */
    public function getSummary(): ?string
    {
        return $this->content->getSummary();
    }

    /**
     * Returns the optional system rich-text content
     */
    public function getContent(): ?string
    {
        return $this->content->getContent();
    }

    /**
     * Returns the optional SEO page title
     */
    public function getPageTitle(): ?string
    {
        return $this->seo->getPageTitle();
    }

    /**
     * Returns the optional SEO meta description
     */
    public function getMetaDescription(): ?string
    {
        return $this->seo->getMetaDescription();
    }

    /**
     * Returns the optional SEO keywords
     */
    public function getKeywords(): ?string
    {
        return $this->seo->getKeywords();
    }

    /**
     * Returns the start of public visibility
     */
    public function getPublishedAt(): DateTimeImmutable
    {
        return $this->publication->getPublishedAt();
    }

    /**
     * Returns the last translation update time
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->publication->getUpdatedAt();
    }

    /**
     * Returns the localized canonical URL path
     */
    public function getPublicUrl(): string
    {
        return $this->identity->getPublicUrl();
    }

    /**
     * Returns the page thumbnail image when one is available
     */
    public function getThumbnail(): ?FileMetadata
    {
        return $this->media->getThumbnail();
    }

    /**
     * Returns gallery images in their stored order
     *
     * @return list<FileMetadata>
     */
    public function getGallery(): array
    {
        return $this->media->getGallery();
    }

    /**
     * Returns attachments in their stored order
     *
     * @return list<FileMetadata>
     */
    public function getAttachments(): array
    {
        return $this->media->getAttachments();
    }
}
