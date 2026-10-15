<?php

declare(strict_types=1);

namespace Celema\Router\Tests;

use Celema\Router\Exception\InvalidArgumentException;
use Celema\Router\Exception\MethodNotAllowedException;
use Celema\Router\Exception\NotFoundException;
use Celema\Router\Exception\RuntimeException;
use Celema\Router\Exception\ValueError;
use Celema\Router\Group;
use Celema\Router\Route;
use Celema\Router\RouteMatch;
use Celema\Router\Router;
use Celema\Router\Tests\Fixtures\TestController;
use PHPUnit\Framework\Attributes\TestDox;

class RouterTest extends TestCase
{
	public function testMatching(): void
	{
		$router = new Router();
		$index = new Route('/', static fn() => null, 'index');
		$router->addRoute($index);
		$albums = new Route('/albums', static fn() => null);
		$router->addRoute($albums);
		$router->group('/albums', static function (Group $group): void {
			$ctrl = TestController::class;
			$group->get('/{name}', [$ctrl, 'textView']);
		});

		$match = $router->match($this->request('GET', ''));
		$this->assertInstanceOf(RouteMatch::class, $match);
		$this->assertSame('index', $match->route()->name());

		$this->assertSame($index, $router->match($this->request('GET', ''))->route());
		$this->assertSame($albums, $router->match($this->request('GET', '/albums'))->route());
		$this->assertSame($albums, $router->match($this->request('GET', '/albums?q=Symbolic'))->route());
		$this->assertSame('', $router->match($this->request('GET', '/albums/name'))->route()->name());
	}

	public function testPrefixMatching(): void
	{
		$router = new Router('/prefix');
		$index = new Route('/', static fn() => null, 'index');
		$router->addRoute($index);
		$albums = new Route('/albums', static fn() => null);
		$router->addRoute($albums);
		$router->group('/albums', static function (Group $group): void {
			$ctrl = TestController::class;
			$group->get('/{name}', [$ctrl, 'textView']);
		});

		$this->assertSame('index', $router->match($this->request('GET', '/prefix'))->route()->name());

		$this->assertSame($index, $router->match($this->request('GET', '/prefix'))->route());
		$this->assertSame($albums, $router->match($this->request('GET', '/prefix/albums'))->route());
		$this->assertSame(
			$albums,
			$router->match($this->request('GET', '/prefix/albums?q=Symbolic'))->route(),
		);
		$this->assertSame(
			'',
			$router->match($this->request('GET', '/prefix/albums/name'))->route()->name(),
		);
	}

	public function testPrefixCleanUp(): void
	{
		$router = new Router('prefix');
		$index = new Route('/test', static fn() => null, 'test');
		$router->addRoute($index);

		$this->assertSame('test', $router->match($this->request('GET', '/prefix/test'))->route()->name());
	}

	public function testEmptyPrefixCleanUp(): void
	{
		$router = new Router('/');
		$router->get('/albums', static fn() => null, 'albums');

		$this->assertSame('albums', $router->match($this->request('GET', '/albums'))->route()->name());
		$this->assertSame('/albums', $router->url('albums'));
	}

	public function testThrowingNotFoundException(): void
	{
		$this->throws(NotFoundException::class);

		$router = new Router();
		$router->match($this->request('GET', '/does-not-exist'))->route();
	}

	public function testSimpleMatchingUrlEncoded(): void
	{
		$router = new Router();
		$route = new Route('/album name/...slug', static fn() => null, 'encoded');
		$router->addRoute($route);

		$match = $router->match(
			$this->request('GET', '/album%20name/scream%20bloody%20gore'),
		);

		$this->assertSame('encoded', $match->route()->name());
		$this->assertSame(['slug' => 'scream bloody gore'], $match->params());
	}

	public function testMatchingWithHelpers(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$index = $router->get('/', static fn() => null, 'index');
		$albums = $router->post('/albums', static fn() => null);
		$any = $router->any('/any', static fn() => null, 'any');

		$this->assertSame('index', $router->match($this->request('GET', ''))->route()->name());
		$this->assertSame('', $router->match($this->request('POST', '/albums'))->route()->name());
		$this->assertSame('any', $router->match($this->request('PATCH', '/any'))->route()->name());
		$this->assertSame($index, $router->match($this->request('GET', ''))->route());
		$this->assertSame($albums, $router->match($this->request('POST', '/albums'))->route());
		$this->assertSame($any, $router->match($this->request('DELETE', '/any'))->route());

		$router->match($this->request('GET', '/albums'))->route();
	}

