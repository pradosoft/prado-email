<?php

namespace Prado\Test\Unit\Email\Store\Db;

use Prado\Data\TDbConnection;
use Prado\Test\Unit\PradoUnit;

/**
 * The TDbEmailStore tests on PostgreSQL, in the database prado_email_unitest.  The
 * prado_unitest role creates the database when it does not exist, through the postgres
 * database.  PRADO's own tests drop and create the prado_unitest database.
 */
class TPgsqlEmailStoreTest extends TServerEmailStoreTestCase
{
	protected function openConnection()
	{
		$server = PradoUnit::setupPgsqlConnection('postgres');
		if (!($server instanceof TDbConnection)) {
			return $server;
		}
		$command = $server->createCommand('SELECT 1 FROM pg_database WHERE datname = :name');
		$command->bindValue(':name', self::DATABASE);
		$exists = $command->queryScalar();
		if (!$exists) {
			$server->createCommand('CREATE DATABASE ' . self::DATABASE)->execute();
		}
		$server->setActive(false);
		return PradoUnit::setupPgsqlConnection(self::DATABASE);
	}

	protected function dropTableSql(string $table): string
	{
		return 'DROP TABLE IF EXISTS ' . $table . ' CASCADE';
	}
}
