<?php
declare(strict_types=1);

namespace TestApp\Policy;

use Cake\Core\Configure;
use Cake\ORM\Query;

class BazsTablePolicy extends TablePolicy {
	public function scopeShow($user, Query $query): Query {
		if (Configure::read('TestApp.scopeBazsForTest')) {
			return $query->where(['Bazs.id !=' => 1]);
		}

		return $query;
	}

	public function scopeList($user, Query $query): Query {
		return $this->scopeShow($user, $query);
	}

	public function scopeUpdate($user, Query $query): Query {
		return $this->scopeShow($user, $query);
	}

	public function scopeDelete($user, Query $query): Query {
		return $this->scopeShow($user, $query);
	}
}
