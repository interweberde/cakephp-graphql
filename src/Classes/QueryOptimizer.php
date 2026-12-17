<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Classes;

use Authorization\AuthorizationServiceInterface;
use Authorization\IdentityInterface;
use Cake\Cache\Cache;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Association\BelongsTo;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Association\HasMany;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use GraphQL\Type\Definition\OutputType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\WrappingType;
use Interweber\GraphQL\Annotation\FieldDependencies;
use ReflectionClass;
use TheCodingMachine\GraphQLite\Annotations\MagicField;

// CAUTION!
// Only change things here if you are 100% sure what you are doing!
// While this class may not be perfect, a lot of thoughts and considerations have gone
// into it. As this class should be able to handle all (TM) queries, a little change
// may fix or ease one case, but break 5 others.
// That being said: Happy hacking!
class QueryOptimizer {
	/**
	 * @param SelectQuery $query Query to be adjusted. The query instance will be mutated.
	 * @param ResolveInfo $info GraphQL ResolveInfo
	 * @param IdentityInterface $identity Identity for authorization
	 * @param array<string, string>|string $authorizationScopes Set the main authorization scope that will be applied to the query and associations. Alternatively, pass an array with authorization scopes: default, main query (key: 'query'), all associations (key: 'assoc') or select associations (key: individual association name).
	 * @param bool $pagination Enable this flag when applying the optimizer on a paginated query
	 * @return SelectQuery
	 */
	public static function optimizeQuery(SelectQuery $query, ResolveInfo $info, IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): SelectQuery {
		return static::optimizeQueryWithCustomApplyScope($query, $info, [$identity, 'applyScope'], $authorizationScopes, $pagination);
	}

	/**
	 * @param SelectQuery $query Query to be adjusted. The query instance will be mutated.
	 * @param ResolveInfo $info GraphQL ResolveInfo
	 * @param AuthorizationServiceInterface $authorizationService Authorization Service for authorization
	 * @param IdentityInterface|null $identity Identity for authorization
	 * @param array<string, string>|string $authorizationScopes Set the main authorization scope that will be applied to the query and associations. Alternatively, pass an array with authorization scopes: default, main query (key: 'query'), all associations (key: 'assoc') or select associations (key: individual association name).
	 * @param bool $pagination Enable this flag when applying the optimizer on a paginated query
	 * @return SelectQuery
	 */
	public static function optimizeQueryWithOptionalUser(SelectQuery $query, ResolveInfo $info, AuthorizationServiceInterface $authorizationService, ?IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): SelectQuery {
		return static::optimizeQueryWithCustomApplyScope($query, $info, fn ($key, $q) => $authorizationService->applyScope($identity, $key, $q), $authorizationScopes, $pagination);
	}

	/**
	 * @param SelectQuery $query Query to be adjusted. The query instance will be mutated.
	 * @param ResolveInfo $info GraphQL ResolveInfo
	 * @param callable(string $scope, SelectQuery $query): SelectQuery $applyScope
	 * @param array<string, string>|string $authorizationScopes Set the main authorization scope that will be applied to the query and associations. Alternatively, pass an array with authorization scopes: default, main query (key: 'query'), all associations (key: 'assoc') or select associations (key: individual association name).
	 * @param bool $pagination Enable this flag when applying the optimizer on a paginated query
	 * @return SelectQuery
	 */
	public static function optimizeQueryWithCustomApplyScope(SelectQuery $query, ResolveInfo $info, callable $applyScope, string|array $authorizationScopes, bool $pagination = false): SelectQuery {
		$authorizationScopes = static::_prepareAuthorizationScopes($authorizationScopes);

		[
			'select' => $select,
			'contain' => $contain,
		] = QueryOptimizer::getRequestedQueryFields($info, $query, $applyScope, $authorizationScopes, $pagination);

		$query = $query
			->select($select)
			->enableAutoFields()
			->contain($contain);

		return $applyScope($authorizationScopes['query'] ?? $authorizationScopes['default'], $query);
	}

