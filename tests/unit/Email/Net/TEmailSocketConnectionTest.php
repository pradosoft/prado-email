<?php

namespace Prado\Test\Unit\Email\Net;

use PHPUnit\Framework\TestCase;
use Prado\Email\Net\TEmailSocketConnection;
use Prado\Exceptions\TNetworkException;
use Prado\IO\Socket\TSocketStream;

class TEmailSocketConnectionTest extends TestCase
{
	public function testDefaults()
	{
		$connection = new TEmailSocketConnection();
		$this->assertFalse($connection->getIsOpen());
		$this->assertFalse($connection->getIsEncrypted());
		$this->assertSame(30.0, $connection->getTimeout());
		$this->assertTrue($connection->getVerifyPeer());
		$connection->setTimeout('0.2');
		$this->assertSame(1.0, $connection->getTimeout());
		$connection->setVerifyPeer('false');
		$this->assertFalse($connection->getVerifyPeer());
		$this->assertSame(4.0, $connection->getReplyTimeout(), 'the ReplyTimeout defaults to 4 times the Timeout');
		$connection->setReplyTimeout('2.5');
		$this->assertSame(2.5, $connection->getReplyTimeout());
		$connection->setReplyTimeout(0);
		$this->assertSame(4.0, $connection->getReplyTimeout());
		$connection->close();
	}

	public function testClosedConnectionThrows()
	{
		$this->expectException(TNetworkException::class);
		(new TEmailSocketConnection())->writeLine('NOOP');
	}

	public function testLines()
	{
		$test = new TEmailTestServer();
		$this->assertTrue($test->client->getIsOpen());
		$test->reply('220 ready', '250-one', '250 two');
		$this->assertSame('220 ready', $test->client->readLine());
		$this->assertSame('250-one', $test->client->readLine());
		$this->assertSame('250 two', $test->client->readLine());
		$test->client->writeLine('EHLO client');
		$test->client->write("A\r\nB\r\n");
		$this->assertSame(['EHLO client', 'A', 'B'], $test->receivedLines());
	}

	public function testReadBytes()
	{
		$test = new TEmailTestServer();
		$data = random_bytes(5000);
		$test->replyRaw($data . "tail\r\n");
		$this->assertSame($data, $test->client->readBytes(5000));
		$this->assertSame('', $test->client->readBytes(0));
		$this->assertSame('tail', $test->client->readLine());
	}

	public function testReadTimeoutThrows()
	{
		$test = new TEmailTestServer();
		$test->replyRaw('partial line without an end');
		$this->expectException(TNetworkException::class);
		$test->client->readLine();
	}

	public function testReadAfterHangUpThrows()
	{
		$test = new TEmailTestServer();
		$test->hangUp();
		$this->expectException(TNetworkException::class);
		$test->client->readLine();
	}

	public function testReadBytesShortThrows()
	{
		$test = new TEmailTestServer();
		$test->replyRaw('abc');
		$test->hangUp();
		$this->expectException(TNetworkException::class);
		$test->client->readBytes(10);
	}

	public function testStartTls()
	{
		$test = new TEmailTestServer();
		$test->client->startTls();
		$this->assertSame(1, $test->tlsStarts);
		$this->assertTrue($test->client->getIsEncrypted());
	}

	public function testStartTlsFailureThrows()
	{
		$test = new TEmailTestServer();
		$test->tlsResult = false;
		try {
			$test->client->startTls();
			$this->fail('a failed handshake throws');
		} catch (TNetworkException $e) {
			$this->assertFalse($test->client->getIsEncrypted());
		}
	}

	public function testClose()
	{
		$test = new TEmailTestServer();
		$test->client->close();
		$this->assertFalse($test->client->getIsOpen());
		$test->client->close();
		$this->expectException(TNetworkException::class);
		$test->client->readLine();
	}

	public function testOpenRefusedThrows()
	{
		$connection = new TEmailSocketConnection();
		$connection->setTimeout(1);
		$this->expectException(TNetworkException::class);
		$connection->open('127.0.0.1', 1);
	}

