<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

namespace TestApp;

use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\AuthorizationServiceInterface;
use Authorization\AuthorizationServiceProviderInterface;
use Authorization\Middleware\AuthorizationMiddleware;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableContainer;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Interweber\GraphQL\Classes\SchemaGenerator;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TestApp\Model\Entity\User;
use TestApp\Services\AuthenticationServiceProvider;
use TestApp\Services\AuthorizationServiceProvider;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 */
class Application extends BaseApplication {
	/**
	 * Load all the application configuration and bootstrap logic.
	 *
	 * @return void
	 */
	public function bootstrap(): void {
		// Call parent to load bootstrap from files.
		parent::bootstrap();

		// By default, does not allow fallback classes.
		FactoryLocator::add(
			'Table',
			(new TableLocator())->allowFallbackClass(false),
		);
	}

	/**
	 * Setup the middleware queue your application will use.
	 *
	 * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
	 * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
	 */
	public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue {
		$middlewareQueue
			->add(function (ServerRequestInterface $request, RequestHandlerInterface $handler) {
				// remove glob header as this will lead CakePHP to respond with html even though json is expected
				$accept = array_filter($request->getHeader('Accept'), function (string $elem) {
					return $elem !== '*/*';
				});

				// add json as default type in case there are no other types defined
				if (!$accept) {
					$accept[] = 'application/json';
				}

				$request = $request->withHeader('Accept', $accept);

				return $handler->handle($request);
			})

			// Catch any exceptions in the lower layers,
			// and make an error page/response
			->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

			// Handle plugin/theme assets like CakePHP normally does.
			->add(new AssetMiddleware([
				'cacheTime' => Configure::read('Asset.cacheTime'),
			]))

			// Add routing middleware.
			// If you have a large number of routes connected, turning on routes
			// caching in production could improve performance.
			// See https://github.com/CakeDC/cakephp-cached-routing
			->add(new RoutingMiddleware($this))
			->add(new AuthenticationMiddleware($this->getContainer()->get(AuthenticationServiceProvider::class)))
			->add(new AuthorizationMiddleware($this->getContainer()->get(AuthorizationServiceProvider::class), [
				'identityDecorator' => function (AuthorizationServiceInterface $auth, User $user) {
					return $user->setAuthorization($auth);
				},
			]))

			// Parse various types of encoded request bodies so that they are
			// available as array through $request->getData()
			// https://book.cakephp.org/5/en/controllers/middleware.html#body-parser-middleware
			->add(new BodyParserMiddleware());

		return $middlewareQueue;
	}

	/**
	 * Register application container services.
	 *
	 * @param \Cake\Core\ContainerInterface $container The Container to update.
	 * @return void
	 * @link https://book.cakephp.org/4/en/development/dependency-injection.html#dependency-injection
	 */
	public function services(ContainerInterface $container): void {
		$container->delegate(new TableContainer());

		$container->add(AuthenticationServiceProviderInterface::class, new AuthenticationServiceProvider());
		$container->add(AuthorizationServiceProviderInterface::class, new AuthorizationServiceProvider());
		$container->add(SchemaGenerator::class, new SchemaGenerator($container));
	}

	/**
	 * Register custom event listeners here
	 *
	 * @param \Cake\Event\EventManagerInterface $eventManager
	 * @return \Cake\Event\EventManagerInterface
	 * @link https://book.cakephp.org/5/en/core-libraries/events.html#registering-listeners
	 */
	public function events(EventManagerInterface $eventManager): EventManagerInterface {
		return $eventManager;
	}
}
