<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Autoloader;
use App\Core\Config\Env;
use App\Core\Database\Attributes\Column;
use App\Core\Database\Attributes\CreatedAt;
use App\Core\Database\Attributes\Entity;
use App\Core\Database\Attributes\GeneratedValue;
use App\Core\Database\Attributes\Id;
use App\Core\Database\Attributes\Query;
use App\Core\Database\Attributes\Table;
use App\Core\Database\Attributes\Transient;
use App\Core\Database\Attributes\UpdatedAt;
use App\Core\Database\ConnectionManager;
use App\Core\Database\DB;
use App\Core\Database\Dialects\MySqlDialect;
use App\Core\Database\Dialects\OracleDialect;
use App\Core\Database\Dialects\PostgresDialect;
use App\Core\Database\Dialects\SqlServerDialect;
use App\Core\Database\Dialects\SqliteDialect;
use App\Core\Database\Jpa\EntityManager;
use App\Core\Database\Jpa\GenerationType;
use App\Core\Database\Jpa\MetadataFactory;
use App\Core\Database\Repository;
use App\Core\Request;
use App\Core\Security\Csrf;

$baseDir = dirname(__DIR__);
require_once $baseDir . '/app/Core/Autoloader.php';
Autoloader::register($baseDir);

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true) . "\n");
    }
}

// -----------------------------------------------------------------------------
// Test fixtures
// -----------------------------------------------------------------------------

enum OrderStatus: string
{
    case PENDING = 'pending';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
}

#[Entity]
#[Table(name: 'users')]
class TestUser
{
    #[Id]
    #[GeneratedValue]
    public ?int $id = null;

    #[Column(length: 100, nullable: false)]
    public string $name;

    #[Column(length: 150, unique: true, nullable: false)]
    public string $email;

    #[Column(type: 'integer', nullable: false)]
    public int $age = 18;

    #[Column(type: 'boolean', nullable: false)]
    public bool $active = true;

    #[Column(type: 'json', nullable: true)]
    public ?array $tags = null;

    #[Transient]
    public string $ephemeralToken = 'ignore-me';

    #[CreatedAt]
    public ?DateTimeImmutable $createdAt = null;

    #[UpdatedAt]
    public ?DateTimeImmutable $updatedAt = null;
}

#[Entity]
#[Table(name: 'orders', connection: 'analytics')]
class AnalyticsOrder
{
    #[Id]
    #[GeneratedValue(GenerationType::UUID)]
    public ?string $id = null;

    #[Column(nullable: false)]
    public int $userId;

    #[Column(length: 30, nullable: false)]
    public OrderStatus $status = OrderStatus::PENDING;

    #[Column(type: 'decimal', precision: 10, scale: 2, nullable: false)]
    public float $amount = 0.0;
}

class TestUserRepository extends Repository
{
    protected static string $entity = TestUser::class;

    #[Query('SELECT * FROM users WHERE age >= :minAge AND active = 1 ORDER BY age DESC')]
    public function findActiveAdults(int $minAge): array
    {
        return $this->executeAttributeQuery(__FUNCTION__, ['minAge' => $minAge]);
    }

    #[Query('SELECT COUNT(*) AS cnt, AVG(age) AS avg_age FROM users WHERE active = :active', hydrate: false)]
    public function aggregateByStatus(int $active): array
    {
        return $this->executeAttributeQuery(__FUNCTION__, ['active' => $active]);
    }
}

class AnalyticsOrderRepository extends Repository
{
    protected static string $entity = AnalyticsOrder::class;
}

// -----------------------------------------------------------------------------
// 1. Env Loader & Default Config Tests
// -----------------------------------------------------------------------------
$tmpEnv = $baseDir . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . '.tmp_test.env';
file_put_contents($tmpEnv, "DB_CONNECTION=sqlite\nDB_DATABASE=\"database/test_env.sqlite\"\nTEST_PORT=3307 # inline comment\nTEST_FLAG=true\n");
Env::reset();
Env::load($tmpEnv, true);

