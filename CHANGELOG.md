# Changelog

## [Unreleased](https://codefloe.com/celema/router/compare/0.7.0...HEAD)

No notable changes since the last release.

## [0.7.0](https://codefloe.com/celema/router/src/tag/0.7.0) (2026-10-17)

### Breaking

- The internal `Group::make()` and `Group::register()` are replaced by an internal static `Group::register()` that runs the group callback and registers its routes in one step, so a group exists only inside its callback. Define groups with `group()` on a router, a group, or another `RouteAdder`.
- The internal `setBeforeHandlers()`, `setAfterHandlers()`, and `replaceMiddleware()` exist only on `Route`; `Dispatcher` and `Group` no longer have them. `mergeBeforeHandlers()` and `mergeAfterHandlers()` are protected.
- The `AddsBeforeAfter` and `AddsMiddleware` traits are internal.

### Added

- `getMiddleware()`, `beforeHandlers()`, and `afterHandlers()` of `Route` and `Dispatcher` are public. They return the middleware and handlers added to the route, including those of its groups, or to the dispatcher.

## [0.6.0](https://codefloe.com/celema/router/src/tag/0.6.0) (2026-10-15)

### Changed

- Require `celema/wire` 0.9.

### Fixed

- A route named `"0"` is registered under its name, so `Router::url('0')` finds it and a second route with that name is rejected as a duplicate. Before, the name was ignored.

## [0.5.1](https://codefloe.com/celema/router/src/tag/0.5.1) (2026-10-06)

### Fixed

- Exceptions thrown while a view's dependencies are constructed bubble unchanged, as documented. Before, a dependency throwing the router's own `RuntimeException` was wrapped as "View parameters cannot be resolved", or swallowed when the parameter had a default value.
- HEAD requests match GET routes, as RFC 9110 requires every general-purpose server to support HEAD wherever it supports GET. Before, a HEAD request to a GET route got a 405 response. A HEAD route for the same path still takes precedence, and `MethodNotAllowedException::allowedMethods()` lists HEAD wherever GET is allowed.

## [0.5.0](https://codefloe.com/celema/router/src/tag/0.5.0) (2026-10-02)

### Changed

- Require `celema/wire` 0.8. View and controller constructor arguments with a registered id are resolved with `Creator::resolve()`, so the container's lifetime applies. Before, a class-string entry of a `celema/container` instance was constructed anew on every dispatch, even when it was registered as shared or scoped.

## [0.4.0](https://codefloe.com/celema/router/src/tag/0.4.0) (2026-07-18)

### Changed

- Renamed the Composer package to `celema/router` and moved PHP classes from `Celemas\Router` to `Celema\Router`.
- Updated the autowiring integration to `celema/wire:^0.7` and the `Celema\Wire` namespace.

### Removed

- Removed the previous Composer package name and PHP namespaces; consumers must update their dependency and imports.

## [0.3.0](https://codefloe.com/celema/router/src/tag/0.3.0) (2026-06-09)

### Breaking

- Renamed the Composer package from `duon/router` to `celemas/router` and the public PHP namespace from `Duon\Router` to `Celemas\Router`.

## [0.2.0](https://codefloe.com/celema/router/src/tag/0.2.0) (2026-05-02)

### Breaking

- `Router::match()` now returns `RouteMatch` instead of mutating and returning the matched `Route`.
- `Route::match()` now returns matched route params and replaces `Route::matchPath()`.
- `Dispatcher::dispatch()` and `View` now consume `RouteMatch` so route params are request-local.
- `MethodNotAllowedException` no longer extends `NotFoundException`.
- Named route URLs are generated with `Router::url()` and now include the router global prefix, optional host, query params, and strict path param validation.
- Static asset URLs are generated with `Router::asset()`.
- `Router::routes()` was removed; register routes directly on `Router` or use `Router::group()` for scoped callbacks.
- The methodless route helper is now `any()`; the old `route()` helper was removed.
- `Route::method()` was removed; use verb helpers or `map()` to choose request methods before registration.
- Removed the router-specific controller action string resolver; use callable controller arrays or controller groups.
- `Endpoint` and the `endpoint()` route-adder helper were removed.
- `Router::addGroup()` and `Group::addGroup()` were removed; use `Router::group()` or nested `$group->group()` callbacks instead.
- `Router::group()` and nested `$group->group()` now return `void`; define all group configuration inside the callback.
- `Group` instances can only be modified while their own callback is running.
- Manual `Group` construction was removed. Group lifecycle methods are internal.

### Added

- `RoutingHandler` provides a PSR-15 request handler that matches and dispatches a request in one call.
- `Router::group()` registers callback groups without manually constructing `Group` objects.
- Route adders now expose `any()` for methodless routes.
- Route adders now expose `map()` for routes with an explicit method list.

### Changed

- `MethodNotAllowedException` now exposes `allowedMethods()`.
- Aligned view argument resolution with the latest `celemas/wire` behavior.
- `View` now bubbles exceptions thrown while constructing autowired dependencies instead of always wrapping them in `Celemas\Router\Exception\RuntimeException`.
- Default parameter values are still used when argument resolution itself fails.
- Group middleware, `Before` handlers, `After` handlers, and controller settings are collected while the group callback runs and then applied to all group routes.
- Invalid route action errors now distinguish missing controllers, missing methods, unsupported bare method strings, and non-callable controller methods.

## [0.1.0](https://codefloe.com/celema/router/src/tag/0.1.0) (2026-01-31)

Initial release.

### Added

- PSR-7/PSR-15 compatible router and dispatcher
- Route definition with parameters and constraints
- Middleware support and route grouping
