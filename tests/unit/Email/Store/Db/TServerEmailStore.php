<?php

namespace Prado\Test\Unit\Email\Store\Db;

use Prado\Data\TDbConnection;
use Prado\Test\Unit\Email\Store\TSqliteEmailStore;

/**
 * A TSqliteEmailStore on a database server, such as MySQL or PostgreSQL.  The store
 * opens its own connection with the settings of the connection the test gives.
 */
class TServerEmailStore extends TSqliteEmailStore
{
	public function __construct(private TDbConnection $_connection, int $time = 1700000000)
	{
		parent::__construct($time);
	}

	protected function getCustomDbConnection(): ?TDbConnection
	{
		return new TDbConnection($this->_connection->getConnectionString(), $this->_connection->getUsername(), $this->_connection->getPassword());
	}
}