	public function testLinesAfterAChunkAreKept()
	{
		$test = new TEmailTestServer();
		$test->replyRaw("250-one\r\n250-two\r\n250 three\r\n* 1 FETCH {5}\r\nabcde)\r\n");
		$this->assertSame('250-one', $test->client->readLine());
		$this->assertSame('250-two', $test->client->readLine());
		$this->assertSame('250 three', $test->client->readLine());
		$this->assertSame('* 1 FETCH {5}', $test->client->readLine());
		$this->assertSame('abcde', $test->client->readBytes(5));
		$this->assertSame(')', $test->client->readLine());
	}

	/**
	 * Connects a client to a child PHP process whose standard output is the server end of a socket pair.
	 * @return array{0: TEmailSocketConnection, 1: resource} the client and the process.
	 */
	private function childServer(string $code, float $replyTimeout = 0): array
	{
		[$client, $server] = TSocketStream::pair();
		$process = proc_open([PHP_BINARY, '-n', '-r', $code], [0 => ['pipe', 'r'], 1 => $server->getResource(), 2 => ['pipe', 'w']], $pipes);
		$server->close();
		$connection = new TEmailSocketConnection();
		$connection->setTimeout(1);
		$connection->setReplyTimeout($replyTimeout);
		$connection->attachStream($client, 'child.example:25');
		return [$connection, $process];
	}

	public function testLineLongerThanTheLimitThrows()
	{
		$max = TEmailSocketConnection::MAX_LINE_LENGTH;
		[$connection, $process] = $this->childServer('fwrite(STDOUT, str_repeat("x", ' . ($max - 3) . ') . "\r\n" . str_repeat("y", ' . $max . ') . "\r\n"); sleep(2);');
		try {
			$this->assertSame($max - 3, strlen($connection->readLine()), 'a line of MAX_LINE_LENGTH - 1 bytes with its CRLF is read');
			$this->expectException(TNetworkException::class);
			$connection->readLine();
		} finally {
			$connection->close();
			proc_terminate($process);
			proc_close($process);
		}
	}

	public function testReplyTimeoutEndsAServerThatSendsSlowly()
	{
		// Audit R14b (I-6): one byte every 0.8 s with Timeout 1 ran until PHP's own time limit.
		[$connection, $process] = $this->childServer('for ($i = 0; $i < 20; $i++) { fwrite(STDOUT, "2"); fflush(STDOUT); usleep(300000); } fwrite(STDOUT, "\r\n");', 1);
		$start = microtime(true);
		try {
			$connection->readLine();
			$this->fail('a reply that takes longer than the ReplyTimeout throws');
		} catch (TNetworkException $e) {
			$this->assertStringContainsString("'child.example:25' took longer than 1 seconds", $e->getMessage());
		} finally {
			$connection->close();
			proc_terminate($process);
			proc_close($process);
		}
		$this->assertLessThan(3, microtime(true) - $start);
	}

	public function testAWriteStartsANewReply()
	{
		$test = new TEmailTestServer();
		$test->client->setReplyTimeout(1);
		$test->reply('220 ready');
		$this->assertSame('220 ready', $test->client->readLine());
		usleep(1100000);
		$test->client->writeLine('NOOP');
		$test->reply('250 ok');
		$this->assertSame('250 ok', $test->client->readLine(), 'the deadline of a reply starts with its first read after a write');
	}

	public function testStartTlsRefusesUnreadPlaintext()
	{
		// Audit R10, R11 (ADV-3): bytes sent before the handshake were read as TLS data.
		$test = new TEmailTestServer();
		$test->reply('220 go ahead', '250 INJECTED');
		$this->assertSame('220 go ahead', $test->client->readLine());
		try {
			$test->client->startTls();
			$this->fail('unread plaintext stops STARTTLS');
		} catch (TNetworkException $e) {
			$this->assertStringContainsString("'test.example:25' sent data before the TLS handshake", $e->getMessage());
		}
		$this->assertSame(0, $test->tlsStarts);
		$this->assertFalse($test->client->getIsOpen());
		$this->assertFalse($test->client->getIsEncrypted());
	}
}