	public function testMapHelperMatching(): void
	{
		$router = new Router();
		$route = $router->map(['get', 'POST'], '/login', static fn() => null, 'login');

		$this->assertSame(['GET', 'POST'], $route->methods());
		$this->assertSame(
			['GET', 'POST'],
			Route::map(['read' => 'get', 'write' => 'post'], '/', static fn() => null)->methods(),
		);
		$this->assertSame($route, $router->match($this->request('GET', '/login'))->route());
		$this->assertSame($route, $router->match($this->request('POST', '/login'))->route());
		$this->assertSame('/login', $router->url('login'));

		try {
			$router->match($this->request('PUT', '/login'));
			$this->fail('Expected method not allowed exception.');
		} catch (MethodNotAllowedException $e) {
			$this->assertSame(['GET', 'HEAD', 'POST'], $e->allowedMethods());
		}
	}

	public function testMapHelperRejectsEmptyMethods(): void
	{
		$this->throws(ValueError::class, 'Route method list cannot be empty.');

		$router = new Router();
		$router->map([], '/login', static fn() => null);
	}

	public function testRepeatedMatchesKeepSeparateParams(): void
	{
		$router = new Router();
		$router->get('/albums/{name}', static fn() => null, 'album');

		$first = $router->match($this->request('GET', '/albums/symbolic'));
		$second = $router->match($this->request('GET', '/albums/leprosy'));

		$this->assertSame(['name' => 'symbolic'], $first->params());
		$this->assertSame(['name' => 'leprosy'], $second->params());
		$this->assertSame($first->route(), $second->route());
	}

	public function testGenerateRouteUrl(): void
	{
		$router = new Router();
		$albums = new Route('albums/{from}/{to}', static fn() => null, 'albums');
		$router->addRoute($albums);

		$this->assertSame('/albums/1990/1995', $router->url('albums', [
			'from' => 1990,
			'to' => 1995,
		]));
		$this->assertSame('/albums/1988/1991', $router->url('albums', [
			'from' => 1988,
			'to' => 1991,
		]));
	}

	public function testGenerateRootUrlWithoutPrefix(): void
	{
		$router = new Router();
		$router->get('/', static fn() => null, 'home');

		$this->assertSame('/', $router->url('home'));
	}

	public function testGenerateRouteUrlSkipsNullQueryValuesAnywhere(): void
	{
		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');

		$this->assertSame('/albums?page=2', $router->url('albums', query: ['empty' => null, 'page' => 2]));
	}

	public function testGenerateRouteUrlWithStringableInQueryList(): void
	{
		$value = new class() {
			public function __toString(): string
			{
				return 'death metal';
			}
		};
		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');

		$this->assertSame(
			'/albums?tag%5B0%5D=death%20metal&page=2',
			$router->url('albums', query: ['tag' => [$value], 'page' => 2]),
		);
	}

	public function testGenerateRouteUrlRejectsObjectInQueryList(): void
	{
		$this->throws(
			InvalidArgumentException::class,
			'Query parameter must be scalar or a list of scalars: tag',
		);

		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');
		$router->url('albums', query: ['tag' => [new \stdClass()]]);
	}

	public function testGenerateRouteUrlWithPrefixHostAndQuery(): void
	{
		$router = new Router('/cms/');
		$router->get('/albums/{id:\d+}', static fn() => null, 'albums.show');

		$this->assertSame(
			'https://celema.dev/cms/albums/13?page=2&sort=death%20metal',
			$router->url(
				'albums.show',
				['id' => 13],
				query: ['page' => 2, 'sort' => 'death metal', 'empty' => null],
				host: 'https://celema.dev/',
			),
		);
	}

	public function testGenerateRouteUrlWithQueryList(): void
	{
		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');

		$this->assertSame(
			'/albums?tag%5B0%5D=death&tag%5B1%5D=thrash',
			$router->url('albums', query: ['tag' => ['death', 'thrash']]),
		);
	}

	public function testGenerateRouteUrlWithStringableQuery(): void
	{
		$value = new class() {
			public function __toString(): string
			{
				return 'death metal';
			}
		};
		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');

		$this->assertSame('/albums?sort=death%20metal', $router->url('albums', query: [
			'sort' => $value,
		]));
	}

	public function testGenerateRouteUrlRejectsNestedQuery(): void
	{
		$this->throws(
			InvalidArgumentException::class,
			'Query parameter must be scalar or a list of scalars: filters',
		);

		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');
		$router->url('albums', query: ['filters' => ['genre' => 'death']]);
	}

