<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Command;

use Authorization\AuthorizationServiceInterface;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\CommandFactoryInterface;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use League\Container\DefinitionContainerInterface;
use Cake\Event\Event;
use GraphQL\Utils\SchemaPrinter;
use Interweber\GraphQL\Classes\MockAuthorizationService;
use Interweber\GraphQL\Classes\SchemaGenerator;

/**
 * PrintSchema command.
 */
class PrintSchemaCommand extends Command {
	public function __construct(protected SchemaGenerator $schemaGenerator, ?CommandFactoryInterface $factory = null) {
		parent::__construct($factory);
	}

	/**
	 * Hook method for defining this command's option parser.
	 *
	 * @see https://book.cakephp.org/4/en/console-commands/commands.html#defining-arguments-and-options
	 * @param \Cake\Console\ConsoleOptionParser $parser The parser to be defined
	 * @return \Cake\Console\ConsoleOptionParser The built parser.
	 */
	public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser {
		$parser = parent::buildOptionParser($parser);

		$parser
			->addArgument('file');

		return $parser;
	}

	/**
	 * Implement this method with your command's logic.
	 *
	 * @param \Cake\Console\Arguments $args The command arguments.
	 * @param \Cake\Console\ConsoleIo $io The console io
	 * @return int|null|void The exit code or null for success
	 */
	public function execute(Arguments $args, ConsoleIo $io) {
		$container = $this->schemaGenerator->getContainer();
		if (!$container->has(AuthorizationServiceInterface::class)) {
			if ($container instanceof DefinitionContainerInterface) {
				$container->add(AuthorizationServiceInterface::class, new MockAuthorizationService());
			} else {
				throw new \InvalidArgumentException('AuthorizationServiceInterface is not available in Container and Container does not implement DefinitionContainerInterface for automatic addition. Please add the definition for AuthorizationServiceInterface into your container.');
			}
		}

		$schemaFactory = $this->schemaGenerator->getSchemaFactory();

		$this->getEventManager()->dispatch(new Event('beforeCreateGraphQlSchema', $this, ['factory' => $schemaFactory]));

		$schema = SchemaPrinter::doPrint($schemaFactory->createSchema());

		$io->createFile($args->getArgument('file') ?: 'schema.graphql', $schema);
	}
}
