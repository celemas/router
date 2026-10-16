<?php

declare(strict_types=1);

namespace Celema\Router;

use Celema\Router\Exception\RuntimeException;
use Closure;
use Override;
use Psr\Http\Server\MiddlewareInterface as Middleware;

/** @psalm-api */
final class Group implements RouteAdder
{
	use AddsBeforeAfter {
		before as private addBeforeHandler;
		after as private addAfterHandler;
	}
	use AddsMiddleware {
		middleware as private addMiddlewareHandlers;
	}
	use AddsRoutes;

	/** @var list<Route|Group> */
	private array $entries = [];

	private ?string $controller = null;
	private bool $collecting = false;

	/**
	 * Groups are callback-scoped. Use Router::group() or nested Group::group()
	 * so the router controls registration, ordering, and group finalization.
	 */
	private function __construct(
		private readonly RouteAdder $routeAdder,
		private readonly string $patternPrefix,
		private readonly Closure $createClosure,
		private readonly string $namePrefix,
	) {}

	/** @internal */
	public static function register(
		RouteAdder $adder,
		string $patternPrefix,
		Closure $createClosure,
		string $namePrefix = '',
	): void {
		new self($adder, $patternPrefix, $createClosure, $namePrefix)->collect();
	}

	public function controller(string $controller): static
	{
		$this->assertCollecting();
		$this->controller = $controller;

		return $this;
	}

	public function middleware(Middleware ...$middleware): static
	{
		$this->assertCollecting();

		return $this->addMiddlewareHandlers(...$middleware);
	}

	public function before(Before $beforeHandler): static
	{
		$this->assertCollecting();

		return $this->addBeforeHandler($beforeHandler);
	}

	public function after(After $afterHandler): static
	{
		$this->assertCollecting();

		return $this->addAfterHandler($afterHandler);
	}

	#[Override]
	public function addRoute(Route $route): Route
	{
		$this->assertCollecting();
		$this->entries[] = $route;

		return $route;
	}

	#[Override]
	public function group(
		string $patternPrefix,
		Closure $createClosure,
		string $namePrefix = '',
	): void {
		$this->assertCollecting();
		$this->entries[] = new self($this, $patternPrefix, $createClosure, $namePrefix);
	}

	private function collect(): void
	{
		$this->collecting = true;

		try {
			($this->createClosure)($this);
		} finally {
			$this->collecting = false;
		}

		foreach ($this->entries as $entry) {
			if ($entry instanceof Route) {
				$this->forwardRoute($entry);
			} else {
				$entry->collect();
			}
		}
	}

	private function assertCollecting(): void
	{
		if (!$this->collecting) {
			throw new RuntimeException('Cannot modify group outside the group callback.');
		}
	}

	private function forwardRoute(Route $route): void
	{
		$this->applyTo($route);

		if ($this->routeAdder instanceof self) {
			$this->routeAdder->forwardRoute($route);
		} else {
			$this->routeAdder->addRoute($route);
		}
	}

	private function applyTo(Route $route): void
	{
		$route->prefix($this->patternPrefix, $this->namePrefix);

		if ($this->controller !== null) {
			$route->controller($this->controller);
		}

		$route->replaceMiddleware(array_merge($this->middleware, $route->getMiddleware()));
		$route->setBeforeHandlers($this->mergeBeforeHandlers($route->beforeHandlers()));
		$route->setAfterHandlers($this->mergeAfterHandlers($route->afterHandlers()));
	}
}
