---
title: Introduction
---

# Celema Router

Celema Router is a PSR-7/PSR-15 router and view dispatcher. Define routes on `Router`, run requests through `RoutingHandler`, and use named routes for strict URL generation.

## Installation

Install the package with Composer:

```bash
composer require celema/router
```

Celema Router targets PHP 8.5 and works with PSR-7 requests/responses, PSR-11 containers, PSR-15 middleware, and PSR-15 request handlers. You provide your preferred PSR-7/PSR-17 implementation.

## Quickstart

Using a PSR-7 request and PSR-17 response factory:

```php
use Celema\Router\Dispatcher;
use Celema\Router\Router;
use Celema\Router\RoutingHandler;

$router = new Router();
$router->get('/health', function () use ($responseFactory) {
    return $responseFactory->createResponse(204);
}, 'health');

$handler = new RoutingHandler($router, new Dispatcher());
$response = $handler->handle($request);
```

`RoutingHandler` implements `Psr\Http\Server\RequestHandlerInterface`. It matches the request and dispatches the matched route in one call.

## Routes

Define routes with HTTP method helpers. Use `map()` when a route accepts a specific set of methods, and use `any()` when a route intentionally accepts every request method.

```php
$router->get('/health', [HealthController::class, 'show'], 'health');
$router->post('/albums', [AlbumController::class, 'create'], 'albums.create');
$router->map(['GET', 'POST'], '/login', [AuthController::class, 'login'], 'login');
$router->any('/webhook', $webhook, 'webhook');
```

`map()` requires at least one method. Method names are normalized to uppercase.

GET routes also answer HEAD requests, as HTTP requires: HEAD is GET without a response body. A HEAD route for the same path takes precedence, for example to answer without rendering the body. Removing the body is up to the emitter.

Available helpers are:

- `any()`
- `map()`
- `get()`
- `post()`
- `put()`
- `patch()`
- `delete()`
- `head()`
- `options()`

Use `addRoute()` when you need to construct a `Route` directly:

```php
use Celema\Router\Route;

$route = Route::get('/albums', [AlbumController::class, 'index'], 'albums.index');
$router->addRoute($route);

$login = Route::map(['GET', 'POST'], '/login', [AuthController::class, 'login'], 'login');
$router->addRoute($login);
```

### Route patterns

Route patterns are matched against the request path:

```php
$router->get('/albums/{id}', [AlbumController::class, 'show'], 'albums.show');
$router->get('/albums/{id:\d+}', [AlbumController::class, 'show'], 'albums.show');
$router->get('/media/...slug', [MediaController::class, 'show'], 'media.show');
```

Supported tokens:

- `{name}` matches one path segment.
- `{id:\d+}` matches one path segment and validates it with the regex constraint.
- `...slug` captures the rest of the path, including slashes.

Parameter names must be unique within a route pattern.

### Actions

Preferred route actions are callables and controller method arrays:

```php
$router->get('/status', fn() => $response);
$router->get('/albums', [AlbumController::class, 'index']);
```

Invokable class strings are also supported. Inside a controller group, route actions can be bare method names.

### Names

Pass a route name as the third argument when you want URL generation:

```php
$router->get('/albums/{id:\d+}', [AlbumController::class, 'show'], 'albums.show');

$url = $router->url('albums.show', ['id' => 13]);
// /albums/13
```

Route names must be unique.

## Groups

Groups compose route prefixes, name prefixes, middleware, `Before` handlers, `After` handlers, and controller classes. Configure groups only inside the group callback. `Router::group()` and nested `$group->group()` return `void`; the group is finalized after the callback completes.

Group settings are collected while the callback runs and then applied to all routes in that group, even when the settings are declared after route lines.

```php
use Celema\Router\Group;

$router->group('/albums', function (Group $albums) use ($auth): void {
    $albums->get('', 'index', 'albums.index');
    $albums->get('/{id:\d+}', 'show', 'albums.show');
    $albums->post('', 'create', 'albums.create');

    $albums->middleware($auth);
    $albums->controller(AlbumController::class);
});
```

