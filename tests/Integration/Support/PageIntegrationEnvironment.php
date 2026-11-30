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

namespace Lemonade\Cms\Page\Tests\Integration\Support;

use Lemonade\Admin\Action\Http\Controller\ModuleActionController;
use Lemonade\Admin\Action\ModuleActionDispatcher;
use Lemonade\Admin\Action\ModuleActionRegistry;
use Lemonade\Admin\Audit\AuditLogService;
use Lemonade\Admin\Audit\AuditLogWriterInterface;
use Lemonade\Admin\Auth\AuthenticationService;
use Lemonade\Admin\Auth\CurrentUserProvider;
use Lemonade\Admin\Auth\LocalAuthenticationProvider;
use Lemonade\Admin\Authorization\AuthorizationService;
use Lemonade\Admin\Cms\Content\CmsAdminRuntime;
use Lemonade\Admin\DataGrid\DataGridRegistry;
use Lemonade\Admin\Editor\EditorDispatcher;
use Lemonade\Admin\Editor\EditorRegistry;
use Lemonade\Admin\Editor\Lock\EditorLockManager;
use Lemonade\Admin\Editor\Lock\EditorLockOwnerReleaserInterface;
use Lemonade\Admin\Event\DomainEventDispatcher;
use Lemonade\Admin\Event\TransactionalEventProcessor;
use Lemonade\Admin\Http\AdminAuthorizationResponseHandler;
use Lemonade\Admin\Identity\LocalActorGuard;
use Lemonade\Admin\Identity\LocalUserDirectory;
use Lemonade\Admin\Localization\AdminUiLocale;
use Lemonade\Admin\Localization\LanguageRegistry;
use Lemonade\Admin\Module\AdminModuleAccessPolicy;
use Lemonade\Admin\Module\AdminModuleRegistry;
use Lemonade\Admin\Module\AdminModuleRouteResolver;
use Lemonade\Admin\Module\ModuleProviderResolver;
use Lemonade\Admin\Navigation\AdminNavigationGroupRegistry;
use Lemonade\Admin\Page\ModulePageRegistry;
use Lemonade\Admin\Routing\AdminRoutingConfiguration;
use Lemonade\Cms\Page\Actions\PageActionRegistrar;
use Lemonade\Cms\Page\CmsPageServiceProvider;
use Lemonade\Cms\Page\Editor\PageAdminEditorDefinitionFactory;
use Lemonade\Cms\Page\Migrations\CreateCmsPages;
use Lemonade\Cms\Page\Models\PageModel;
use Lemonade\Cms\Page\ModuleManifest;
use Lemonade\Cms\Page\PageModulePageProvider;
use Lemonade\Cms\Page\Publication\PagePublicationPlanResolver;
use Lemonade\Cms\Page\Routing\PageSubtreeRouteMapper;
use Lemonade\Cms\Page\Services\PageService;
use Lemonade\Cms\Page\Template\PageTemplateDefinition;
use Lemonade\Cms\Page\Template\PageTemplateProviderInterface;
use Lemonade\Cms\Routing\Cms\CmsReservedPathGuard;
use Lemonade\Cms\Routing\Cms\CmsRouteCandidateResolver;
use Lemonade\Cms\Routing\Cms\CmsRouteRepository;
use Lemonade\Cms\Routing\Cms\CmsRouteReservationService;
use Lemonade\Cms\Routing\Cms\PublicCmsRouteRegistrar;
use Lemonade\Cms\Routing\Locale\PublicLocaleRegistryInterface;
use Lemonade\Cms\Routing\Locale\PublicLocaleSnapshot;
use Lemonade\Framework\Cache\CacheManager;
use Lemonade\Framework\Cache\Store\ArrayCacheItemPool;
use Lemonade\Framework\Container\Container;
use Lemonade\Framework\Container\ContainerInterface;
use Lemonade\Framework\Container\ScopeKind;
use Lemonade\Framework\Core\Http\ResponseBuilder;
use Lemonade\Framework\Database\Connection\DatabaseConfig;
use Lemonade\Framework\Database\Database;
use Lemonade\Framework\Database\Driver\Mysql\MysqlConnection;
use Lemonade\Framework\Database\Driver\Mysql\MysqlDatabaseDriver;
use Lemonade\Framework\Database\Driver\Mysql\MysqlIdentifierEscaper;
use Lemonade\Framework\Database\Driver\Mysql\MysqlSchemaGrammar;
use Lemonade\Framework\Database\Driver\Mysql\MysqlSqlEscaper;
use Lemonade\Framework\Database\Instrumentation\Internal\DatabaseInstrumentation;
use Lemonade\Framework\Database\Schema\Schema;
use Lemonade\Framework\Database\Schema\SchemaCompiler;
use Lemonade\Framework\Database\Sql\IdentifierProtector;
use Lemonade\Framework\Http\Request\HttpRequestInspector;
use Lemonade\Framework\Http\Response\Responses;
use Lemonade\Framework\Localization\TranslatorInterface;
use Lemonade\Framework\Routing\ControllerAction;
use Lemonade\Framework\Routing\Router;
use Lemonade\Framework\Routing\UrlGenerator;
use Lemonade\Framework\Security\Csrf\CsrfTokenManager;
use Lemonade\Framework\Session\Contract\SessionInterface;
use Lemonade\Framework\Session\Flash\SessionFlashBag;
use Lemonade\Framework\Support\Slug\Slugger;
use Lemonade\Framework\Validation\FormValidation;
use Lemonade\Framework\Validation\Rule\RuleRegistry;
use Lemonade\Framework\Validation\ValidationRuleResolver;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Owns isolated Page integration infrastructure without creating domain fixtures
 */