	public function testGenerateRouteUrlRejectsObjectQuery(): void
	{
		$this->throws(
			InvalidArgumentException::class,
			'Query parameter must be scalar or a list of scalars: sort',
		);

		$router = new Router();
		$router->get('/albums', static fn() => null, 'albums');
		$router->url('albums', query: ['sort' => new \stdClass()]);
	}

	public function testFailToGenerateRouteUrl(): void
	{
		$this->throws(RuntimeException::class, 'Route not found: fantasy');

		$router = new Router();
		$router->url('fantasy');
	}

	#[TestDox('GET matching')]
	public function testGETMatching(): void
	{
		$router = new Router();
		$route = Route::get('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['GET'], $route->methods());
		$this->assertSame($route, $router->match($this->request('GET', '/'))->route());
	}

	#[TestDox('HEAD matching')]
	public function testHEADMatching(): void
	{
		$router = new Router();
		$route = Route::head('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['HEAD'], $route->methods());
		$this->assertSame($route, $router->match($this->request('HEAD', '/'))->route());
	}

	#[TestDox('HEAD requests match GET routes')]
	public function testHeadRequestsMatchGetRoutes(): void
	{
		$router = new Router();
		$route = $router->get('/albums/{id}', static fn() => null);

		$match = $router->match($this->request('HEAD', '/albums/13'));

		$this->assertSame($route, $match->route());
		$this->assertSame(['id' => '13'], $match->params());
		$this->assertSame('HEAD', $match->method());
	}

	#[TestDox('HEAD routes take precedence over GET routes')]
	public function testHeadRoutesTakePrecedenceOverGetRoutes(): void
	{
		$router = new Router();
		$router->get('/', static fn() => null);
		$head = $router->head('/', static fn() => null);

		$this->assertSame($head, $router->match($this->request('HEAD', '/'))->route());
	}

	#[TestDox('HEAD requests match the route GET requests match')]
	public function testHeadRequestsMatchTheRouteGetRequestsMatch(): void
	{
		$router = new Router();
		$router->any('/page', static fn() => null);
		$router->get('/page', static fn() => null);

		$this->assertSame(
			$router->match($this->request('GET', '/page'))->route(),
			$router->match($this->request('HEAD', '/page'))->route(),
		);
	}

	#[TestDox('PUT matching')]
	public function testPUTMatching(): void
	{
		$router = new Router();
		$route = Route::put('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['PUT'], $route->methods());
		$this->assertSame($route, $router->match($this->request('PUT', '/'))->route());
	}

	#[TestDox('POST matching')]
	public function testPOSTMatching(): void
	{
		$router = new Router();
		$route = Route::post('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['POST'], $route->methods());
		$this->assertSame($route, $router->match($this->request('POST', '/'))->route());
	}

	#[TestDox('PATCH matching')]
	public function testPATCHMatching(): void
	{
		$router = new Router();
		$route = Route::patch('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['PATCH'], $route->methods());
		$this->assertSame($route, $router->match($this->request('PATCH', '/'))->route());
	}

	#[TestDox('DELETE matching')]
	public function testDELETEMatching(): void
	{
		$router = new Router();
		$route = Route::delete('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['DELETE'], $route->methods());
		$this->assertSame($route, $router->match($this->request('DELETE', '/'))->route());
	}

	#[TestDox('OPTIONS matching')]
	public function testOPTIONSMatching(): void
	{
		$router = new Router();
		$route = Route::options('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame(['OPTIONS'], $route->methods());
		$this->assertSame($route, $router->match($this->request('OPTIONS', '/'))->route());
	}

	public function testMatchingWrongMethod(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$router->addRoute(Route::get('/', static fn() => null));

		$router->match($this->request('POST', '/'));
	}

	public function testMethodNotAllowedListsAllowedMethods(): void
	{
		$router = new Router();
		$router->addRoute(Route::map(['get', 'get', 'put'], '/', static fn() => null));

		try {
			$router->match($this->request('POST', '/'));
			$this->fail('Expected method not allowed exception.');
		} catch (MethodNotAllowedException $e) {
			$this->assertSame(['GET', 'HEAD', 'PUT'], $e->allowedMethods());
		}
	}

	public function testMatchingIgnoresRequestMethodCase(): void
	{
		$router = new Router();
		$route = $router->get('/', static fn() => null);

		$this->assertSame($route, $router->match($this->request('get', '/'))->route());
	}

	public function testMethodNotAllowedChecksEveryRouteOfAMethod(): void
	{
		$router = new Router();
		$router->post('/first', static fn() => null);
		$router->post('/second', static fn() => null);

		try {
			$router->match($this->request('GET', '/second'));
			$this->fail('Expected method not allowed exception.');
		} catch (MethodNotAllowedException $e) {
			$this->assertSame(['POST'], $e->allowedMethods());
		}
	}

	public function testMethodNotAllowedNormalizesAllowedMethods(): void
	{
		$e = new MethodNotAllowedException(['get', 'get', 'post']);

		$this->assertSame(['GET', 'POST'], $e->allowedMethods());
		$this->assertSame('Method not allowed', $e->getMessage());
		$this->assertSame('Only GET', new MethodNotAllowedException(['GET'], 'Only GET')->getMessage());
	}

	public function testAllowedMethodsListHeadOnce(): void
	{
		$router = new Router();
		$router->get('/', static fn() => null);
		$router->head('/', static fn() => null);

		try {
			$router->match($this->request('POST', '/'));
			$this->fail('Expected method not allowed exception.');
		} catch (MethodNotAllowedException $e) {
			$this->assertSame(['GET', 'HEAD'], $e->allowedMethods());
		}
	}

	#[TestDox('Multiple methods matching I')]
	public function testMultipleMethodsMatchingI(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$route = Route::map(['get', 'post'], '/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame($route, $router->match($this->request('GET', '/'))->route());
		$this->assertSame($route, $router->match($this->request('POST', '/'))->route());
		$router->match($this->request('PUT', '/'))->route();
	}

	#[TestDox('Multiple methods matching II')]
	public function testMultipleMethodsMatchingII(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$route = Route::map(['gEt', 'Put'], '/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame($route, $router->match($this->request('GET', '/'))->route());
		$this->assertSame($route, $router->match($this->request('PUT', '/'))->route());
		$router->match($this->request('POST', '/'))->route();
	}

	#[TestDox('Multiple methods matching III')]
	public function testMultipleMethodsMatchingIII(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$route = Route::map(['get', 'head'], '/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame($route, $router->match($this->request('GET', '/'))->route());
		$this->assertSame($route, $router->match($this->request('HEAD', '/'))->route());
		$router->match($this->request('POST', '/'))->route();
	}

	public function testAllMethodsMatching(): void
	{
		$router = new Router();
		$route = new Route('/', static fn() => null);
		$router->addRoute($route);

		$this->assertSame($route, $router->match($this->request('GET', '/'))->route());
		$this->assertSame($route, $router->match($this->request('HEAD', '/'))->route());
		$this->assertSame($route, $router->match($this->request('POST', '/'))->route());
		$this->assertSame($route, $router->match($this->request('PUT', '/'))->route());
		$this->assertSame($route, $router->match($this->request('PATCH', '/'))->route());
		$this->assertSame($route, $router->match($this->request('DELETE', '/'))->route());
		$this->assertSame($route, $router->match($this->request('OPTIONS', '/'))->route());
	}

	public function testSamePatternMultipleMethods(): void
	{
		$this->throws(MethodNotAllowedException::class);

		$router = new Router();
		$puthead = Route::map(['HEAD', 'Put'], '/', static fn() => null, 'puthead');
		$router->addRoute($puthead);
		$get = Route::get('/', static fn() => null, 'get');
		$router->addRoute($get);

		$this->assertSame($get, $router->match($this->request('GET', '/'))->route());
		$this->assertSame($puthead, $router->match($this->request('PUT', '/'))->route());
		$this->assertSame($puthead, $router->match($this->request('HEAD', '/'))->route());
		$router->match($this->request('POST', '/'))->route();
	}

	public function testDuplicateRouteName(): void
	{
		$this->throws(RuntimeException::class, 'Duplicate route name: index');

		$router = new Router();
		$router->addRoute(new Route('/', static fn() => null, 'index'));
		$router->addRoute(new Route('albums', static fn() => null, 'index'));
	}

	#[TestDox('Route named "0" generates its URL')]
	public function testRouteNamedZero(): void
	{
		$router = new Router();
		$router->get('/zero', static fn() => null, '0');

		$this->assertSame('/zero', $router->url('0'));
	}

	#[TestDox('Duplicate route name "0"')]
	public function testDuplicateRouteNameZero(): void
	{
		$this->throws(RuntimeException::class, 'Duplicate route name: 0');

		$router = new Router();
		$router->addRoute(new Route('/', static fn() => null, '0'));
		$router->addRoute(new Route('albums', static fn() => null, '0'));
	}
}
