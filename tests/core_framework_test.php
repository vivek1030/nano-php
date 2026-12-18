<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Autoloader;
use App\Core\Config\Env;
use App\Core\Request;
use App\Core\Security\Csrf;
use App\Core\Security\CsrfException;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View;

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
// 1. Validator Tests
// -----------------------------------------------------------------------------
$validData = Validator::validate([
    'name' => 'Alice',
    'email' => '',
    'age' => '25',
    'score' => '9.5',
    'active' => 'true',
    'tags' => ['php', 'jpa'],
    'role' => 'admin',
    'code' => 'AB-12',
], [
    'name' => 'required|string|min:2|max:50',
    'email' => 'nullable|email',
    'age' => 'required|int|between:18,99',
    'score' => 'required|numeric|min:0|max:10',
    'active' => 'required|bool',
    'tags' => 'required|array|min:1|max:5',
    'role' => 'required|in:admin,user',
    'code' => ['required', 'regex:/^[A-Z]{2}-\d{2}$/'],
]);

assertSameValue('Alice', $validData['name'], 'Validator returns validated string');
assertSameValue('25', $validData['age'], 'Validator passes int|between');
assertSameValue(['php', 'jpa'], $validData['tags'], 'Validator passes array|min|max');

$threwValidation = false;
try {
    Validator::validate(
        ['name' => 'A', 'email' => 'not-an-email', 'age' => '12'],
        ['name' => 'required|min:3', 'email' => 'required|email', 'age' => 'int|between:18,99'],
        ['name.min' => 'Too short!']
    );
} catch (ValidationException $e) {
    $threwValidation = true;
    $errs = $e->errors();
    assertSameValue('Too short!', $errs['name'][0] ?? null, 'Validator uses custom field.rule message');
    assertTrue(isset($errs['email'][0]), 'Validator catches invalid email');
    assertTrue(isset($errs['age'][0]), 'Validator catches out-of-range int');
}
assertTrue($threwValidation, 'Validator throws ValidationException on errors');

// -----------------------------------------------------------------------------
// 2. View Engine Tests
// -----------------------------------------------------------------------------
$view = new View($baseDir . '/app/Views');
$view->share(['appName' => 'TestApp', 'year' => '2026']);

assertSameValue('&lt;script&gt;x&lt;/script&gt;', $view->e('<script>x</script>'), 'View::e escapes HTML');
assertSameValue('nav-link active', $view->classes(['nav-link', 'active' => true, 'disabled' => false]), 'View::classes handles conditional classes');
assertSameValue('href="/todos" disabled', $view->attr(['href' => '/todos', 'disabled' => true, 'hidden' => false]), 'View::attr builds HTML attributes');

$renderedHello = $view->render('pages/hello', ['title' => 'Hi', 'name' => '<b>Dev</b>', 'currentPath' => '/hello/Dev']);
assertTrue(str_contains($renderedHello, '&lt;b&gt;Dev&lt;/b&gt;'), 'View escapes template variables');
assertTrue(str_contains($renderedHello, '<header class="site-header">'), 'View renders default main layout & header partial');

$renderedMinimal = $view->render('pages/minimal', ['title' => 'Min'], 'layouts/minimal');
assertTrue(str_contains($renderedMinimal, 'class="minimal-body"'), 'View supports layout override');
assertTrue(!str_contains($renderedMinimal, 'site-header'), 'Minimal layout omits site-header');

$traversalBlocked = false;
try {
    $view->render('../Core/Application');
} catch (InvalidArgumentException) {
    $traversalBlocked = true;
}
assertTrue($traversalBlocked, 'View blocks path traversal');

// -----------------------------------------------------------------------------
// 3. CSRF Tests
// -----------------------------------------------------------------------------
Csrf::reset();
$token = Csrf::token();
assertSameValue(64, strlen($token), 'Csrf::token generates 64-char hex token');
Csrf::verify(new Request('POST', '/contact', [], ['_token' => $token]));
assertTrue(true, 'Csrf::verify accepts matching _token');
Csrf::verify(new Request('POST', '/contact', [], [], [], ['X-CSRF-TOKEN' => $token]));
assertTrue(true, 'Csrf::verify accepts matching X-CSRF-TOKEN header');