	/**
	 * @template T of \Cake\Datasource\EntityInterface
	 * @psalm-param T $entity
	 * @psalm-return T
	 * @param \Cake\Datasource\EntityInterface $entity
	 * @param \GraphQL\Type\Definition\ResolveInfo $info
	 * @param \Authorization\IdentityInterface $identity
	 * @param array<string, string>|string $authorizationScopes
	 * @param bool $pagination
	 * @return \Cake\Datasource\EntityInterface
	 * @see QueryOptimizer::optimizeQuery()
	 */
	public static function loadRequestedFieldsIntoEntity(EntityInterface $entity, ResolveInfo $info, IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): EntityInterface {
		return static::loadRequestedFieldsIntoEntityWithCustomApplyScope($entity, $info, [$identity, 'applyScope'], $authorizationScopes, $pagination);
	}

	/**
	 * @template T of EntityInterface
	 * @psalm-param T $entity
	 * @psalm-return T
	 * @param EntityInterface $entity
	 * @param ResolveInfo $info
	 * @param AuthorizationServiceInterface $authorizationService
	 * @param IdentityInterface|null $identity
	 * @param array<string, string>|string $authorizationScopes
	 * @param bool $pagination
	 * @return EntityInterface
	 * @see QueryOptimizer::optimizeQuery()
	 */
	public static function loadRequestedFieldsIntoEntityWithOptionalUser(EntityInterface $entity, ResolveInfo $info, AuthorizationServiceInterface $authorizationService, ?IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): EntityInterface {
		return static::loadRequestedFieldsIntoEntityWithCustomApplyScope($entity, $info, fn ($key, $q) => $authorizationService->applyScope($identity, $key, $q), $authorizationScopes, $pagination);
	}

	/**
	 * @template T of EntityInterface
	 * @psalm-param array<T> $entities
	 * @psalm-return array<T>
	 * @param EntityInterface $entity
	 * @param ResolveInfo $info
	 * @param callable(string $scope, SelectQuery $query): SelectQuery $applyScope
	 * @param array|string $authorizationScopes
	 * @param bool $pagination
	 * @return EntityInterface
	 */
	public static function loadRequestedFieldsIntoEntityWithCustomApplyScope(EntityInterface $entity, ResolveInfo $info, callable $applyScope, string|array $authorizationScopes, bool $pagination = false): EntityInterface {
		$authorizationScopes = static::_prepareAuthorizationScopes($authorizationScopes);

		/** @var \Cake\ORM\Table $Model */
		$Model = FactoryLocator::get('Table')->get($entity->getSource());
		['contain' => $contain] = static::getRequestedQueryFields($info, $Model->query(), $applyScope, $authorizationScopes, $pagination);

		/** @psalm-var T $entity */
		$entity = $Model->loadInto($entity, $contain);

		return $entity;
	}

	/**
	 * @template T of \Cake\Datasource\EntityInterface
	 * @psalm-param array<T> $entities
	 * @psalm-return array<T>
	 * @param array<\Cake\Datasource\EntityInterface> $entities
	 * @param \GraphQL\Type\Definition\ResolveInfo $info
	 * @param \Authorization\IdentityInterface $identity
	 * @param array<string, string>|string $authorizationScopes
	 * @param bool $pagination
	 * @return array<\Cake\Datasource\EntityInterface>
	 * @see QueryOptimizer::optimizeQuery()
	 */
	public static function loadRequestedFieldsIntoEntities(array $entities, ResolveInfo $info, IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): array {
		return static::loadRequestedFieldsIntoEntitiesWithCustomApplyScope($entities, $info, [$identity, 'applyScope'], $authorizationScopes, $pagination);
	}

