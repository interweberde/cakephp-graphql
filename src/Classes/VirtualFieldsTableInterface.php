<?php
declare(strict_types=1);

namespace Interweber\GraphQL\Classes;

interface VirtualFieldsTableInterface {
	/**
	 * @return array<string, callable>
	 */
	public function getVirtualFields(): array;
}