assertSameValue('sqlite', Env::get('DB_CONNECTION'), 'Env parses DB_CONNECTION');
assertSameValue('database/test_env.sqlite', Env::get('DB_DATABASE'), 'Env strips quotes');
assertSameValue(3307, Env::int('TEST_PORT'), 'Env strips inline comment and casts int');
assertSameValue(true, Env::bool('TEST_FLAG'), 'Env casts bool');
unlink($tmpEnv);
Env::reset();

// -----------------------------------------------------------------------------
// 2. Multi-Database Dialect Tests (SQLite, MySQL, PostgreSQL, SQL Server)
// -----------------------------------------------------------------------------
$meta = (new MetadataFactory())->getMetadata(TestUser::class);

$sqlite = new SqliteDialect();
$mysql = new MySqlDialect();
$pgsql = new PostgresDialect();
$sqlsrv = new SqlServerDialect();
$oci = new OracleDialect();

assertSameValue('"users"."email"', $sqlite->quoteIdentifier('users.email'), 'SQLite quotes identifiers');
assertSameValue('`users`.`email`', $mysql->quoteIdentifier('users.email'), 'MySQL quotes identifiers');
assertSameValue('"users"."email"', $pgsql->quoteIdentifier('users.email'), 'Postgres quotes identifiers');
assertSameValue('[users].[email]', $sqlsrv->quoteIdentifier('users.email'), 'SQL Server quotes identifiers');
assertSameValue('"users"."email"', $oci->quoteIdentifier('users.email'), 'Oracle quotes identifiers');

assertTrue(str_contains($sqlite->compileCreateTable($meta), 'INTEGER PRIMARY KEY AUTOINCREMENT'), 'SQLite DDL auto-increment');
assertTrue(str_contains($mysql->compileCreateTable($meta), 'AUTO_INCREMENT PRIMARY KEY'), 'MySQL DDL auto-increment');
assertTrue(str_contains($pgsql->compileCreateTable($meta), 'SERIAL PRIMARY KEY'), 'Postgres DDL auto-increment');
assertTrue(str_contains($sqlsrv->compileCreateTable($meta), 'IDENTITY(1,1) PRIMARY KEY'), 'SQL Server DDL auto-increment');
assertTrue(str_contains($oci->compileCreateTable($meta), 'GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY'), 'Oracle DDL auto-increment');

assertSameValue('LIMIT 10 OFFSET 20', $mysql->compileLimitOffset(10, 20), 'MySQL LIMIT/OFFSET');
assertSameValue('OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY', $sqlsrv->compileLimitOffset(10, 20, true), 'SQL Server OFFSET/FETCH with ORDER BY');
assertSameValue('ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 5 ROWS ONLY', $sqlsrv->compileLimitOffset(5, null, false), 'SQL Server OFFSET/FETCH without ORDER BY');
assertSameValue('OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY', $oci->compileLimitOffset(10, 20), 'Oracle OFFSET/FETCH');

assertTrue(str_starts_with($mysql->buildDsn(['host' => 'db', 'port' => 3306, 'database' => 'app', 'charset' => 'utf8mb4']), 'mysql:host=db;port=3306;dbname=app'), 'MySQL DSN builder');
assertTrue(str_starts_with($pgsql->buildDsn(['host' => 'pg', 'port' => 5432, 'database' => 'app']), 'pgsql:host=pg;port=5432;dbname=app'), 'Postgres DSN builder');
assertTrue(str_starts_with($sqlsrv->buildDsn(['host' => 'ms', 'port' => 1433, 'database' => 'app']), 'sqlsrv:Server=ms,1433;Database=app'), 'SQL Server DSN builder');
assertSameValue('oci:dbname=//ora:1521/ORCL;charset=AL32UTF8', $oci->buildDsn(['host' => 'ora', 'port' => 1521, 'database' => 'ORCL']), 'Oracle DSN builder');