The example above registers these names and paths:

- `albums.index` at `/albums`
- `albums.show` at `/albums/{id:\d+}`
- `albums.create` at `/albums`

Nested groups append path and name prefixes:

```php
$router->group('/api', function (Group $api): void {
    $api->group('/v1', function (Group $v1): void {
        $v1->get('/health', [HealthController::class, 'show'], 'health');
    }, 'v1.');
}, 'api.');

$router->url('api.v1.health');
// /api/v1/health
```

A group instance can only be modified while its own callback is running. This keeps route registration order and finalization predictable.

## Matching and dispatching

Use `RoutingHandler` for normal request handling:

```php
$handler = new RoutingHandler($router, new Dispatcher(), $container);
$response = $handler->handle($request);
```

The container is optional. When provided, it is used while constructing controllers, autowiring view arguments, and resolving `#[Call]` hooks on attributes.

`RoutingHandler` lets `NotFoundException` and `MethodNotAllowedException` bubble by default so your application can render 404 and 405 responses. `MethodNotAllowedException::allowedMethods()` returns the allowed method list, including HEAD wherever GET is allowed.

Use the low-level match and dispatch APIs when you need to inspect the route before execution:

```php
$match = $router->match($request);

$route = $match->route();
$params = $match->params();
$method = $match->method();

$response = (new Dispatcher())->dispatch($request, $match, $container);
```

`Router::match()` returns a `RouteMatch`. It does not mutate the matched route, so route parameters stay request-local.

### Long-running processes

A router, its routes, and its dispatcher can serve many requests, for example in a worker that keeps the application in memory. Pass the container of the current request scope to `RoutingHandler` or `Dispatcher::dispatch()` so view arguments resolve in that scope.

Objects attached to the router live as long as the router: middleware instances, `Before` and `After` handler instances, invokable objects used as views, prebuilt controller objects, and objects retained by closures. They must not keep state of a single request; take request data from the request passed to them. Controllers registered by class name and attribute handlers are created per dispatch.

## Middleware, before handlers, and after handlers

Add PSR-15 middleware to the dispatcher, a group, or a route:

```php
$dispatcher = new Dispatcher();
$dispatcher->middleware($sessionMiddleware);

$router->group('/admin', function (Group $admin) use ($authMiddleware): void {
    $admin->middleware($authMiddleware);
    $admin->get('', [AdminController::class, 'index']);
});

$router->get('/reports', [ReportController::class, 'index'])
    ->middleware($auditMiddleware);
```

Use `Before` handlers for final request changes before the view runs:

```php
use Celema\Router\Before;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AddRequestId implements Before
{
    public function handle(Request $request): Request
    {
        return $request->withAttribute('requestId', bin2hex(random_bytes(8)));
    }

    public function replace(Before $handler): bool
    {
        return $handler instanceof self;
    }
}
```

Use `After` handlers to render arbitrary view data or modify a response:

```php
use Celema\Router\After;
use Psr\Http\Message\ResponseInterface as Response;

final class JsonRenderer implements After
{
    public function handle(mixed $data): Response
    {
        $response = $this->responseFactory->createResponse();
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }

    public function replace(After $handler): bool
    {
        return $handler instanceof self;
    }
}
```

Handlers are merged by calling `replace()` on existing handlers. Return `true` to replace a previous handler of the same kind; return `false` to append.

You can also attach handlers as PHP attributes to route callables or controller methods. The instantiated attribute object must implement one of the supported handler interfaces: PSR-15 middleware, `Before`, or `After`.

```php
#[AuditMiddleware]
#[JsonRenderer]
function albumData(int $id): array
{
    return ['id' => $id];
}
```

In this example, `AuditMiddleware` must implement `Psr\Http\Server\MiddlewareInterface`, and `JsonRenderer` must implement `After`. Attribute handlers are resolved when the view runs. Middleware attributes run after route middleware; `Before` and `After` attributes are merged with dispatcher and route handlers.

Middleware and handlers run in this order:

