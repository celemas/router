<?php

declare(strict_types=1);

namespace Celema\Router\Tests\Fixtures;

use Psr\Http\Message\ServerRequestInterface as Request;

class TestController
{
	#[TestAttribute]
	public function textView(): string
	{
		return 'text';
	}

	private function privateView(): string
	{
		return 'private';
	}

	public function stringableView(): TestClass
	{
		return new TestClass();
	}

	#[TestAttribute, TestAttributeExt, TestAttributeDiff]
	public function arrayView(): array
	{
		return ['success' => true];
	}

	public function routeParams(string $string, float $float, Request $request, int $int): array
	{
		return [
			'string' => $string,
			'float' => $float,
			'int' => $int,
			'request' => $request::class,
		];
	}

	public function routeDefaultValueParams(string $string, int $int = 13): string
	{
		return json_encode([
			'string' => $string,
			'int' => $int,
		]);
	}

	public function wrongReturnType(): mixed
	{
		return stream_context_create();
	}
}