	/**
	 * @template T of \Cake\Datasource\EntityInterface
	 * @psalm-param array<T> $entities
	 * @psalm-return array<T>
	 * @param array<\Cake\Datasource\EntityInterface> $entities
	 * @param \GraphQL\Type\Definition\ResolveInfo $info
	 * @param AuthorizationServiceInterface $authorizationService
	 * @param \Authorization\IdentityInterface|null $identity
	 * @param array<string, string>|string $authorizationScopes
	 * @param bool $pagination
	 * @return array<\Cake\Datasource\EntityInterface>
	 * @see QueryOptimizer::optimizeQuery()
	 */
	public static function loadRequestedFieldsIntoEntitiesWithOptionalUser(array $entities, ResolveInfo $info, AuthorizationServiceInterface $authorizationService, ?IdentityInterface $identity, string|array $authorizationScopes, bool $pagination = false): array {
		return static::loadRequestedFieldsIntoEntitiesWithCustomApplyScope($entities, $info, fn ($key, $q) => $authorizationService->applyScope($identity, $key, $q), $authorizationScopes, $pagination);
	}

	/**
	 * @template T of \Cake\Datasource\EntityInterface
	 * @psalm-param array<T> $entities
	 * @psalm-return array<T>
	 * @param array $entities
	 * @param ResolveInfo $info
	 * @param callable(string $scope, SelectQuery $query): SelectQuery $applyScope
	 * @param array|string $authorizationScopes
	 * @param bool $pagination
	 * @return array|array<T>
	 * @see QueryOptimizer::optimizeQuery()
	 */
	public static function loadRequestedFieldsIntoEntitiesWithCustomApplyScope(array $entities, ResolveInfo $info, callable $applyScope, string|array $authorizationScopes, bool $pagination = false): array {
		if (count($entities) === 0) {
			return $entities;
		}

		$authorizationScopes = static::_prepareAuthorizationScopes($authorizationScopes);

		/** @var \Cake\ORM\Table $Model */
		$Model = FactoryLocator::get('Table')->get($entities[0]->getSource());
		['contain' => $contain] = static::getRequestedQueryFields($info, $Model->query(), $applyScope, $authorizationScopes, $pagination);

		/** @psalm-var array<T> $entities */
		$entities = $Model->loadInto($entities, $contain);

		return $entities;
	}

	protected static function _prepareAuthorizationScopes(string|array $authorizationScopes): array {
		if (is_string($authorizationScopes)) {
			$authorizationScopes = [
				'default' => $authorizationScopes,
			];
		}

		if (!isset($authorizationScopes['default'])) {
			throw new \InvalidArgumentException('Authorization scopes require "default" key');
		}

		return $authorizationScopes;
	}

	protected static function _getFieldGetterReflection(\ReflectionClass $entityReflection, string $field): ?\ReflectionMethod {
		// TODO: in theory we'd need to iterate all methods and their annotations for field name
		// TODO: it may be a better idea to resolve the field from the entity - especially for relations.
		$possibleNames = [$field, 'get' . ucfirst($field)];

		/** @var \ReflectionMethod|null $methodReflection */
		$methodReflection = null;
		foreach ($possibleNames as $methodName) {
			if (!$entityReflection->hasMethod($methodName)) {
				continue;
			}

			$methodReflection = $entityReflection->getMethod($methodName);
		}

		return $methodReflection;
	}

	protected static function _getFieldDependency(array $entityClasses, string $field): ?FieldDependencies {
		foreach ($entityClasses as $entityClass) {
			$result = Cache::remember(static::_escapeCacheKey($entityClass . '::' . $field), function () use ($field, $entityClass) {
				$entityReflection = new ReflectionClass($entityClass);
				$methodReflection = static::_getFieldGetterReflection($entityReflection, $field);
				if (!$methodReflection) {
					return null;
				}

				$dependencyAttribute = $methodReflection->getAttributes(FieldDependencies::class)[0] ?? null;

				if (!$dependencyAttribute) {
					return null;
				}

				return new FieldDependencies($dependencyAttribute->getArguments());
			}, 'graphql');

			if ($result) {
				return $result;
			}
		}

		return null;
	}