1. Dispatcher middleware
2. Route middleware
3. View middleware attributes
4. `Before` handlers immediately before the view
5. View execution
6. `After` handlers for rendering or response changes

### Inspecting middleware and handlers

`getMiddleware()`, `beforeHandlers()`, and `afterHandlers()` return what was added to a route or a dispatcher. A route defined in a group also lists the group's middleware and handlers. Attribute handlers are resolved when the view runs and are not included.

```php
$route = $router->match($request)->route();

$route->getMiddleware();
$route->beforeHandlers();
$route->afterHandlers();
```

## View arguments and return values

Route parameters are passed to view arguments by name:

```php
$router->get('/albums/{id:\d+}', function (int $id) use ($responseFactory) {
    $response = $responseFactory->createResponse();
    $response->getBody()->write((string) $id);

    return $response;
});
```

Views can type-hint the PSR-7 request or the matched route:

```php
use Celema\Router\Route;
use Psr\Http\Message\ServerRequestInterface as Request;

$router->get('/debug', function (Request $request, Route $route) use ($responseFactory) {
    return $responseFactory->createResponse(204);
});
```

Other class or interface typed arguments of views and controller constructors are resolved through `celema/wire`: an id registered in the container comes from the container, so its lifetime applies (for example one instance per request scope); other classes are created per dispatch. If a parameter has a default value, the default is used when that argument cannot be resolved.

Controllers registered by class name are constructed anew for every dispatch. Prebuilt controller objects, such as `[$controller, 'method']`, and objects retained by bound method closures are reused across dispatches.

A view must return a PSR-7 response or a `ResponseWrapper`. If a view returns arbitrary data, add an `After` handler that converts that data to a response.

## URL generation

Use `Router::url()` for named routes. It applies the router prefix, appends query params, and validates path params before returning a URL.

```php
$router = new Router('/cms');
$router->get('/albums/{id:\d+}', $view, 'albums.show');

$router->url('albums.show', ['id' => 13]);
// /cms/albums/13

$router->url('albums.show', ['id' => 13], query: ['tab' => 'tracks']);
// /cms/albums/13?tab=tracks

$router->url('albums.show', ['id' => 13], host: 'https://celema.dev');
// https://celema.dev/cms/albums/13
```

Strict URL generation throws `InvalidArgumentException` when:

- a path parameter is missing
- `params` contains an unknown route parameter
- a path parameter is not scalar or `Stringable`
- a path parameter does not match its route constraint
- a remainder parameter would create an absolute or parent-relative path
- a query parameter is not scalar or a list of scalars

Put non-path values in `query` instead of `params`:

```php
$router->get('/albums', [AlbumController::class, 'index'], 'albums.index');

$router->url('albums.index', query: ['page' => 2, 'tag' => ['death', 'thrash']]);
// /albums?page=2&tag%5B0%5D=death&tag%5B1%5D=thrash
```

`null` query values are skipped.

## Static assets

Static assets use `Router::asset()` so asset paths stay separate from named routes.

```php
$router->addStatic('/assets', __DIR__ . '/public/assets', 'assets');

$router->asset('assets', 'app.css');
// /assets/app.css

$router->asset('assets', 'app.css', bust: true);
// /assets/app.css?v=...

$router->asset('assets', 'app.css', host: 'https://cdn.celema.dev');
// https://cdn.celema.dev/assets/app.css
```

`asset()` rejects null bytes and `..` path segments so generated asset paths stay inside the static root. Cache busting adds a `v` query parameter based on the file modification time when the target file exists inside the static directory.

## Public API

Use these classes and interfaces in application code:

- `Router`
- `Route`
- `RouteMatch`
- `Group`
- `Dispatcher`
- `RoutingHandler`
- `Before`
- `After`
- route exceptions such as `NotFoundException`, `MethodNotAllowedException`, `InvalidArgumentException`, and `RuntimeException`

Most applications only need `Router`, `Group`, `Dispatcher`, and `RoutingHandler`. Classes, traits, and methods marked `@internal` are implementation details and may change without notice.
