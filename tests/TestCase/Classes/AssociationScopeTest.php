<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Test\TestCase\Classes;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Interweber\GraphQL\Test\TestCase\GraphQLTestTrait;

class AssociationScopeTest extends TestCase {
	use GraphQLTestTrait;

	protected $fixtures = ['app.Users', 'app.Foos', 'app.Bazs', 'app.Bars', 'app.BarsBazs', 'app.Quxs'];

	protected function setUp(): void {
		parent::setUp();
		Configure::write('TestApp.scopeBazsForTest', true);
	}

	protected function tearDown(): void {
		Configure::delete('TestApp.scopeBazsForTest');
		parent::tearDown();
	}

	public static function associationSelections(): array {
		return [
			'scalar' => ['id', [['id' => '2']]],
			'scalar and child' => [
				'id bars { id title }',
				[['id' => '2', 'bars' => [['id' => '2', 'title' => 'Bar 2']]]],
			],
			'child only' => ['bars { id title }', [['bars' => [['id' => '2', 'title' => 'Bar 2']]]]],
			'typename and child' => [
				'__typename bars { id title }',
				[['__typename' => 'Baz', 'bars' => [['id' => '2', 'title' => 'Bar 2']]]],
			],
			'grandchild only' => [
				'bars { quxs { id title } }',
				[['bars' => [['quxs' => [['id' => '2', 'title' => 'Qux 2']]]]]],
			],
		];
	}

	/**
	 * @param string $selection
	 * @param array $expected
	 * @return void
	 * @dataProvider associationSelections
	 */
	public function testSingleQueryAppliesIntermediateScope(string $selection, array $expected): void {
		$body = $this->query("query { foo(id: 1) { bazs { $selection } } }");

		$this->assertResponseOk();
		$this->assertSame(['data' => ['foo' => ['bazs' => $expected]]], $body);
	}

	/**
	 * @param string $selection
	 * @param array $expected
	 * @return void
	 * @dataProvider associationSelections
	 */
	public function testListQueryAppliesIntermediateScope(string $selection, array $expected): void {
		$body = $this->query("query { foos(filter: { id: { id: 1 } }) { items { bazs { $selection } } } }");

		$this->assertResponseOk();
		$this->assertSame(['data' => ['foos' => ['items' => [['bazs' => $expected]]]]], $body);
	}
}