// Verify unified DB_* env variables apply across drivers (no driver-specific DB_PGSQL_* names)
Env::reset();
$_ENV['DB_CONNECTION'] = 'pgsql';
$_ENV['DB_HOST'] = 'pg.internal';
$_ENV['DB_DATABASE'] = 'unified_db';
$_ENV['DB_USERNAME'] = 'pguser';
$loadedConfig = require $baseDir . '/config/database.php';
assertSameValue('pgsql', $loadedConfig['default'], 'Unified DB_CONNECTION selects pgsql');
assertSameValue('pg.internal', $loadedConfig['connections']['pgsql']['host'], 'Unified DB_HOST configures pgsql');
assertSameValue('unified_db', $loadedConfig['connections']['pgsql']['database'], 'Unified DB_DATABASE configures pgsql');
assertSameValue('pguser', $loadedConfig['connections']['pgsql']['username'], 'Unified DB_USERNAME configures pgsql');
assertSameValue('pg.internal', $loadedConfig['connections']['oci']['host'], 'Unified DB_HOST configures oci');
unset($_ENV['DB_CONNECTION'], $_ENV['DB_HOST'], $_ENV['DB_DATABASE'], $_ENV['DB_USERNAME']);
Env::reset();

// -----------------------------------------------------------------------------
// 3. Multi-Connection EntityManager + JPA CRUD + Laravel QueryBuilder + Derived + Custom Queries
// -----------------------------------------------------------------------------
$cm = new ConnectionManager([
    'default' => 'primary',
    'connections' => [
        'primary' => ['driver' => 'sqlite', 'database' => ':memory:'],
        'analytics' => ['driver' => 'sqlite', 'database' => ':memory:'],
    ],
]);
ConnectionManager::setInstance($cm);
$em = new EntityManager($cm);
$em->syncSchema(TestUser::class, AnalyticsOrder::class);

$users = $em->getRepository(TestUserRepository::class);
$orders = $em->getRepository(AnalyticsOrderRepository::class);

// Insert via JPA save()
$u1 = new TestUser();
$u1->name = 'Alice';
$u1->email = 'alice@example.com';
$u1->age = 29;
$u1->tags = ['admin', 'php'];
$users->save($u1);

$u2 = new TestUser();
$u2->name = 'Bob';
$u2->email = 'bob@example.com';
$u2->age = 21;
$u2->active = false;
$users->save($u2);

$u3 = new TestUser();
$u3->name = 'Charlie';
$u3->email = 'charlie@example.com';
$u3->age = 35;
$u3->tags = ['jpa'];
$users->save($u3);

assertSameValue(1, $u1->id, 'Auto-increment ID assigned on save');
assertTrue($u1->createdAt instanceof DateTimeImmutable, 'CreatedAt populated');
assertSameValue(['admin', 'php'], $users->findById(1)?->tags, 'JSON array column hydrated back to PHP array');

// Update via save()
$u1->age = 30;
$users->save($u1);
assertSameValue(30, $users->findById(1)?->age, 'Entity updated via save()');

// Laravel-style fluent queries on Repository
$adults = $users
    ->where('active', true)
    ->where('age', '>=', 25)
    ->orderByDesc('age')
    ->get();
assertSameValue(2, count($adults), 'Laravel-style where()->where()->orderByDesc()->get()');
assertSameValue('Charlie', $adults[0]->name, 'Ordering works on fluent query');

$nested = $users->query()
    ->where(function ($q): void {
        $q->where('name', 'Alice')->orWhere('name', 'Bob');
    })
    ->whereBetween('age', [20, 31])
    ->orderBy('name')
    ->get();
assertSameValue(2, count($nested), 'Nested closure where + whereBetween');

assertSameValue(3, $users->count(), 'Repository count()');
assertTrue($users->whereIn('name', ['Alice', 'Zoe'])->exists(), 'whereIn + exists');
assertSameValue(['Alice', 'Charlie'], $users->where('active', true)->orderBy('name')->pluck('name'), 'pluck()');

$page1 = $users->orderBy('id')->paginate(2, 1);
assertSameValue(2, count($page1->items), 'Paginator page 1 count');
assertSameValue(3, $page1->total, 'Paginator total');
assertSameValue(2, $page1->lastPage, 'Paginator lastPage');
assertTrue($page1->hasMorePages(), 'Paginator hasMorePages');

// Spring Data derived queries
$foundByEmail = $users->findOneByEmail('bob@example.com');
assertSameValue('Bob', $foundByEmail?->name, 'Derived findOneByEmail');

$derivedList = $users->findByActiveAndAgeGreaterThanEqualOrderByAgeAsc(1, 30);
assertSameValue(2, count($derivedList), 'Derived findByActiveAndAgeGreaterThanEqualOrderByAgeAsc');
assertSameValue('Alice', $derivedList[0]->name, 'Derived query ordering');
assertTrue($users->existsByName('Charlie'), 'Derived existsByName');
assertSameValue(2, $users->countByActive(1), 'Derived countByActive');

