# PHP Micro Framework

A lightweight, zero-dependency PHP 8.2+ web framework focused on **Routes**, **Controllers**, **Views**, **Request Validation**, **REST APIs**, and a **Spring Boot JPA–style Multi-Database Entity & Repository layer** with **Laravel-style fluent queries** and **custom SQL support**. Routing uses Spring Boot–style PHP 8 attributes (`#[Controller]`, `#[RestController]`, `#[GetMapping]`, etc.), and the view engine supports master layouts, partials, sections, stacks, and form error/old-input helpers.

## Requirements

- PHP `8.2` or higher

## Project Structure

```text
.
├── app/
│   ├── Controllers/
│   │   ├── Api/
│   │   │   └── ItemController.php
│   │   ├── ContactController.php
│   │   ├── HomeController.php
│   │   └── TodoController.php
│   ├── Core/
│   │   ├── Attributes/
│   │   │   ├── Controller.php
│   │   │   ├── DeleteMapping.php
│   │   │   ├── GetMapping.php
│   │   │   ├── Layout.php
│   │   │   ├── PatchMapping.php
│   │   │   ├── PostMapping.php
│   │   │   ├── PutMapping.php
│   │   │   ├── RequestMapping.php
│   │   │   └── RestController.php
│   │   ├── Config/
│   │   │   └── Env.php
│   │   ├── Database/
│   │   │   ├── Attributes/
│   │   │   │   ├── Column.php
│   │   │   │   ├── CreatedAt.php
│   │   │   │   ├── Entity.php
│   │   │   │   ├── GeneratedValue.php
│   │   │   │   ├── Id.php
│   │   │   │   ├── Query.php
│   │   │   │   ├── Table.php
│   │   │   │   ├── Transient.php
│   │   │   │   └── UpdatedAt.php
│   │   │   ├── Dialects/
│   │   │   │   ├── AbstractDialect.php
│   │   │   │   ├── DialectInterface.php
│   │   │   │   ├── MySqlDialect.php
│   │   │   │   ├── OracleDialect.php
│   │   │   │   ├── PostgresDialect.php
│   │   │   │   ├── SqliteDialect.php
│   │   │   │   └── SqlServerDialect.php
│   │   │   ├── Jpa/
│   │   │   │   ├── ColumnMetadata.php
│   │   │   │   ├── EntityManager.php
│   │   │   │   ├── EntityMapper.php
│   │   │   │   ├── EntityMetadata.php
│   │   │   │   ├── GenerationType.php
│   │   │   │   └── MetadataFactory.php
│   │   │   ├── Connection.php
│   │   │   ├── ConnectionManager.php
│   │   │   ├── DB.php
│   │   │   ├── Paginator.php
│   │   │   ├── QueryBuilder.php
│   │   │   ├── RawExpression.php
│   │   │   └── Repository.php
│   │   ├── Security/
│   │   │   ├── Csrf.php
│   │   │   └── CsrfException.php
│   │   ├── Validation/
│   │   │   ├── ValidationException.php
│   │   │   └── Validator.php
│   │   ├── Application.php
│   │   ├── Autoloader.php
│   │   ├── Controller.php
│   │   ├── Request.php
│   │   ├── Response.php
│   │   ├── Router.php
│   │   └── View.php
│   ├── Entities/
│   │   └── Todo.php
│   ├── Repositories/
│   │   └── TodoRepository.php
│   └── Views/
│       ├── errors/
│       │   └── 404.php
│       ├── layouts/
│       │   ├── main.php
│       │   └── minimal.php
│       ├── pages/
│       │   ├── about.php
│       │   ├── contact.php
│       │   ├── hello.php
│       │   ├── home.php
│       │   ├── minimal.php
│       │   └── todos.php
│       └── partials/
│           ├── footer.php
│           └── header.php
├── bin/
│   └── migrate.php
├── config/
│   └── database.php
├── database/
│   └── .gitkeep
├── public/
│   ├── assets/
│   │   └── css/
│   │       └── style.css
│   ├── .htaccess
│   └── index.php
├── tests/
│   ├── core_framework_test.php
│   └── database_jpa_test.php
├── .env.example
├── .gitignore
└── README.md
```

