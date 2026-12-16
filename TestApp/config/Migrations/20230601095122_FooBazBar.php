<?php
declare(strict_types=1);

use Migrations\BaseMigration;
use Migrations\Db\Table\Column;

class FooBazBar extends BaseMigration
{
    /**
     * Change Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     * @return void
     */
    public function change(): void {
		$this->table('users')
			->addColumn('title', Column::STRING)
			->create();

		$this->table('foos')
			->addColumn('foo_bool', Column::BOOLEAN, ['null' => true])
			->addColumn('foo_date', Column::DATE, ['null' => true])
			->addColumn('foo_datetime', Column::DATETIME, ['null' => true])
			->addColumn('foo_float', Column::FLOAT, ['null' => true])
			->addColumn('foo_int', Column::INTEGER, ['null' => true])
			->addColumn('foo_str', Column::STRING, ['null' => true])
			->create();

		$this->table('bazs')
			->addColumn('foo_id', Column::INTEGER)
			->addColumn('title', Column::STRING)
			->create();

		$this->table('bars')
			->addColumn('title', Column::STRING)
			->create();

		$this->table('bars_bazs')
			->addColumn('bar_id', Column::INTEGER)
			->addColumn('baz_id', Column::INTEGER)
			->create();

		$this->table('quxs')
			->addColumn('bar_id', Column::INTEGER)
			->addColumn('title', Column::STRING)
			->create();
    }
}
