<?php
declare(strict_types=1);

namespace TestApp\Policy;

use Cake\ORM\Query;

class FoosTablePolicy extends TablePolicy {
	public function scopeShow($user, \Cake\ORM\Query\SelectQuery $query): \Cake\ORM\Query\SelectQuery {
		return $query;
	}

	public function scopeList($user, \Cake\ORM\Query\SelectQuery $query): \Cake\ORM\Query\SelectQuery {
		return $this->scopeShow($user, $query);
	}

	public function scopeUpdate($user, \Cake\ORM\Query\SelectQuery $query): \Cake\ORM\Query\SelectQuery {
		return $this->scopeShow($user, $query);
	}

	public function scopeDelete($user, \Cake\ORM\Query\SelectQuery $query): \Cake\ORM\Query\SelectQuery {
		return $this->scopeShow($user, $query);
	}
}