## Running Locally

Start PHP's built-in development server pointing to `public/`:

```powershell
php -S localhost:8000 -t public
```

Then visit:

- `http://localhost:8000/` — Home & auto-discovered route table
- `http://localhost:8000/about` — Framework feature overview
- `http://localhost:8000/hello/Developer` — Dynamic `{name}` path parameter example
- `http://localhost:8000/minimal` — Separate minimal master layout example (`#[Layout('layouts/minimal')]`)
- `http://localhost:8000/contact` — `GET`/`POST` form with request validation
- `http://localhost:8000/api/items` — JSON REST API endpoints (`#[RestController]`)

## Routing (Spring Boot Style)

Controllers placed in `app/Controllers/` are auto-discovered by `Router::discoverControllers()` when marked with `#[Controller]` or class-level `#[RequestMapping]`.

Available attributes in `App\Core\Attributes`:

- `#[Controller(prefix: '')]`
- `#[RestController(prefix: '')]` (JSON responses & automatic `422` validation JSON)
- `#[RequestMapping(path: '', method: ['GET'])]`
- `#[GetMapping(path: '')]`
- `#[PostMapping(path: '')]`
- `#[PutMapping(path: '')]`
- `#[PatchMapping(path: '')]`
- `#[DeleteMapping(path: '')]`
- `#[Layout(name)]` (controller class or method master layout)

Example controller:

```php
<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Attributes\Controller as ControllerAttribute;
use App\Core\Attributes\GetMapping;
use App\Core\Attributes\Layout;
use App\Core\Attributes\PostMapping;
use App\Core\Attributes\RequestMapping;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

#[ControllerAttribute]
#[RequestMapping('/users')]
final class UserController extends Controller
{
    #[GetMapping('/{id}')]
    public function show(int $id, Request $request): Response
    {
        return $this->view('pages/user', [
            'title' => "User {$id}",
            'id' => $id,
        ]);
    }

    #[GetMapping('/login')]
    #[Layout('layouts/minimal')]
    public function login(): Response
    {
        return $this->view('pages/login', [
            'title' => 'Sign In',
        ]);
    }

    #[PostMapping('')]
    public function create(Request $request): Response
    {
        return $this->json(['status' => 'created'], 201);
    }
}
```

Controller actions can return a `Response`, a `string` (auto-wrapped as HTML), or an `array` (auto-encoded as JSON), and can type-hint `Request` or `Router` alongside `{param}` route variables.

## View Engine

Pages render inside `app/Views/layouts/main.php` by default, which renders `partials/header.php` and `partials/footer.php` via `yieldPartial()`. Both slash (`pages/home`) and dot (`pages.home`) template names are supported.

You can assign a separate master layout for any page in three ways (in precedence order):

1. **Controller helper argument**: `$this->view('pages/login', $data, layout: 'layouts/minimal')`
2. **Inside the page template**: `$view->layout('layouts.minimal')` (alias `extends()`), or `$view->withoutLayout()`
3. **Controller/method attribute**: `#[Layout('layouts/minimal')]` on a controller class or action method

Layouts can also extend a parent layout (e.g. `layouts/sidebar.php` calling `$view->extends('layouts/main')`) to build nested master layouts.

### Custom Master Layout & Page Example

`app/Views/layouts/custom.php`:

```php
<?php /** @var \App\Core\View $view */ /** @var string $content */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $view->e($view->yield('title', 'Custom Page')) ?></title>
    <?= $view->stack('styles') ?>
</head>
<body>
    <main><?= $view->yield('content', $content) ?></main>
    <?= $view->stack('scripts') ?>
</body>
</html>
```

`app/Views/pages/example.php`:

