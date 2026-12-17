<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Sorter;

use TheCodingMachine\GraphQLite\Annotations\EnumValue;

enum Direction: string {
	#[EnumValue]
	case ASC = 'asc';
	#[EnumValue]
	case DESC = 'desc';
}
