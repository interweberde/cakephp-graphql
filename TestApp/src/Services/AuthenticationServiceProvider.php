<?php
declare(strict_types=1);

namespace TestApp\Services;

use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\Identifier\IdentifierFactory;
use Psr\Http\Message\ServerRequestInterface;
use TestApp\Identifier\Resolver\TokenResolver;

class AuthenticationServiceProvider implements \Authentication\AuthenticationServiceProviderInterface {
	public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface {
		$service = new AuthenticationService();

		$identifier = IdentifierFactory::create('Authentication.Token', [
			'resolver' => [
				'className' => TokenResolver::class,
			],
		],);

		$service->loadAuthenticator('Authentication.Token', [
			'header' => 'Authorization',
			'identifier' => $identifier,
		]);

		$service->loadAuthenticator('Authentication.Session');

		return $service;
	}
}
