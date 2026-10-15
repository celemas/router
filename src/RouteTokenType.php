<?php

declare(strict_types=1);

namespace Celema\Router;

/** @internal */
enum RouteTokenType
{
	case Literal;
	case Parameter;
	case Remainder;
}
