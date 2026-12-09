<?php

namespace Prado\Test\Unit\Email\Store\Db;

use Prado\Data\TDbConnection;
use Prado\Test\Unit\Email\Store\TDbEmailStoreTest;
use Prado\Test\Unit\Email\Store\TSqliteEmailStore;

/**
 * Runs the TDbEmailStore tests on a database server, in the database
 * prado_email_unitest.  The tables of every prefix the tests use are dropped before
 * and after each test.  A test is skipped when the server cannot be reached.
 */
abstract class TServerEmailStoreTestCase extends TDbEmailStoreTest
{
	/** The database of the tests. */
	public const DATABASE = 'prado_email_unitest';

	/** The tables of a store, the referencing tables first. */
	private const TABLES = ['recipients', 'suppressions', 'messages'];

	/** The table prefixes the tests use. */
	private const PREFIXES = ['', 'email_', 'mail_'];

	protected ?TDbConnection $connection = null;

	/**
	 * @return array|\Exception|TDbConnection the connection, or the reason it failed.
	 */
	abstract protected function openConnection();

	/**
	 * @param string $table the table name.
	 * @return string the statement that drops the table.
	 */
	abstract protected function dropTableSql(string $table): string;

	/**
	 * Drops the tables of every prefix the tests use.
	 */
	protected function dropTables(TDbConnection $connection): void
	{
		foreach (self::PREFIXES as $prefix) {
			foreach (self::TABLES as $table) {
				$connection->createCommand($this->dropTableSql($prefix . $table))->execute();
			}
		}
	}

	protected function setUp(): void
	{
		parent::setUp();
		$connection = $this->openConnection();
		if (!($connection instanceof TDbConnection)) {
			$this->markTestSkipped(is_array($connection) ? $connection[1] : $connection->getMessage());
		}
		$this->connection = $connection;
		$this->dropTables($connection);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		if ($this->connection !== null) {
			$this->dropTables($this->connection);
			$this->connection->setActive(false);
			$this->connection = null;
		}
	}

	protected function createEmailStore(int $time): TSqliteEmailStore
	{
		return new TServerEmailStore($this->connection, $time);
	}
}