// Custom #[Query] attribute methods
$attrAdults = $users->findActiveAdults(30);
assertSameValue(2, count($attrAdults), 'Custom #[Query] hydrated entities');
assertSameValue('Charlie', $attrAdults[0]->name, 'Custom #[Query] ordering');

$agg = $users->aggregateByStatus(1);
assertSameValue(2, (int) $agg[0]['cnt'], 'Custom #[Query(hydrate: false)] raw aggregate');

// Custom rawQuery / rawSelect / rawExecute + DB facade
$rawUsers = $users->rawQuery('SELECT * FROM users WHERE name LIKE :pat', ['pat' => 'A%']);
assertSameValue(1, count($rawUsers), 'Repository rawQuery() with named binding');
assertSameValue('Alice', $rawUsers[0]->name, 'rawQuery() hydrates entity');

$dbRows = DB::table('users', 'primary')->where('active', 1)->orderBy('id')->get();
assertSameValue(2, count($dbRows), 'DB::table() on named connection');

// Multi-database: AnalyticsOrder automatically routes to 'analytics' connection + UUID + Enum
$order = new AnalyticsOrder();
$order->userId = 1;
$order->status = OrderStatus::PAID;
$order->amount = 149.95;
$orders->save($order);

assertTrue(is_string($order->id) && strlen($order->id) === 36, 'UUID v4 generated for GenerationType::UUID');
$loadedOrder = $orders->findById($order->id);
assertSameValue(OrderStatus::PAID, $loadedOrder?->status, 'BackedEnum hydrated from secondary DB');
assertSameValue(0, count(DB::connection('primary')->select("SELECT name FROM sqlite_master WHERE type='table' AND name='orders'")), 'orders table NOT in primary DB');
assertSameValue(1, count(DB::connection('analytics')->select("SELECT name FROM sqlite_master WHERE type='table' AND name='orders'")), 'orders table created in analytics DB');

// Dynamic runtime connection switching with onConnection()
$em->forConnection('analytics')->syncSchema(TestUser::class);
$usersOnAnalytics = $users->onConnection('analytics');
$uAnalytics = new TestUser();
$uAnalytics->name = 'AnalyticsUser';
$uAnalytics->email = 'ana@example.com';
$usersOnAnalytics->save($uAnalytics);
assertSameValue(1, $usersOnAnalytics->count(), 'onConnection() persists to analytics DB');
assertSameValue(3, $users->count(), 'primary DB user count unchanged');

// Transaction rollback test
try {
    $users->transaction(function () use ($users): void {
        $uTemp = new TestUser();
        $uTemp->name = 'RollbackUser';
        $uTemp->email = 'rb@example.com';
        $users->save($uTemp);
        throw new RuntimeException('Force rollback');
    });
} catch (RuntimeException) {
}
assertSameValue(3, $users->count(), 'Transaction rolled back on exception');

// -----------------------------------------------------------------------------
// 4. Full End-to-End Application Boot + Default SQLite File + TodoController View CRUD
// -----------------------------------------------------------------------------
$tmpAppDb = $baseDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'test_e2e_' . bin2hex(random_bytes(4)) . '.sqlite';
Env::reset();
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $tmpAppDb;
$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $tmpAppDb;

$app = new Application($baseDir);
assertSameValue('sqlite', $app->database()->getDefaultConnectionName(), 'Default connection is sqlite');

Csrf::reset();
$csrfToken = Csrf::token();

// Missing CSRF token returns 419
$noCsrfResp = $app->handle(new Request(
    method: 'POST',
    path: '/todos',
    body: ['title' => 'No CSRF', 'priority' => 'high']
));
assertSameValue(419, $noCsrfResp->status(), 'POST /todos without CSRF token returns 419');

// Validation failure returns 422 HTML with error message
$invalidResp = $app->handle(new Request(
    method: 'POST',
    path: '/todos',
    body: ['_token' => $csrfToken, 'title' => 'A', 'priority' => 'high']
));
assertSameValue(422, $invalidResp->status(), 'POST /todos invalid title returns 422');