	protected static function _generateFields(array $_fields, \Cake\ORM\Table $Model, array $lookupTypes) {
		$forceFields = $Model->forceFields ?? [];
		foreach ($forceFields as $forceField) {
			if ($_fields[$forceField] ?? false) {
				continue;
			}

			yield $forceField => true;
		}

		$aliasedAttributes = [];
		foreach ($lookupTypes as $lookupType) {
			$aliasedAttributes += Cache::remember(
				static::_escapeCacheKey('aliasedAttributes::' . $lookupType),
				function () use ($lookupType) {
					$entityReflection = new ReflectionClass($lookupType);
					$fields = $entityReflection->getAttributes(MagicField::class);

					$res = array_filter(
						array_map(
							static fn (\ReflectionAttribute $attr) => [
								$attr->getArguments()['name'] ?? null,
								$attr->getArguments()['sourceName'] ?? null,
							],
							$fields,
						),
						static fn (array $res) => $res[0] !== null && $res[1] !== null,
					);

					return array_combine(
						array_map(fn ($a) => $a[0], $res),
						array_map(fn ($a) => $a[1], $res),
					);
				},
				'graphql',
			);
		}

		foreach ($_fields as $field => $value) {
			if (is_numeric($field)) {
				$field = $value;
				$value = true;
			}

			$field = $aliasedAttributes[$field] ?? $field;

			if ($field == '__typename') {
				continue;
			}

			if ($value === false) {
				continue;
			}

			$fieldsRemapped = false;

			$dependency = static::_getFieldDependency($lookupTypes, $field);
			if ($dependency) {
				$remapFields = $dependency->getRemapFields();
				$dependencies = $dependency->getDependencies();
				foreach ($dependencies as $dependencyKey => $dependencyValue) {
					if (is_numeric($dependencyKey)) {
						if (!is_string($dependencyValue)) {
							throw new \Exception(
								sprintf(
									'malformed dependency in field: %s::%s',
									$Model->getEntityClass(),
									$field,
								),
							);
						}

						$dependencyKey = $dependencyValue;
						$dependencyValue = true;
					}

					if ($remapFields === true || $remapFields === $dependencyKey) {
						$fieldsRemapped = true;
						$dependencyValue = array_merge((array) $dependencyValue, (array) $value);
					}

					if (is_string($dependencyValue) && $dependencyValue !== '*') {
						$dependencyKey = $dependencyKey . '.' . $dependencyValue;
						$dependencyValue = true;
					}

					$nested = Hash::expand([$dependencyKey => $dependencyValue]);

					foreach ($nested as $k => $v) {
						if (is_array($v)) {
							yield $k => $v;

							continue;
						}

						yield $k => true;
					}
				}
			}

			if ($fieldsRemapped) {
				continue;
			}

			// we get an array of booleans with numeric keys when the same field is requested multiple times
			if (is_array($value) && !array_filter($value, fn ($value, $key) => !is_bool($value) || !is_numeric($key), ARRAY_FILTER_USE_BOTH)) {
				$value = in_array(true, $value);
			}

			yield $field => $value;
		}
	}

