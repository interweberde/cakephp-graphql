<?php
declare(strict_types=1);

namespace TestApp\GraphQL\Sorter;

use Interweber\GraphQL\Sorter\Direction;
use Interweber\GraphQL\Sorter\Sorter;
use Interweber\GraphQL\Sorter\SortField;
use TheCodingMachine\GraphQLite\Annotations\Factory;
use TheCodingMachine\GraphQLite\Annotations\UseInputType;

class FoosSorter extends Sorter {
	/**
	 * @param FoosSorterFields $field
	 * @param Direction $direction
	 * @return SortField<FoosSorterFields>
	 */
	#[Factory(name: 'FoosSortFieldInput', default: false)]
	public function fieldFactory(
		FoosSorterFields $field,
		Direction $direction,
	): SortField {
		return new SortField($field, $direction);
	}

	/**
	 * @param array<SortField<FoosSorterFields>> $fields
	 * @return static
	 */
	#[Factory]
	public static function factory(
		#[UseInputType('[FoosSortFieldInput!]!')]
		array $fields,
	): self {
		$order = [];

		foreach ($fields as $field) {
			switch ($field->field) {
				case FoosSorterFields::FOO_ID:
					$order[] = self::createOrderExpression('id', $field->direction);
					break;
				case FoosSorterFields::FOO_DATE:
					$order[] = self::createOrderExpression('foo_date', $field->direction);
					break;
				case FoosSorterFields::FOO_DATETIME:
					$order[] = self::createOrderExpression('foo_datetime', $field->direction);
					break;
				case FoosSorterFields::FOO_FLOAT:
					$order[] = self::createOrderExpression('foo_float', $field->direction);
					break;
				case FoosSorterFields::FOO_INT:
					$order[] = self::createOrderExpression('foo_int', $field->direction);
					break;
				case FoosSorterFields::FOO_STR:
					$order[] = self::createOrderExpression('foo_str', $field->direction);
					break;
			}
		}

		return new self($order);
	}
}
