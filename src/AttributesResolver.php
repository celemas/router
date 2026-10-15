<?php

declare(strict_types=1);

namespace Celema\Router;

use Celema\Wire\Call;
use Celema\Wire\CallableResolver;
use Celema\Wire\Creator;
use Psr\Container\ContainerInterface as Container;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionObject;

/** @internal */
final class AttributesResolver
{
	/** @var list<object> */
	private readonly array $attributes;

	/** @param list<ReflectionClass<object>|ReflectionFunctionAbstract> $reflectors */
	public function __construct(
		array $reflectors,
		protected readonly ?Container $container,
	) {
		$reflectionAttributes = array_merge(
			...array_map(static fn($reflector) => $reflector->getAttributes(), $reflectors),
		);

		$this->attributes = array_map(
			$this->newAttributeInstance(...),
			$reflectionAttributes,
		);
	}

	/**
	 * @template T of object
	 * @param ?class-string<T> $filter
	 * @return ($filter is null ? list<object> : list<T>)
	 */
	public function get(?string $filter = null): array
	{
		if ($filter) {
			return array_values(
				array_filter($this->attributes, static fn($attribute) => $attribute instanceof $filter),
			);
		}

		return $this->attributes;
	}

	private function newAttributeInstance(ReflectionAttribute $attribute): object
	{
		$instance = $attribute->newInstance();
		$callAttrs = new ReflectionObject($instance)->getAttributes(Call::class);

		if (count($callAttrs) > 0) {
			$resolver = new CallableResolver(new Creator($this->container));

			// See if the attribute itself has one or more Call attributes. If so,
			// resolve/autowire the arguments of the method it states and call it.
			foreach ($callAttrs as $callAttr) {
				$callAttr = $callAttr->newInstance();
				$methodToResolve = $callAttr->method;

				/** @var callable $callable */
				$callable = [$instance, $methodToResolve];
				$args = $resolver->resolve($callable, $callAttr->args);
				$callable(...$args);
			}
		}

		return $instance;
	}
}