	protected static function _getModelFieldsAndContain(array $_fields, \Cake\ORM\Table $Model, array $lookupTypes, bool $pagination) {
		$select = [
			'id',
		];
		$contain = [];

		if ($pagination) {
			$_fields = $_fields['items'] ?? $_fields;
		}

		$fields = static::_generateFields($_fields, $Model, $lookupTypes);

		foreach ($fields as $field => $value) {
			if (is_array($value)) {
				$contain[$field] = array_merge_recursive($contain[$field] ?? [], $value);
				continue;
			}

			/** @var callable|null $virtualField */
			$virtualField = $Model->virtualFields[$field] ?? false;
			if ($virtualField) {
				$select[$field] = '__virtual_field__';
				continue;
			}

			if ($Model->hasField($field)) {
				$select[] = $field;
				continue;
			}

			$sourceName = self::getSourceNameForField($Model, $field, [$Model, 'hasField']);
			if (!$sourceName) {
				continue;
			}

			$select[] = $sourceName;
		}

		$contain = QueryOptimizer::getContainKeys($Model, $contain);

		// add necessary contain fields
		$contain = array_filter($contain, function ($key) use ($Model) {
			try {
				return $Model->hasAssociation($key);
			} catch (\InvalidArgumentException $e) {
				return false;
			}
		}, ARRAY_FILTER_USE_KEY);

		foreach ($contain as $key => $value) {
			// ensure id is always selected when custom fields are specified
			if (isset($value['fields']) && !in_array('id', $value['fields'])) {
				$value['fields'][] = 'id';
				$contain[$key] = $value;
			}

			$Assoc = $Model->getAssociation($key);

			/*
				only select relevant info when not directly related (BelongsToMany),
				or the property is accessed through a special method (for paginating - that's the case when it's not mentioned in direct_assoc)
			*/
			if (
				$Assoc instanceof BelongsToMany
				|| (
					$Assoc instanceof HasMany
					&& !in_array($Assoc->getProperty(), $Model->direct_assoc ?? [])
				)
			) {
				// do not change fields of assoc because they are in a join table and not on the assoc model itself.
				$select = static::checkAndAddSelect($select, $Assoc->getBindingKey());
			}

			// swap keys in case of BelongsTo assoc
			$selectKey = $Assoc instanceof BelongsTo ? $Assoc->getForeignKey() : $Assoc->getBindingKey();
			$containKey = $Assoc instanceof BelongsTo ? $Assoc->getBindingKey() : $Assoc->getForeignKey();

			// select keys in correct place (in select or another association)
			if ($Assoc->getSource()->getRegistryAlias() == $Model->getRegistryAlias()) {
				$select = static::checkAndAddSelect($select, $selectKey);
			} else {
				$assocSourceKey = join(
					'.',
					array_slice(
						explode('.', $key),
						0,
						-1,
					),
				);

				if (
					($contain[$assocSourceKey] ?? false)
					&& ($contain[$assocSourceKey]['fields'] ?? false)
				) {
					$contain[$assocSourceKey]['fields'] = static::checkAndAddSelect($contain[$assocSourceKey]['fields'], $selectKey);
				}
			}

			$contain[$key]['fields'] = static::checkAndAddSelect($value['fields'] ?? [], $containKey);
		}

		return [
			'select' => $select,
			'contain' => $contain,
		];
	}

	/**
	 * @param array $select
	 * @param Table $Model
	 * @param SelectQuery $query
	 * @return mixed
	 * @throws \RuntimeException
	 */
	protected static function _applyVirtualFields(array $select, Table $Model, SelectQuery $query): mixed {
		foreach ($select as $field => $value) {
			if ($value !== '__virtual_field__') {
				continue;
			}

			/** @var callable|null $virtualField */
			$virtualField = $Model->virtualFields[$field] ?? false;
			if (!$virtualField) {
				throw new \RuntimeException('could not resolve virtual Field: ' . $field);
			}

			$select[$field] = $virtualField($query);
		}

		return $select;
	}

	/**
	 * @param OutputType $outputType
	 * @return class-string|null
	 * @throws \ReflectionException
	 */
	protected static function getLookupClass(OutputType $outputType): ?string {
		if ($outputType instanceof WrappingType) {
			$outputType = $outputType->getInnermostType();
		}

		if (
				str_starts_with($outputType->name(), 'Porpaginas')
				&& ($outputType->config['fields'] ?? null) instanceof \Closure
		) {
			$reflect = new \ReflectionFunction($outputType->config['fields']);

			$subType = $reflect->getStaticVariables()['subType'] ?? null;

			if (!$subType instanceof WrappingType) {
				return null;
			}

			$outputType = $subType->getInnermostType();
		}

		if (($outputType->config['fields'] ?? null) instanceof \Closure) {
			$reflect = new \ReflectionFunction($outputType->config['fields']);

			$annotated = $reflect->getStaticVariables()['annotatedObject'] ?? null;

			if (is_object($annotated)) {
				return $annotated::class;
			}
		}

			return null;
	}

