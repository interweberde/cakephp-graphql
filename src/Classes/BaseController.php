<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Classes;

use Cake\Log\LogTrait;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Interweber\GraphQL\Handler\AuthenticationServiceDataHandler;

/**
 * @template T of \Cake\ORM\Table
 * @template E of \Cake\ORM\Entity
 */
class BaseController {
	use LocatorAwareTrait;
	use LogTrait;

	public string $modelName;

	/**
	 * @var T
	 */
	public Table $model;

	/**
	 * @var AuthenticationServiceDataHandler<T, E>
	 */
	protected AuthenticationServiceDataHandler $dataHandler;

	public function __construct(
		\Authorization\AuthorizationServiceInterface $authorizationService,
	) {
		if (empty($this->modelName)) {
			[, $name] = namespaceSplit(static::class);
			$this->modelName = substr($name, 0, -10);
		}

		$modelClass = $this->modelName;
		/** @var T $table */
		$table = $this->getTableLocator()->get($modelClass);
		$this->model = $table;

		// phpcs:ignore SlevomatCodingStandard.Commenting.InlineDocCommentDeclaration.InvalidFormat
		/** @var AuthenticationServiceDataHandler<T ,E> */
		$this->dataHandler = new AuthenticationServiceDataHandler($this->model, $authorizationService);
	}

	public function initialize(): void {
	}
}
