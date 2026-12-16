<?php
declare(strict_types=1);

namespace TestApp\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * BarsFixture
 */
class BarsFixture extends TestFixture {
	/**
	 * Init method
	 *
	 * @return void
	 */
	public function init(): void {
		$this->records = [
			[
				'id' => 1,
				'title' => 'Bar 1',
			],
			[
				'id' => 2,
				'title' => 'Bar 2',
			],
		];
		parent::init();
	}
}
