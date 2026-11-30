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

namespace Lemonade\Cms\Page\Migrations;

use Lemonade\Cms\Content\CmsContentSchema;
use Lemonade\Framework\Database\Migration\MigrationInterface;
use Lemonade\Framework\Database\Schema\Blueprint\TableBlueprint;
use Lemonade\Framework\Database\Schema\Schema;

/**
 * Creates the stable page tree and localized content tables
 */
final readonly class CreateCmsPages implements MigrationInterface
{
    /**
     * Returns the stable schema migration identifier
     */
    public static function identifier(): string
    {
        return '20261019120000_create_cms_pages';
    }

    /**
     * Creates the two page tables with database invariants
     */
    public function up(Schema $schema): void
    {
        $schema->create('cms_page', static function (TableBlueprint $table): void {
            $table->id()->comment('Stabilni identifikator stranky');
            $table->unsignedBigInteger('created_by')->nullable()->comment('Puvodni lokalni tvurce stranky');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('Posledni lokalni uzivatel, ktery aggregate skutecne zmenil');
            $table->unsignedBigInteger('deleted_by')->nullable()->comment('Lokalni uzivatel, ktery provedl aktualni soft delete');
            $table->unsignedBigInteger('owner_id')->nullable()->comment('Aktualni vlastnik celeho page aggregate');
            $table->unsignedBigInteger('parent_id')->nullable()->comment('Volitelny rodic ve spolecne jazykove hierarchii');
            $table->unsignedInteger('sort_order')->default(0)->comment('Poradi mezi sourozenci');
            $table->string('template_key', 100)->comment('Hostem interpretovany klic sablony');
            $table->timestamps();
            $table->datetime('deleted_at')->nullable()->comment('Okamzik soft delete cele stranky');
            $table->index(['parent_id', 'sort_order', 'id'], 'idx_cms_page_parent_order');
            $table->index(['deleted_at'], 'idx_cms_page_deleted');
            $table->index(['template_key'], 'idx_cms_page_template');
            $table->index(['owner_id', 'deleted_at'], 'idx_cms_page_owner_deleted');
            $table->foreign('parent_id', 'fk_cms_page_parent')->references('id')->on('cms_page')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('created_by', 'fk_cms_page_created_by')->references('id')->on('system_user')->nullOnDelete()->restrictOnUpdate();
            $table->foreign('updated_by', 'fk_cms_page_updated_by')->references('id')->on('system_user')->nullOnDelete()->restrictOnUpdate();
            $table->foreign('deleted_by', 'fk_cms_page_deleted_by')->references('id')->on('system_user')->nullOnDelete()->restrictOnUpdate();
            $table->foreign('owner_id', 'fk_cms_page_owner')->references('id')->on('system_user')->nullOnDelete()->restrictOnUpdate();
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
        }, ifNotExists: true);

        $schema->create('cms_page_translation', static function (TableBlueprint $table): void {
            CmsContentSchema::translation($table, 'cms_page', 'page_id');
        }, ifNotExists: true);
    }
}
