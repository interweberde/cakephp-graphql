<?php
declare(strict_types=1);

namespace TestApp\GraphQL\Sorter;

use TheCodingMachine\GraphQLite\Annotations\EnumValue;

enum FoosSorterFields: string {
	#[EnumValue]
	case FOO_ID = 'foo_id';

	#[EnumValue]
	case FOO_DATE = 'foo_date';
	#[EnumValue]
	case FOO_DATETIME = 'foo_datetime';
	#[EnumValue]
	case FOO_FLOAT = 'foo_float';
	#[EnumValue]
	case FOO_INT = 'foo_int';
	#[EnumValue]
	case FOO_STR = 'foo_str';
}
