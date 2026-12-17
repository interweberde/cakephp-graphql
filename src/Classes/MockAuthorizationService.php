<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Classes;

use Authorization\AuthorizationServiceInterface;
use Authorization\IdentityInterface;
use Authorization\Policy\ResultInterface;
use Cake\Http\Exception\NotImplementedException;

class MockAuthorizationService implements AuthorizationServiceInterface {
	public function can(?IdentityInterface $user, string $action, mixed $resource, ...$optionalArgs): bool {
		throw new NotImplementedException();
	}

	public function canResult(?IdentityInterface $user, string $action, mixed $resource, ...$optionalArgs): ResultInterface {
		throw new NotImplementedException();
	}

	public function applyScope(?IdentityInterface $user, string $action, mixed $resource, ...$optionalArgs): mixed {
		throw new NotImplementedException();
	}

	public function authorizationChecked(): bool {
		throw new NotImplementedException();
	}

	// phpcs:ignore SlevomatCodingStandard.TypeHints.ReturnTypeHint.MissingNativeTypeHint
	public function skipAuthorization() {
		throw new NotImplementedException();
	}
}
