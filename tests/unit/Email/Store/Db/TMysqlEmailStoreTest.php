<?php

namespace Prado\Test\Unit\Email\Store\Db;

use Prado\Data\TDbConnection;
use Prado\Test\Unit\PradoUnit;

/**
 * The TDbEmailStore tests on MySQL, in the database prado_email_unitest of the
 * prado_unitest user.  CI creates it:
 * <code>
 * CREATE DATABASE prado_email_unitest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
 * GRANT ALL ON prado_email_unitest.* TO 'prado_unitest'@'localhost';
 * </code>
 */
class TMysqlEmailStoreTest extends TServerEmailStoreTestCase
{
	protected function openConnection()
	{
		return PradoUnit::setupMysqlConnection(self::DATABASE);
	}

	protected function dropTables(TDbConnection $connection): void
	{
		$connection->createCommand('SET FOREIGN_KEY_CHECKS = 0')->execute();
		parent::dropTables($connection);
		$connection->createCommand('SET FOREIGN_KEY_CHECKS = 1')->execute();
	}

	protected function dropTableSql(string $table): string
	{
		return 'DROP TABLE IF EXISTS ' . $table;
	}
}