```php
<?php
/** @var \App\Core\View $view */
$view->layout('layouts.custom');
$view->section('title', 'Example Page');
?>

<h1>Hello from a custom master layout</h1>

<?php $view->push('scripts'); ?>
<script>console.log('Page script loaded');</script>
<?php $view->endPush(); ?>
```

### View Helpers Reference

Key helpers available via `$view` inside templates:

- **Layout & Partials**: `$view->layout('layouts.custom')`, `$view->extends('layouts.main')`, `$view->withoutLayout()`, `$view->partial('partials.header')`, `$view->partialIf('partials.optional')`, `$view->yieldPartial('header', 'partials.header')`, `$view->each('partials.item', $items, 'item', 'partials.empty')`, `$view->exists('pages.home')`
- **Sections & Stacks**:
  - `$view->section('title', 'Page Title')` or `$view->startSection('head')` ... `$view->endSection()`
  - `$view->yield('head', '')`, `$view->hasSection('sidebar')`
  - `$view->push('scripts')` ... `$view->endPush()`, `$view->stack('scripts')`
- **Shared Data**: `$view->share(['appName' => 'PHP Micro'])`, `$view->shared('appName')`
- **Form Validation Helpers**: `$view->hasError('name')`, `$view->error('name')`, `$view->old('name')`
- **Escaping & HTML Helpers**: `$view->e($value)`, `$view->json($data)`, `$view->classes(['nav-link', 'active' => $isActive])`, `$view->attr(['href' => $url, 'aria-current' => $isActive ? 'page' : null])`

## Request Validation

Validate query, form, or JSON body inputs with `$request->validate($rules)` or `$this->validate($request, $rules)`:

```php
$validated = $this->validate($request, [
    'name' => 'required|string|min:2|max:80',
    'email' => 'nullable|email',
    'priority' => 'int|between:1,5',
    'category' => 'required|in:core,view,routing',
]);
```

Supported rules: `required`, `nullable`, `string`, `int`/`integer`, `numeric`, `bool`/`boolean`, `array`, `email`, `min:n`, `max:n`, `between:min,max`, `in:a,b,c`, and `regex:pattern` (use array rule syntax `['required', 'regex:/^(a|b)$/']` when a regex contains `|`).

- **REST / JSON requests**: Uncaught `ValidationException` automatically returns HTTP `422` JSON (`error`, `message`, `errors`).
- **Web view forms**: Catch `ValidationException` in the controller (as in `ContactController`) to re-render the view with `errors` and `old` input.

## REST API (`#[RestController]`)

Mark API controllers with `#[RestController]` to return JSON automatically from arrays/values and handle JSON `404`, `405`, and `422` responses:

- `GET /api/items` (supports `?category=core|view|routing`)
- `GET /api/items/{id}`
- `POST /api/items` (JSON or form body validated with `Validator`)
- `PUT /api/items/{id}`
- `PATCH /api/items/{id}`
- `DELETE /api/items/{id}`

## Todo List CRUD Demo (`/todos`)

Visit `http://localhost:8000/todos` to test full SQLite-backed CRUD in the browser (`TodoController`, `App\Entities\Todo`, `TodoRepository`, and `app/Views/pages/todos.php`):

- Create, edit, complete/reopen, search, filter by status/priority, and delete todos
- Uses JPA attributes, Laravel-style `QueryBuilder` filtering, and a custom `#[Query]` summary query

## Database & Spring Boot JPA Entities (Multi-DB + Laravel Query Builder)

### Environment & Configuration (`.env` + `config/database.php`)

By default, `.env` configures **SQLite** and automatically creates `database/database.sqlite`:

```dotenv
DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite
DB_FOREIGN_KEYS=true
DB_AUTO_CREATE_SQLITE=true
```

Supported drivers out of the box: `sqlite` (default), `mysql`, `pgsql`, `sqlsrv`, and `oci` (Oracle). All drivers share the same `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET`, and `DB_SCHEMA` environment keys — just switch `DB_CONNECTION` (e.g. `mysql`, `pgsql`, `sqlsrv`, `oci`). You can also configure a secondary named connection (`DB_SECONDARY_CONNECTION=...`) or add any number of named connections in `config/database.php`.

