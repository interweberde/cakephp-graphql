<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Sorter;

use BackedEnum as T;
use Interweber\GraphQL\Sorter\Direction;

/**
 * @template TEnum of \BackedEnum
 */
readonly class SortField {
	/**
	 * @param T $field
	 * @param Direction $direction
	 */
	public function __construct(
		public T $field,
		public Direction $direction,
	) {
	}
}