final readonly class PageIntegrationEnvironment
{
    private MysqlConnection $connection;

    private Database $database;

    private MysqlDatabaseDriver $driver;

    private ContainerInterface $scope;

    private ModuleActionController $controller;

    private EditorDispatcher $editor;

    private AuthorizationService $authorization;

    private UrlGenerator $urls;

    private AdminModuleRouteResolver $moduleRoutes;

    private LanguageRegistry $languages;

    private CmsRouteReservationService $routes;

    /**
     * Resets the guarded schema and constructs the real Page Admin transport
     */
    public function __construct()
    {
        $databaseName = getenv('PAGE_INTEGRATION_DATABASE');
        if (!is_string($databaseName) || preg_match('/^cms_page_test_[a-zA-Z0-9_]+$/D', $databaseName) !== 1) {
            throw new RuntimeException('Set PAGE_INTEGRATION_DATABASE to a dedicated cms_page_test_ database.');
        }

        $config = DatabaseConfig::fromArray([
            'driver' => 'mysql',
            'host' => getenv('PAGE_INTEGRATION_HOST') !== false ? getenv('PAGE_INTEGRATION_HOST') : 'db',
            'database' => $databaseName,
            'username' => 'db',
            'password' => 'db',
        ]);
        $connection = new MysqlConnection($config, new DatabaseInstrumentation());
        $escaper = new MysqlIdentifierEscaper('');
        $driver = new MysqlDatabaseDriver($connection, $config, $escaper, new IdentifierProtector($escaper));
        $database = new Database($connection, $driver);

        $this->connection = $connection;
        $this->database = $database;
        $this->driver = $driver;

        $this->resetSchema();
        $this->migrate($config, $escaper, $driver);

        $translator = $this->createTranslator();
        $session = $this->createSession();
        $audit = new AuditLogService($database);
        $authentication = new AuthenticationService(
            new LocalAuthenticationProvider($database),
            $session,
            $database,
            new CsrfTokenManager($session),
            $audit,
        );
        $currentUser = new CurrentUserProvider($authentication, $database);
        $authorization = new AuthorizationService($currentUser, $database);
        $languages = new LanguageRegistry($database, new CacheManager(new ArrayCacheItemPool()));
        $events = new TransactionalEventProcessor($database, $audit, new DomainEventDispatcher(new NullLogger()));
        $runtime = new CmsAdminRuntime($events, $languages, new LocalUserDirectory($database));
        $routes = $this->createRouteReservations($database);
        $router = $this->createRouter();
        $urls = new UrlGenerator($router);

        $modules = new AdminModuleRegistry(new AdminNavigationGroupRegistry());
        $modules->register(new ModuleManifest());
        $moduleRoutes = new AdminModuleRouteResolver($modules);
        $grids = new DataGridRegistry();
        $editors = new EditorRegistry();
        $pages = new ModulePageRegistry();
        $actions = new ModuleActionRegistry();

        $container = new Container();
        foreach ([
            Database::class => $database,
            \Lemonade\Framework\Database\DatabaseDriverInterface::class => $driver,
            CmsAdminRuntime::class => $runtime,
            CmsRouteReservationService::class => $routes,
            LanguageRegistry::class => $languages,
            LocalActorGuard::class => new LocalActorGuard($currentUser),
            AuthorizationService::class => $authorization,
            AdminModuleRouteResolver::class => $moduleRoutes,
            UrlGenerator::class => $urls,
            TranslatorInterface::class => $translator,
            TransactionalEventProcessor::class => $events,
            LocalUserDirectory::class => new LocalUserDirectory($database),
        ] as $id => $service) {
            $container->instance($id, $service);
        }
        $container->singletonTagged(
            'test.page.template.content',
            new PageTemplateDefinition('content', 'Content'),
            PageTemplateDefinition::class,
        );

        (new CmsPageServiceProvider())->register($container);
        $editors->register(ModuleManifest::CODE, \Lemonade\Cms\Page\Editor\PageEditor::class);
        $pages->registerEditor(ModuleManifest::CODE, PageModulePageProvider::class);
        (new PageActionRegistrar($actions))->register();

        $scope = $container->beginScope(ScopeKind::Request);
        $resolver = new ModuleProviderResolver($grids, $editors, $pages, $actions, $scope);
        $validation = new FormValidation($translator, new ValidationRuleResolver(new RuleRegistry(), $scope));
        $locks = new EditorLockManager(
            $database,
            $currentUser,
            new class implements EditorLockOwnerReleaserInterface {
                public function releaseOwnedByUser(int $userId): void {}
            },
        );
        $editor = new EditorDispatcher($modules, $resolver, $authorization, $validation, $locks);
        $container->instance(EditorDispatcher::class, $editor);
        $transport = new ModuleActionDispatcher(
            $moduleRoutes,
            new AdminModuleAccessPolicy($authorization, $currentUser),
            $resolver,
            $authorization,
            $locks,
            $pages,
        );
        $http = new Psr17Factory();

        $this->scope = $scope;
        $this->editor = $editor;
        $this->authorization = $authorization;
        $this->urls = $urls;
        $this->moduleRoutes = $moduleRoutes;
        $this->languages = $languages;
        $this->routes = $routes;
        $this->controller = new ModuleActionController(
            $transport,
            new AdminAuthorizationResponseHandler(new HttpRequestInspector(), new AdminRoutingConfiguration('/admin')),
            new AdminUiLocale($session, $translator),
            $translator,
            $pages,
            $moduleRoutes,
            new Responses(new ResponseBuilder($http, $http)),
            $urls,
            new SessionFlashBag($session),
        );
    }

    public function getDatabase(): Database
    {
        return $this->database;
    }

    public function getEditor(): EditorDispatcher
    {
        return $this->editor;
    }

    public function getEditorDefinitionFactory(): PageAdminEditorDefinitionFactory
    {
        return new PageAdminEditorDefinitionFactory($this->urls, $this->moduleRoutes);
    }

    public function getTemplates(): PageTemplateProviderInterface
    {
        return $this->scope->get(PageTemplateProviderInterface::class);
    }

    public function createService(AuditLogWriterInterface $audit): PageService
    {
        return new PageService(
            new PageModel($this->driver),
            $this->languages,
            $this->routes,
            new Slugger(),
            new TransactionalEventProcessor(
                $this->database,
                $audit,
                new DomainEventDispatcher(new NullLogger()),
            ),
            $this->getTemplates(),
            new PageSubtreeRouteMapper(),
            new PagePublicationPlanResolver(),
            new LocalUserDirectory($this->database),
        );
    }

    public function create(): int
    {
        $response = $this->controller->create('pages', $this->request('create', []));
        $data = $this->responseData($response, 200);

        return (int) $data['data']['id'];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function save(int $pageId, array $payload, int $status = 200): array
    {
        $response = $this->controller->entity('pages', $pageId, $this->request('save', $payload));

        return $this->responseData($response, $status);
    }

    public function changeUrl(int $pageId, string $locale, string $segment): void
    {
        $response = $this->controller->entity('pages', $pageId, $this->request('change-url', [
            'locale' => $locale,
            'url_segment' => $segment,
        ]));
        $this->responseData($response, 200);
    }

    /**
     * Replaces super-admin access with explicitly named permissions
     *
     * @param list<string> $permissionCodes
     */
    public function usePermissions(array $permissionCodes): void
    {
        $this->database->statement('UPDATE system_role SET is_super_admin = 0 WHERE id = 1');
        $this->database->statement('DELETE FROM system_role_permission');
        $this->database->statement('DELETE FROM system_permission');

        foreach (array_values($permissionCodes) as $index => $code) {
            $permissionId = $index + 1;
            $this->database->statement(
                'INSERT INTO system_permission VALUES (?,?,?,?)',
                [$permissionId, $code, $code, ModuleManifest::CODE],
            );
            $this->database->statement(
                'INSERT INTO system_role_permission VALUES (?,?)',
                [1, $permissionId],
            );
        }

        $this->authorization->invalidate();
    }

    public function lockByOtherUser(int $pageId): void
    {
        $this->database->table('admin_editor_lock')
            ->where('resource_type', ModuleManifest::CODE)
            ->where('resource_id', (string) $pageId)
            ->set(['owner_user_id' => 9, 'owner_key' => 'user:9'])
            ->update();
    }

    /**
     * @return array<string,list<array<string,mixed>>>
     */
    public function contentSnapshot(): array
    {
        $snapshot = [];
        foreach (['cms_page', 'cms_page_translation', 'cms_route', 'system_audit_log'] as $table) {
            $snapshot[$table] = $this->database->table($table)->orderBy('id')->getArray();
        }

        return $snapshot;
    }

    public function close(): void
    {
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }

        $this->scope->close();
        $this->resetSchema();
        $this->connection->close();
    }

    private function migrate(
        DatabaseConfig $config,
        MysqlIdentifierEscaper $escaper,
        MysqlDatabaseDriver $driver,
    ): void {
        foreach ([
            'CREATE TABLE system_user (id BIGINT UNSIGNED PRIMARY KEY, email VARCHAR(255), first_name VARCHAR(255), last_name VARCHAR(255), active TINYINT, deleted_at DATETIME NULL)',
            'CREATE TABLE system_role (id BIGINT PRIMARY KEY, deleted_at DATETIME NULL, is_super_admin TINYINT)',
            'CREATE TABLE system_user_role (user_id BIGINT, role_id BIGINT)',
            'CREATE TABLE system_role_permission (role_id BIGINT, permission_id BIGINT)',
            'CREATE TABLE system_permission (id BIGINT PRIMARY KEY, code VARCHAR(255), name_key VARCHAR(255), module_code VARCHAR(255))',
            'CREATE TABLE system_user_permission (user_id BIGINT, permission_id BIGINT, effect VARCHAR(10))',
            'CREATE TABLE system_language (code VARCHAR(10) PRIMARY KEY, name VARCHAR(100), enabled TINYINT, is_default TINYINT, sort_order INT)',
            'CREATE TABLE system_audit_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event_code VARCHAR(255), module_code VARCHAR(255), entity_type VARCHAR(255), entity_key VARCHAR(255), actor_type VARCHAR(30), actor_key VARCHAR(255), actor_user_id BIGINT UNSIGNED, payload TEXT, created_at DATETIME)',
            'CREATE TABLE cms_route (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, module_code VARCHAR(100), entity_id BIGINT UNSIGNED, locale VARCHAR(10), path VARCHAR(700), created_at DATETIME, updated_at DATETIME, deleted_at DATETIME NULL, UNIQUE KEY uq_cms_route_target (module_code,entity_id,locale), UNIQUE KEY uq_cms_route_locale_path (locale,path))',
            'CREATE TABLE admin_editor_lock (resource_type VARCHAR(100), resource_id VARCHAR(100), owner_key VARCHAR(100), owner_user_id BIGINT, created_at DATETIME, updated_at DATETIME, UNIQUE KEY (resource_type,resource_id))',
        ] as $sql) {
            $this->database->statement($sql);
        }
        $this->database->statement("INSERT INTO system_user VALUES (7, 'test@example.test', 'Test', 'User', 1, NULL), (9, 'other@example.test', 'Other', 'User', 1, NULL)");
        $this->database->statement('INSERT INTO system_role VALUES (1, NULL, 1)');
        $this->database->statement('INSERT INTO system_user_role VALUES (7, 1)');
        $this->database->statement("INSERT INTO system_language VALUES ('cs','Czech',1,1,1), ('en','English',1,0,2)");

        $schema = new Schema(
            new SchemaCompiler(new MysqlSchemaGrammar(new MysqlSqlEscaper($escaper), $config)),
            $driver,
        );
        (new CreateCmsPages())->up($schema);
    }

    private function createRouteReservations(Database $database): CmsRouteReservationService
    {
        $locales = new class implements PublicLocaleRegistryInterface {
            public function snapshot(): PublicLocaleSnapshot
            {
                return new PublicLocaleSnapshot('cs', ['cs', 'en'], ['cs', 'en']);
            }
        };
        $router = new Router();
        (new PublicCmsRouteRegistrar())->registerRoutes($router);
        $guard = new CmsReservedPathGuard($router, new ServerRequest('GET', '/'), $locales);

        return new CmsRouteReservationService(
            new CmsRouteRepository($database),
            new CmsRouteCandidateResolver(),
            $guard,
        );
    }

    private function createRouter(): Router
    {
        $router = new Router();
        $target = ControllerAction::for(PageModulePageProvider::class, 'editor');
        $router->getNamed('admin.cms.module.edit', '/admin/cms/{module}/{id}', $target);
        $router->postNamed('admin.cms.module.ajax.entity', '/admin/cms/{module}/{id}/ajax', $target);
        $router->postNamed('admin.cms.module.update', '/admin/cms/{module}/{id}/save', $target);
        $router->getNamed('admin.cms.module.index', '/admin/cms/{module}', $target);

        return $router;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function request(string $action, array $payload): ServerRequest
    {
        return new ServerRequest(
            'POST',
            '/admin/cms/pages/ajax',
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            json_encode(['action' => $action, 'payload' => $payload], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function responseData(ResponseInterface $response, int $status): array
    {
        if ($response->getStatusCode() !== $status) {
            throw new RuntimeException('Unexpected response: ' . (string) $response->getBody());
        }

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new RuntimeException('Response must be a JSON object.');
        }

        return $data;
    }

    private function createTranslator(): TranslatorInterface
    {
        return new class implements TranslatorInterface {
            private ?string $locale = 'en';

            public function setLocale(?string $locale): self
            {
                $this->locale = $locale;

                return $this;
            }

            public function locale(): ?string
            {
                return $this->locale;
            }

            public function get(string $key, array $replacements = [], ?string $locale = null): string
            {
                return $key;
            }

            public function group(string $group, ?string $locale = null): array
            {
                return [];
            }

            public function all(?string $locale = null): array
            {
                return [];
            }
        };
    }

    private function createSession(): SessionInterface
    {
        return new class implements SessionInterface {
            /** @var array<string,mixed> */
            private array $values = ['admin.auth.user_id' => 7];

            private bool $started = false;

            public function start(): void
            {
                $this->started = true;
            }

            public function started(): bool
            {
                return $this->started;
            }

            public function has(string $key): bool
            {
                return array_key_exists($key, $this->values);
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }

            public function set(string $key, mixed $value): void
            {
                $this->values[$key] = $value;
            }

            public function remove(string $key): void
            {
                unset($this->values[$key]);
            }

            public function clear(): void
            {
                $this->values = [];
            }

            public function destroy(): void
            {
                $this->clear();
                $this->started = false;
            }

            public function regenerate(bool $deleteOldSession = true): void {}
        };
    }

    private function resetSchema(): void
    {
        $this->database->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($this->database->select('SHOW TABLES') as $row) {
                $table = (string) array_values($row)[0];
                $this->database->statement('DROP TABLE `' . str_replace('`', '``', $table) . '`');
            }
        } finally {
            $this->database->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