	/**
	 * @param ResolveInfo $info
	 * @param Table $Model
	 * @param bool $pagination
	 * @param SelectQuery $query
	 * @return array
	 * @throws \RuntimeException
	 */
	protected static function _getModelFieldsAndContainCached(ResolveInfo|array $info, Table $Model, bool $pagination, SelectQuery $query): array {
		$lookupTypes = [$Model->getEntityClass()];

		if ($info instanceof ResolveInfo) {
			$_fields = $info->getFieldSelection(6);

			$lookupTypes[] = static::getLookupClass($info->returnType);
		} else {
			$_fields = $info;
		}

		$lookupTypes = array_unique(array_filter($lookupTypes));

		$key = 'cake-query-fields-' . static::_escapeCacheKey($Model->getEntityClass()) . '-' . hash('xxh128', serialize($_fields));
		['select' => $select, 'contain' => $contain] = Cache::remember($key, fn () => static::_getModelFieldsAndContain($_fields, $Model, $lookupTypes, $pagination), 'graphql');

		try {
			$select = static::_applyVirtualFields($select, $Model, $query);
		} catch (\RuntimeException $e) {
			// A virtual field could not be resolved. Try again without cache...
			static::_getModelFieldsAndContain($_fields, $Model, $lookupTypes, $pagination);
			$select = static::_applyVirtualFields($select, $Model, $query);
		}

		return [
			'select' => $select,
			'contain' => $contain,
		];
	}

	/**
	 * @param ResolveInfo|array $info
	 * @param SelectQuery $query
	 * @param callable(string $scope, SelectQuery $query): SelectQuery $applyScope
	 * @param array $authorizationScopes
	 * @param bool $pagination
	 * @return array
	 */
	protected static function getRequestedQueryFields(ResolveInfo|array $info, SelectQuery $query, callable $applyScope, array $authorizationScopes, bool $pagination = false): array {
		/** @var \Cake\ORM\Table $Model */
		$Model = FactoryLocator::get('Table')->get($query->getRepository()->getRegistryAlias());

		['select' => $select, 'contain' => $contain] = static::_getModelFieldsAndContainCached($info, $Model, $pagination, $query);

		$containKeys = collection(array_keys($contain))
			->map(static function (string $key) {
				$parts = explode('.', $key);

				return array_map(
					fn (int $len) => implode('.', array_slice($parts, 0, $len)),
					range(1, count($parts)),
				);
			})
			->unfold()
			->unique()
			->toList();

		foreach ($contain as $key => $value) {
			$contain[$key] = function (SelectQuery $q) use ($query, $authorizationScopes, $applyScope, $value, $key) {
				$q = $applyScope($authorizationScopes[$key] ?? $authorizationScopes['assoc'] ?? $authorizationScopes['default'], $q);

				$AssocModel = $q->getRepository();
				$fields = array_filter(
					array_map(
						function ($field) use ($AssocModel) {
							if ($AssocModel->hasField($field)) {
								return $field;
							}

							return self::getSourceNameForField($AssocModel, $field, [$AssocModel, 'hasField']);
						},
						$value['fields'] ?? [],
					),
				);

				$forceFields = $AssocModel->forceFields ?? [];
				foreach ($forceFields as $forceField) {
					$fields = static::checkAndAddSelect($fields, $forceField);
				}

				$virtualFields = $AssocModel->virtualFields ?? [];
				foreach ($value['fields'] ?? [] as $field) {
					$field = str_replace($AssocModel->getAlias() . '.', '', $field);
					/** @var callable|null $virtualField */
					$virtualField = $virtualFields[$field] ?? false;
					if (!$virtualField) {
						continue;
					}

					$fields[$field] = $virtualField($q);
				}

				return $q->select($fields);
			};
		}

		$missing = array_diff($containKeys, array_keys($contain));

		foreach ($missing as $key) {
			$contain[$key] = function (SelectQuery $q) use ($authorizationScopes, $applyScope, $key) {
				return $applyScope($authorizationScopes[$key] ?? $authorizationScopes['assoc'] ?? $authorizationScopes['default'], $q);
			};
		}

		return [
			'select' => $select,
			'contain' => $contain,
		];
	}