$csrfRejected = false;
try {
    Csrf::verify(new Request('POST', '/contact', [], ['_token' => 'wrong']));
} catch (CsrfException) {
    $csrfRejected = true;
}
assertTrue($csrfRejected, 'Csrf::verify throws CsrfException on mismatch');

// -----------------------------------------------------------------------------
// 4. Router & Controllers End-to-End Tests (Web, Contact, REST API, 404, 405)
// -----------------------------------------------------------------------------
Env::reset();
$app = new Application($baseDir);

$homeResp = $app->handle(new Request('GET', '/'));
assertSameValue(200, $homeResp->status(), 'GET / returns 200');
assertTrue(str_contains($homeResp->content(), '/todos'), 'Home route table lists /todos');

$aboutResp = $app->handle(new Request('GET', '/about'));
assertSameValue(200, $aboutResp->status(), 'GET /about returns 200');

$helloResp = $app->handle(new Request('GET', '/hello/Vivek'));
assertSameValue(200, $helloResp->status(), 'GET /hello/Vivek returns 200');
assertTrue(str_contains($helloResp->content(), 'Vivek'), 'Dynamic route param binds to view');

$contactGet = $app->handle(new Request('GET', '/contact'));
assertSameValue(200, $contactGet->status(), 'GET /contact returns 200');
assertTrue(str_contains($contactGet->content(), 'name="_token"'), 'Contact form includes CSRF hidden input');

$contactInvalid = $app->handle(new Request('POST', '/contact', [], ['_token' => Csrf::token(), 'name' => 'A', 'message' => 'hi']));
assertSameValue(422, $contactInvalid->status(), 'POST /contact validation failure returns 422');

$contactOk = $app->handle(new Request('POST', '/contact', [], ['_token' => Csrf::token(), 'name' => 'Vivek', 'email' => 'v@example.com', 'message' => 'Hello nano-php!']));
assertSameValue(200, $contactOk->status(), 'POST /contact valid submission returns 200');
assertTrue(str_contains($contactOk->content(), 'Hello nano-php!'), 'Contact confirmation displays message');

// REST API /api/items
$itemsResp = $app->handle(new Request('GET', '/api/items', ['category' => 'routing']));
$itemsJson = json_decode($itemsResp->content(), true);
assertSameValue(200, $itemsResp->status(), 'GET /api/items returns 200');
assertSameValue(1, $itemsJson['count'], 'GET /api/items filters by category');

$itemCreate = $app->handle(new Request(
    'POST',
    '/api/items',
    [],
    [],
    [],
    ['Content-Type' => 'application/json'],
    ['name' => 'New Item', 'category' => 'core', 'priority' => 2]
));
assertSameValue(201, $itemCreate->status(), 'POST /api/items returns 201');

$item422 = $app->handle(new Request('POST', '/api/items', [], [], [], ['Content-Type' => 'application/json'], ['name' => 'x']));
assertSameValue(422, $item422->status(), 'POST /api/items invalid body returns 422 JSON');

// 404 & 405 handling
$notFoundHtml = $app->handle(new Request('GET', '/does-not-exist'));
assertSameValue(404, $notFoundHtml->status(), 'Unknown web route returns 404');

$notFoundJson = $app->handle(new Request('GET', '/api/unknown', [], [], [], ['Accept' => 'application/json']));
assertSameValue(404, $notFoundJson->status(), 'Unknown API route returns 404 JSON');

$methodNotAllowed = $app->handle(new Request('DELETE', '/contact'));
assertSameValue(405, $methodNotAllowed->status(), 'Unsupported HTTP method returns 405');
assertTrue(isset($methodNotAllowed->headers()['Allow']), '405 response includes Allow header');

echo "Core tests finished: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