// Create Todo -> 302 redirect & auto-creates SQLite file
$createResp = $app->handle(new Request(
    method: 'POST',
    path: '/todos',
    body: ['_token' => $csrfToken, 'title' => 'Write JPA Docs', 'description' => 'Include Todo CRUD view', 'priority' => 'high']
));
assertSameValue(302, $createResp->status(), 'POST /todos creates todo and redirects');
assertTrue(is_file($tmpAppDb), 'Default SQLite database file auto-created');

// Read & filter Todo in HTML view
$listResp = $app->handle(new Request('GET', '/todos', ['priority' => 'high', 'q' => 'JPA']));
assertSameValue(200, $listResp->status(), 'GET /todos returns 200');
assertTrue(str_contains($listResp->content(), 'Write JPA Docs'), 'GET /todos renders created todo');
assertTrue(str_contains($listResp->content(), 'Total: 1'), 'GET /todos renders custom #[Query] summary');

// Toggle completion
$toggleResp = $app->handle(new Request('POST', '/todos/1/toggle', [], ['_token' => $csrfToken]));
assertSameValue(302, $toggleResp->status(), 'POST /todos/1/toggle redirects');
$completedResp = $app->handle(new Request('GET', '/todos', ['status' => 'completed']));
assertTrue(str_contains($completedResp->content(), 'Done: 1'), 'Toggle updates completed count');

// Update Todo (including string 'false' for completed)
$updateResp = $app->handle(new Request(
    method: 'POST',
    path: '/todos/1/update',
    body: ['_token' => $csrfToken, 'title' => 'Write Updated JPA Docs', 'description' => 'Verified', 'priority' => 'low', 'completed' => 'false']
));
assertSameValue(302, $updateResp->status(), 'POST /todos/1/update redirects');
$afterUpdateResp = $app->handle(new Request('GET', '/todos'));
assertTrue(str_contains($afterUpdateResp->content(), 'Write Updated JPA Docs'), 'GET /todos shows updated title');
assertTrue(str_contains($afterUpdateResp->content(), 'Pending: 1'), 'completed="false" properly sets completed to false');

// Delete Todo
$deleteResp = $app->handle(new Request('POST', '/todos/1/delete', [], ['_token' => $csrfToken]));
assertSameValue(302, $deleteResp->status(), 'POST /todos/1/delete redirects');
$afterDeleteResp = $app->handle(new Request('GET', '/todos'));
assertTrue(str_contains($afterDeleteResp->content(), 'No todos found.'), 'GET /todos shows empty state after delete');

// Function query, manual #[Query], and normal query on TodoRepository
$todoRepo = $app->entityManager()->getRepository(\App\Repositories\TodoRepository::class);
$tA = new \App\Entities\Todo();
$tA->title = 'High Priority Task';
$tA->priority = 'high';
$tA->completed = false;
$todoRepo->save($tA);

$tB = new \App\Entities\Todo();
$tB->title = 'Done High Task';
$tB->priority = 'high';
$tB->completed = true;
$todoRepo->save($tB);

assertSameValue(1, count($todoRepo->findByPriorityCustom('high')), 'Protected #[Query] function query auto-binds defaults');
assertSameValue(2, count($todoRepo->findByPriority('high')), 'Derived function query findByPriority works');
assertSameValue(1, count($todoRepo->where('priority', 'high')->where('completed', false)->get()), 'Normal fluent query works');
assertSameValue(1, count($todoRepo->rawQuery('SELECT * FROM todos WHERE completed = :done', ['done' => 1])), 'Manual rawQuery works');

$clearResp = $app->handle(new Request('POST', '/todos/clear-completed', [], ['_token' => $csrfToken]));
assertSameValue(302, $clearResp->status(), 'POST /todos/clear-completed redirects');
assertSameValue(1, $todoRepo->count(), 'clear-completed removed only completed todos');

$app->database()->disconnect();
if (is_file($tmpAppDb)) {
    unlink($tmpAppDb);
}
unset($_ENV['DB_CONNECTION'], $_ENV['DB_DATABASE'], $_SERVER['DB_CONNECTION'], $_SERVER['DB_DATABASE']);

echo "Tests finished: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