	/**
	 * @param \Cake\ORM\Table $Model
	 * @param array<array-key, array|string|bool> $items
	 * @param string $key
	 * @return array Array compatible with Query::contain()
	 * @throws \Exception
	 * @see Query::contain()
	 */
	protected static function getContainKeys(\Cake\ORM\Table $Model, array $items, string $key = ''): array {
		$result = [];

		// TODO: implement lookupTypes so that the mapped type of the contained model is used.
		$fields = static::_generateFields($items, $Model, [$Model->getEntityClass()]);

		foreach ($fields as $itemKey => $item) {
			if ($itemKey == '__typename') {
				continue;
			}

			if ($item === true) {
				if ($itemKey !== '*') {
					$result[$key]['fields'][] = $itemKey;

					continue;
				}

				$columns = $Model->getSchema()->columns();
				foreach ($columns as $column) {
					$result[$key]['fields'][] = $column;
				}

				continue;
			}

			if (is_string($item)) {
				$setKey = $key ? $key . '.' . $item : $item;
				$result[$setKey] = true;

				continue;
			}

			if (!is_array($item)) {
				continue;
			}

			$itemKey = static::getRealContainItemKey($Model, $itemKey);

			if (!$itemKey) {
				continue;
			}

			$addToResult = QueryOptimizer::getContainKeys(
				$Model->getAssociation($itemKey)->getTarget(),
				$item,
				$key
					? $key . '.' . $itemKey
					: $itemKey,
			);
			$result = array_merge_recursive($result, $addToResult);
		}

		return $result;
	}

	protected static function getRealContainItemKey(Table $Model, string $itemKey): ?string {
		$tryKey = Inflector::camelize($itemKey);

		if ($Model->hasAssociation($tryKey)) {
			return $tryKey;
		}

		$tryKey = Inflector::pluralize($tryKey);

		if ($Model->hasAssociation($tryKey)) {
			return $tryKey;
		}

		return self::getSourceNameForField($Model, $itemKey, function (string $itemKey) use ($Model) {
			$tryKey = Inflector::camelize($itemKey);

			if ($Model->hasAssociation($tryKey)) {
				return $tryKey;
			}

			$tryKey = Inflector::pluralize($tryKey);

			if ($Model->hasAssociation($tryKey)) {
				return $tryKey;
			}

			return null;
		});
	}

	protected static function checkAndAddSelect(array $select, string $item): array {
		if (in_array($item, $select)) {
			return $select;
		}

		$select[] = $item;

		return $select;
	}

	/**
	 * @param \Cake\ORM\Table $Model
	 * @param string $field
	 * @param callable(string $field): bool|string|null $validateField
	 * @return string|null
	 * @throws \ReflectionException
	 */
	protected static function getSourceNameForField(\Cake\ORM\Table $Model, string $field, callable $validateField): ?string {
		$class = $Model->getEntityClass();
		$magicFieldArgs = Cache::remember(static::_escapeCacheKey('cake-query-optimizer_' . $class), function () use ($class) {
			$entityReflection = new \ReflectionClass($class);

			return array_map(fn (\ReflectionAttribute $a) => $a->getArguments(), $entityReflection->getAttributes(MagicField::class));
		}, 'graphql');

		foreach ($magicFieldArgs as $args) {
			$name = $args['name'] ?? null;

			if (!$name || $name !== $field) {
				continue;
			}

			$sourceName = $args['sourceName'] ?? null;
			if ($sourceName === null) {
				continue;
			}

			$res = $validateField($sourceName);
			if ($res === false || $res === null) {
				continue;
			}

			if (is_string($res)) {
				return $res;
			}

			return $sourceName;
		}

		return null;
	}

	protected static function _escapeCacheKey(string $key): string {
		return str_replace(['\\', '{', '}', '(', ')', '/', '@', ':'], '_', $key);
	}
}