### Defining a JPA Entity

```php
<?php

namespace App\Entities;

use App\Core\Database\Attributes\{Column, CreatedAt, Entity, GeneratedValue, Id, Table, UpdatedAt};
use App\Core\Database\Jpa\GenerationType;

#[Entity]
#[Table(name: 'todos', connection: 'default')] // or bind to 'mysql', 'pgsql', 'oci', 'secondary', etc.
final class Todo
{
    #[Id]
    #[GeneratedValue(GenerationType::AUTO)] // AUTO | IDENTITY | UUID | NONE
    public ?int $id = null;

    #[Column(length: 140, nullable: false)]
    public string $title;

    #[Column(type: 'boolean', nullable: false)]
    public bool $completed = false;

    #[Column(length: 20, nullable: false)]
    public string $priority = 'medium';

    #[CreatedAt]
    public ?\DateTimeImmutable $createdAt = null;

    #[UpdatedAt]
    public ?\DateTimeImmutable $updatedAt = null;
}
```

### Repositories: JPA CRUD + Laravel Query Methods + Custom SQL

```php
<?php

namespace App\Repositories;

use App\Core\Database\Attributes\Query;
use App\Core\Database\Repository;
use App\Entities\Todo;

final class TodoRepository extends Repository
{
    protected static string $entity = Todo::class;

    #[Query(
        'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END), 0) AS completed FROM todos',
        hydrate: false
    )]
    public function summarizeCounts(): array
    {
        return $this->executeAttributeQuery(__FUNCTION__);
    }
}
```

Inject `TodoRepository` directly into any controller method:

```php
// 1. JPA CRUD & Spring Data derived queries
$todos->createTable();
$todos->save($todo);
$todo = $todos->findById(1);
$highPriority = $todos->findByPriorityAndCompletedOrderByIdDesc('high', false);

// 2. Laravel-style fluent query builder
$page = $todos->where('completed', false)
    ->whereIn('priority', ['high', 'medium'])
    ->orderByDesc('id')
    ->paginate(15, 1);

// 3. Custom SQL & multi-database switching
$rows = $todos->rawSelect('SELECT priority, COUNT(*) AS total FROM todos GROUP BY priority');
$secondaryTodos = $todos->onConnection('secondary')->where('completed', false)->get();
```

### Using a Secondary Database

1. **Configure it in `.env`** (or add any named connection in `config/database.php`):

```dotenv
# Primary DB (default)
DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite

# Secondary DB ("secondary")
DB_SECONDARY_CONNECTION=mysql   # sqlite | mysql | pgsql | sqlsrv | oci
DB_SECONDARY_HOST=127.0.0.1
DB_SECONDARY_PORT=3306
DB_SECONDARY_DATABASE=analytics
DB_SECONDARY_USERNAME=root
DB_SECONDARY_PASSWORD=
```

2. **Use the secondary DB in any of 3 ways**:

```php
// Option A: Bind an Entity permanently to 'secondary'
#[Entity]
#[Table(name: 'audit_logs', connection: 'secondary')]
final class AuditLog { /* ... */ }

// Option B: Switch any Repository at runtime via onConnection('secondary')
$todos->onConnection('secondary')->createTable();
$todos->onConnection('secondary')->save($todo);
$items = $todos->onConnection('secondary')->where('completed', false)->get();

// Option C: Query the secondary DB directly via DB facade
$rows = DB::connection('secondary')->select('SELECT * FROM audit_logs');
$rows = DB::table('audit_logs', 'secondary')->where('level', 'error')->get();
```

### Running Schema Sync & Tests

```powershell
# Sync all #[Entity] classes in app/Entities/ to their configured databases
php bin/migrate.php

# Run test suites
php tests/core_framework_test.php
php tests/database_jpa_test.php
```
