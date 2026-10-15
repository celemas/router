<?php

declare(strict_types=1);

namespace Celema\Router\Tests;

use Celema\Router\Dispatcher;
use Celema\Router\Group;
use Celema\Router\Route;
use Celema\Router\Router;
use Celema\Router\Tests\Fixtures\TestAfterAddHeader;
use Celema\Router\Tests\Fixtures\TestAfterAddText;
use Celema\Router\Tests\Fixtures\TestAfterRendererJson;
use Celema\Router\Tests\Fixtures\TestAfterRendererText;
use Celema\Router\Tests\Fixtures\TestBeforeFirst;
use Celema\Router\Tests\Fixtures\TestBeforeReplace;
use Celema\Router\Tests\Fixtures\TestBeforeSecond;
use Celema\Router\Tests\Fixtures\TestBeforeThird;
use Celema\Router\Tests\Fixtures\TestController;
use Celema\Router\View;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class BeforeAfterTest extends TestCase
{
	public function testRouteBeforeHandlers(): void
	{
		$route = Route::get('/', static fn() => 'chuck');
		$route->before(new TestBeforeFirst())->before(new TestBeforeSecond());
		$handlers = $route->beforeHandlers();

		$this->assertInstanceOf(TestBeforeFirst::class, $handlers[0]);
		$this->assertInstanceOf(TestBeforeSecond::class, $handlers[1]);
	}

	public function testRouteAfterHandlers(): void
	{
		$route = Route::get('/', static fn() => 'chuck');
		$route->after(new TestAfterRendererText($this->responseFactory()))->after(new TestAfterAddText());
		$handlers = $route->afterHandlers();

		$this->assertInstanceOf(TestAfterRendererText::class, $handlers[0]);
		$this->assertInstanceOf(TestAfterAddText::class, $handlers[1]);
	}

	public function testRouteAfterHandlersReplace(): void
	{
		$factory = $this->responseFactory();
		$route = Route::get('/', static fn() => 'chuck');
		$route
			->after(new TestAfterRendererText($factory))
			->after(new TestAfterAddText())
			->after(new TestAfterRendererJson($factory));
		$handlers = $route->afterHandlers();

		$this->assertInstanceOf(TestAfterRendererJson::class, $handlers[0]);
		$this->assertInstanceOf(TestAfterAddText::class, $handlers[1]);
	}

	public function testGroupAfterHandler(): void
	{
		$router = new Router();

		$router->group('/albums', function (Group $group): void {
			$ctrl = TestController::class;

			$group->get('', [$ctrl, 'textView']);

			// overwrite first after renderer
			$group
				->get('/home', [$ctrl, 'textView'])
				->after(new TestAfterRendererText($this->responseFactory()));

			$group->get('/{name}', [$ctrl, 'textView'])->after(new TestAfterAddText());
			$group
				->after(new TestAfterRendererJson($this->responseFactory()))
				->after(new TestAfterAddHeader());
		});

		$route = $router->match($this->request(method: 'GET', uri: '/albums/human'))->route();
		$this->assertInstanceOf(TestAfterRendererJson::class, $route->afterHandlers()[0]);
		$this->assertInstanceOf(TestAfterAddHeader::class, $route->afterHandlers()[1]);
		$this->assertInstanceOf(TestAfterAddText::class, $route->afterHandlers()[2]);

		$route = $router->match($this->request(method: 'GET', uri: '/albums/home'))->route();
		$this->assertInstanceOf(TestAfterRendererText::class, $route->afterHandlers()[0]);
		$this->assertInstanceOf(TestAfterAddHeader::class, $route->afterHandlers()[1]);
		$this->assertFalse(isset($route->afterHandlers()[2]));

		$route = $router->match($this->request(method: 'GET', uri: '/albums'))->route();
		$this->assertInstanceOf(TestAfterRendererJson::class, $route->afterHandlers()[0]);
		$this->assertInstanceOf(TestAfterAddHeader::class, $route->afterHandlers()[1]);
		$this->assertFalse(isset($route->afterHandlers()[2]));
	}

	public function testGroupBeforeHandler(): void
	{
		$router = new Router();

		$router->group('/albums', static function (Group $group): void {
			$ctrl = TestController::class;

			$group->get('', [$ctrl, 'textView']);

			// overwrite first before
			$group
				->get('/home', [$ctrl, 'textView'])
				->before(new TestBeforeReplace());

			$group->get('/{name}', [$ctrl, 'textView'])->before(new TestBeforeThird());
			$group
				->before(new TestBeforeFirst())
				->before(new TestBeforeSecond());
		});

		$route = $router->match($this->request(method: 'GET', uri: '/albums/human'))->route();
		$this->assertInstanceOf(TestBeforeFirst::class, $route->beforeHandlers()[0]);
		$this->assertInstanceOf(TestBeforeSecond::class, $route->beforeHandlers()[1]);
		$this->assertInstanceOf(TestBeforeThird::class, $route->beforeHandlers()[2]);

		$route = $router->match($this->request(method: 'GET', uri: '/albums/home'))->route();
		$this->assertInstanceOf(TestBeforeReplace::class, $route->beforeHandlers()[0]);
		$this->assertInstanceOf(TestBeforeSecond::class, $route->beforeHandlers()[1]);
		$this->assertFalse(isset($route->beforeHandlers()[2]));

		$route = $router->match($this->request(method: 'GET', uri: '/albums'))->route();
		$this->assertInstanceOf(TestBeforeFirst::class, $route->beforeHandlers()[0]);
		$this->assertInstanceOf(TestBeforeSecond::class, $route->beforeHandlers()[1]);
		$this->assertFalse(isset($route->beforeHandlers()[2]));
	}

	public function testViewBeforeHandler(): void
	{
		$route = Route::any('/', static fn() => 'celema')
			->before(new TestBeforeReplace())
			->before(new TestBeforeThird());
		$view = new View(
			$this->routeMatch($route),
			null,
			[new TestBeforeFirst(), new TestBeforeSecond()],
			[],
		);

		$this->assertInstanceOf(TestBeforeReplace::class, $view->beforeHandlers()[0]);
		$this->assertInstanceOf(TestBeforeSecond::class, $view->beforeHandlers()[1]);
		$this->assertInstanceOf(TestBeforeThird::class, $view->beforeHandlers()[2]);
	}

	public function testViewAfterHandler(): void
	{
		$factory = $this->responseFactory();
		$route = Route::any('/', static fn() => 'celema')
			->after(new TestAfterRendererText($factory))
			->after(new TestAfterAddText());
		$view = new View(
			$this->routeMatch($route),
			null,
			[],
			[new TestAfterRendererJson($factory), new TestAfterAddHeader()],
		);

		$this->assertInstanceOf(TestAfterRendererText::class, $view->afterHandlers()[0]);
		$this->assertInstanceOf(TestAfterAddHeader::class, $view->afterHandlers()[1]);
		$this->assertInstanceOf(TestAfterAddText::class, $view->afterHandlers()[2]);
	}

	public function testDispatcherBeforeHandler(): void
	{
		$route = new Route(
			'/',
			function (Request $request) {
				$response = $this->responseFactory()->createResponse()->withHeader('Content-Type', 'text/html');
				$response
					->getBody()
					->write(
						$request->getAttribute('first') . ' ' . $request->getAttribute('second') . ' '
							. $request->getAttribute('third'),
					);

				return $response;
			},
		);
		$route->before(new TestBeforeReplace())->before(new TestBeforeThird());
		$dispatcher = new Dispatcher();
		$dispatcher->before(new TestBeforeFirst());
		$dispatcher->before(new TestBeforeSecond());
		$response = $dispatcher->dispatch($this->request('GET', '/'), $this->routeMatch($route));

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame(
			'replaced-added-by-second second-value third-value',
			(string) $response->getBody(),
		);
	}

	public function testDispatcherAfterHandler(): void
	{
		$factory = $this->responseFactory();
		$route = new Route(
			'/',
			static fn() => 'Celema',
		);
		$route->after(new TestAfterRendererText($factory))->after(new TestAfterAddHeader());
		$dispatcher = new Dispatcher();
		$dispatcher->after(new TestAfterRendererJson($factory));
		$dispatcher->after(new TestAfterAddText());
		$response = $dispatcher->dispatch($this->request('GET', '/'), $this->routeMatch($route));

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame('Celema-appended', (string) $response->getBody());
		$this->assertSame('header-value', (string) $response->getHeaderLine('added-header'));
		$this->assertSame('text/plain', (string) $response->getHeaderLine('Content-Type'));
	}
}
