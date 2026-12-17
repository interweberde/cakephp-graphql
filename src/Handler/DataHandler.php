<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Handler;

use Cake\ORM\TableRegistry;

/**
 * @template TTable of \Cake\ORM\Table
 * @template TEntity of \Cake\ORM\Entity
 */
class DataHandler {
	/**
	 * @var TTable
	 */
	protected \Cake\ORM\Table $model;

	/**
	 * @param TTable|class-string<TTable> $model
	 */
	public function __construct(string|\Cake\ORM\Table $model) {
		if ($model instanceof \Cake\ORM\Table) {
			$this->model = $model;

			return;
		}

		/** @var TTable $table */
		$table = TableRegistry::getTableLocator()->get($model);
		$this->model = $table;
	}
}
