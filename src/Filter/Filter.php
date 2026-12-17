<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Filter;

use Cake\Database\Expression\QueryExpression;
use Cake\Database\ExpressionInterface;
use Cake\Database\Query\SelectQuery as DbSelectQuery;
use Cake\Http\Exception\InternalErrorException;
use Cake\ORM\Query\SelectQuery;
use Interweber\GraphQL\Filter\Matcher\Matcher;

class Filter {
	/**
	 * @param array<QueryExpression|Matcher|\Closure|null> $filters
	 */
	protected function __construct(
		protected array $filters,
	) {
	}

	public function apply(SelectQuery $q): SelectQuery {
		$q = $this->applyDb($q, $q->getRepository()->getAlias());

		assert($q instanceof SelectQuery);

		return $q;
	}

	public function applyDb(DbSelectQuery $q, string $alias): DbSelectQuery {
		foreach ($this->filters as $field => $filter) {
			if (!$filter) {
				continue;
			}

			if ($filter instanceof QueryExpression) {
				$expr = $filter;
			} elseif ($filter instanceof Matcher) {
				$expr = $filter->build($q, $filter->aliasField($q, $field, $alias));
			} elseif ($filter instanceof \Closure) {
				$res = $filter($q, $q->expr());

				if ($res instanceof DbSelectQuery) {
					$q = $res;
					$expr = $q->expr();
				} elseif ($res instanceof ExpressionInterface) {
					$expr = $res;
				} else {
					throw new InternalErrorException('Invalid Filter return type. Filters have to return values of type Query or ExpressionInterface.');
				}
			} else {
				$expr = null;
			}

			if (!$expr || ($expr instanceof QueryExpression && !$expr->count())) {
				continue;
			}

			$q = $q->where($expr);
		}

		return $q;
	}
}
