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

namespace Lemonade\Cms\Page\Public\Internal;

use Lemonade\Admin\File\FileMetadata;
use Lemonade\Admin\File\FileReadModel;
use Lemonade\Admin\File\PublishedMedia;
use Lemonade\Cms\Content\PublishedIdentity;
use Lemonade\Cms\Content\PublishedPublication;
use Lemonade\Cms\Content\PublishedSeo;
use Lemonade\Cms\Page\ModuleManifest;
use Lemonade\Cms\Page\Public\PublishedPage;
use Lemonade\Cms\Routing\Cms\PublicCmsUrlBuilder;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;

/**
 * Hydrates visible page nodes with shared public metadata and system media
 *
 * @internal
 */
final readonly class PublishedPageHydrator
{
    public function __construct(
        private FileReadModel $files,
        private PublicCmsUrlBuilder $urls,
    ) {}

    /**
     * @param list<PublishedPageRow> $rows
     * @return list<PublishedPage>
     */
    public function hydrate(array $rows, PublicLocaleResolution $locale): array
    {
        if ($rows === []) {
            return [];
        }

        $media = $this->mediaForPages($rows);

        return array_map(
            fn(PublishedPageRow $row): PublishedPage => $this->createPage(
                $row,
                $locale,
                $media[$row->getId()] ?? [],
            ),
            $rows,
        );
    }

    /**
     * @param list<PublishedPageRow> $rows
     * @return array<int,array<string,list<FileMetadata>>>
     */
    private function mediaForPages(array $rows): array
    {
        $pageIds = array_map(
            static fn(PublishedPageRow $row): int => $row->getId(),
            $rows,
        );
        $media = [];

        foreach ($this->files->listForEntitiesUsages(
            moduleCode: ModuleManifest::CODE,
            entityIds: $pageIds,
            usages: ['thumbnail', 'gallery', 'attachment'],
        ) as $file) {
            if (!$this->isReadableFile($file)) {
                continue;
            }

            $media[$file->entityId()][$file->usage()][] = $file;
        }

        return $media;
    }

    /**
     * @param array<string,list<FileMetadata>> $media
     */
    private function createPage(
        PublishedPageRow $row,
        PublicLocaleResolution $locale,
        array $media,
    ): PublishedPage {
        return new PublishedPage(
            identity: new PublishedIdentity(
                id: $row->getId(),
                locale: $row->getLocale(),
                publicUrl: $this->urls->build($locale, $row->getLocale(), $row->getCanonicalPath()),
            ),
            content: new PublishedPageContent(
                title: $row->getTitle(),
                summary: $row->getSummary(),
                content: $row->getContent(),
            ),
            seo: new PublishedSeo(
                pageTitle: $row->getPageTitle(),
                metaDescription: $row->getMetaDescription(),
                keywords: $row->getKeywords(),
            ),
            publication: new PublishedPublication(
                publishedAt: $row->getPublishedAt(),
                updatedAt: $row->getUpdatedAt(),
            ),
            hierarchy: new PublishedPageHierarchy(
                parentId: $row->getParentId(),
                sortOrder: $row->getSortOrder(),
            ),
            rendering: new PublishedPageRendering($row->getTemplateKey()),
            media: new PublishedMedia(
                thumbnail: $media['thumbnail'][0] ?? null,
                gallery: $media['gallery'] ?? [],
                attachments: $media['attachment'] ?? [],
            ),
        );
    }

    private function isReadableFile(FileMetadata $file): bool
    {
        if (in_array($file->usage(), ['thumbnail', 'gallery'], true) && $file->kind() !== 'image') {
            return false;
        }

        if ($file->kind() === 'image') {
            return $file->assetId() !== null && $file->sourceVersion() !== null;
        }

        return $file->kind() === 'file' && $file->storagePath() !== null;
    }
}
