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

use Lemonade\Cms\Page\Tests\Integration\Support\PublishedPageIntegrationEnvironment;
use Lemonade\Cms\Routing\Locale\PublicLocaleResolution;
use Lemonade\Framework\Database\Connection\DatabaseDialect;
use Lemonade\Framework\Database\Instrumentation\DatabaseObserverInterface;
use PHPUnit\Framework\TestCase;

/**
 * Protects the hierarchical public Page SQL shape and query order
 */
final class PublishedPageSqlParityTest extends TestCase
{
    public function testRepresentativeTreeOperationsPreserveRawSqlAndQueryOrder(): void
    {
        $environment = new PublishedPageIntegrationEnvironment();

        try {
            $database = $environment->getDatabase();
            $database->statement("INSERT INTO system_language VALUES ('cs',1,1,1),('en',1,2,0)");
            foreach ([
                [1, null, 0, 'default'],
                [2, 1, 0, 'content'],
            ] as [$id, $parentId, $sortOrder, $templateKey]) {
                $database->statement(
                    'INSERT INTO cms_page (id,parent_id,sort_order,template_key,created_at,updated_at) VALUES (?,?,?,?,?,?)',
                    [$id, $parentId, $sortOrder, $templateKey, '2026-01-01 00:00:00', '2026-01-02 00:00:00'],
                );
                foreach (['cs', 'en'] as $localeCode) {
                    $database->statement(
                        'INSERT INTO cms_page_translation (page_id,locale,title,summary,keywords,publication_state,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
                        [$id, $localeCode, 'Page ' . $id, 'Summary ' . $id, 'page, ' . $id, 2, '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-03 00:00:00'],
                    );
                    $database->statement(
                        'INSERT INTO cms_route (module_code,entity_id,locale,path,created_at,updated_at,deleted_at) VALUES (?,?,?,?,?,?,NULL)',
                        ['cms.page', $id, $localeCode, $id === 1 ? 'root' : 'root/child', '2026-01-01 00:00:00', '2026-01-04 00:00:00'],
                    );
                }
            }

            $reader = $environment->createReader();
            $locale = PublicLocaleResolution::route('cs', 'cs', 'root/child');
            $child = $reader->record(2, $locale);
            self::assertNotNull($child);
            $operations = [
                'record' => static fn() => $reader->record(2, $locale),
                'search' => static fn() => $reader->search($locale, 'Summary', 10),
                'parent' => static fn() => $reader->parent($child, $locale),
                'children' => static fn() => $reader->children(1, $locale),
                'ancestors' => static fn() => $reader->ancestors($child, $locale),
                'alternatives' => static fn() => $reader->languageAlternatives(2, $locale),
                'sitemap' => static fn() => iterator_to_array($reader->sitemapEntries($locale)),
                'public' => static fn() => $reader->isPublicInAnyLocale(2),
            ];
            $queriesByOperation = [];

            foreach ($operations as $name => $operation) {
                $observer = new class implements DatabaseObserverInterface {
                    /** @var list<array{sql:string,fingerprint:string}> */
                    public array $queries = [];

                    public function queryCompleted(string $sql, float $durationMs, bool $successful, array $bindings = [], ?DatabaseDialect $dialect = null): void
                    {
                        $this->queries[] = [
                            'sql' => $sql,
                            'fingerprint' => hash('sha256', $sql),
                        ];
                    }

                    public function connectionCompleted(float $durationMs, bool $successful): void {}
                };
                $environment->getInstrumentation()->collect(
                    static function () use ($operation): void {
                        $operation();
                    },
                    $observer,
                );
                $queriesByOperation[$name] = $observer->queries;
            }

            $actualFingerprints = array_map(
                static fn(array $queries): array => array_column($queries, 'fingerprint'),
                $queriesByOperation,
            );
            $expectedFingerprints = [
                'record' => [
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    'b8e18085727b07c17bf894d82f7b5acac0200c5f01effdcd8294cde9f2ea44f0',
                ],
                'search' => [
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    '4278193ff19b73e54f7374d3ae91db7d61f1cd5b3aad7a2dcf9d970d2d48ab9f',
                    '4f6001b5be70dcc3b27a5186890931f2fc79693a92f6fa88273d061da7d1e831',
                ],
                'parent' => [
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    'b8e18085727b07c17bf894d82f7b5acac0200c5f01effdcd8294cde9f2ea44f0',
                ],
                'children' => [
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    'b8e18085727b07c17bf894d82f7b5acac0200c5f01effdcd8294cde9f2ea44f0',
                ],
                'ancestors' => [
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    'b8e18085727b07c17bf894d82f7b5acac0200c5f01effdcd8294cde9f2ea44f0',
                ],
                'alternatives' => [
                    'e7cce0882aa3525cd73e1186c7eaf2b1b1c008217eed1276abed1dd19833a8d8',
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                ],
                'sitemap' => [
                    '00c38cc76bfbdb84d3ffb3defe06e6f766d7114cb4c15238f68a55db976f6cee',
                ],
                'public' => [
                    'e7cce0882aa3525cd73e1186c7eaf2b1b1c008217eed1276abed1dd19833a8d8',
                    '2b35324803bb86956569a7d100c720d12a228491093b91e4b22d4b52d0f9014a',
                ],
            ];

            self::assertSame($expectedFingerprints, $actualFingerprints);
            self::assertSame(
                [
                    'record' => 2,
                    'search' => 3,
                    'parent' => 2,
                    'children' => 2,
                    'ancestors' => 2,
                    'alternatives' => 3,
                    'sitemap' => 1,
                    'public' => 2,
                ],
                array_map(count(...), $queriesByOperation),
            );
            foreach (['record', 'search', 'parent', 'children', 'ancestors'] as $operation) {
                self::assertStringContainsString('`translation`.`keywords`', $queriesByOperation[$operation][0]['sql']);
            }
            self::assertStringContainsString('`translation`.`keywords`', $queriesByOperation['alternatives'][1]['sql']);
            self::assertStringContainsString('`translation`.`keywords`', $queriesByOperation['alternatives'][2]['sql']);
            self::assertStringNotContainsString('`translation`.`keywords`', $queriesByOperation['sitemap'][0]['sql']);
        } finally {
            $environment->close();
        }
    }
}
