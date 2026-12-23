<?php

/**
 * TEmailSocketConnection class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Net;

use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TNetworkException;
use Prado\IO\Socket\TSocketStream;
use Prado\IO\TStreamMetadataKey;
use Prado\TPropertyValue;

/**
 * TEmailSocketConnection class.
 *
 * TEmailSocketConnection is the client connection of a line protocol such as SMTP
 * or IMAP, on a {@see TSocketStream}.  It opens the socket in plain text or TLS,
 * upgrades it with {@see startTls}, and reads and writes CRLF lines and counted bytes.
 *
 * Every failure is a {@see TNetworkException}: a refused connection, a failed TLS
 * handshake, a write that does not complete, and a read that times out or meets
 * the end of the stream.
 *
 * Two timeouts bound a read:
 *
 * | Timeout | Bounds |
 * |---|---|
 * | {@see setTimeout Timeout} | the connect, and each wait for data |
 * | {@see setReplyTimeout ReplyTimeout} | a whole reply: every read after a write, up to the next write |
 *
 * A server that sends a byte just within each Timeout ends at the ReplyTimeout.
 * The connection reads in chunks and keeps the bytes after a line for the next
 * read.  {@see startTls} fails when bytes that the server sent before the TLS
 * handshake are unread, since they are not protected by TLS (the CVE-2011-0411 class).
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailSocketConnection extends \Prado\TComponent
{
	/** The line ending of the protocol. */
	public const EOL = "\r\n";

	/** The longest line that {@see readLine} accepts, with its line ending, plus one. */
	public const MAX_LINE_LENGTH = 65536;

	/** The most bytes asked of the socket in one read. */
	public const READ_SIZE = 8192;

	/** The ReplyTimeout, as a multiple of the Timeout, when it is not set. */
	public const REPLY_TIMEOUT_FACTOR = 4;

	/** @var ?TSocketStream the open socket. */
	private ?TSocketStream $_stream = null;

	/** @var string the remote "host:port", for error messages. */
	private string $_remote = '';

	/** @var bool whether the connection is encrypted. */
	private bool $_encrypted = false;

	/** @var float the connect and read timeout in seconds. */
	private float $_timeout = 30.0;

	/** @var bool whether the server certificate is verified. */
	private bool $_verifyPeer = true;

	/** @var float the seconds a whole reply may take; 0 for {@see REPLY_TIMEOUT_FACTOR} times the Timeout. */
	private float $_replyTimeout = 0.0;

	/** @var string the bytes read from the socket and not yet returned. */
	private string $_buffer = '';

	/** @var ?float the microtime by which the current reply must be read, null until its first read. */
	private ?float $_deadline = null;

	/**
	 * Opens the connection, closing an open one first.
	 * @param string $host the host name or address.
	 * @param int $port the port.
	 * @param bool $tls whether the connection is TLS from the first byte.
	 * @throws TConfigurationException when TLS is asked for without the openssl extension.
	 * @throws TNetworkException when the connection fails.
	 */
	public function open(string $host, int $port, bool $tls = false): void
	{
		$this->close();
		if ($tls) {
			$this->ensureOpenSsl();
		}
		$verify = $this->getVerifyPeer();
		$context = stream_context_create(['ssl' => [
			'verify_peer' => $verify,
			'verify_peer_name' => $verify,
			'allow_self_signed' => !$verify,
			'peer_name' => $host,
			'SNI_enabled' => true,
		]]);
		$remote = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
		try {
			$stream = TSocketStream::connect(($tls ? 'tls' : 'tcp') . '://' . $remote, $this->getTimeout(), STREAM_CLIENT_CONNECT, $context);
		} catch (\Throwable $e) {
			throw new TNetworkException('emailconnection_connect_failed', $remote, rtrim($e->getMessage(), '.'));
		}
		$this->attachStream($stream, $remote, $tls);
	}

	/**
	 * Uses a connected socket as the connection.
	 * @param TSocketStream $stream the connected socket.
	 * @param string $remote the name of the remote end, for error messages.
	 * @param bool $encrypted whether the socket is encrypted.
	 */
	public function attachStream(TSocketStream $stream, string $remote = '', bool $encrypted = false): void
	{
		$this->_stream = $stream;
		$this->_remote = $remote;
		$this->_encrypted = $encrypted;
		$this->_buffer = '';
		$this->_deadline = null;
		$this->setStreamTimeout($stream, $this->getTimeout());
	}

	/**
	 * @param TSocketStream $stream the open socket.
	 * @param float $seconds the seconds one read waits for data.
	 */
	protected function setStreamTimeout(TSocketStream $stream, float $seconds): void
	{
		$stream->setTimeout((int) $seconds, (int) round(($seconds - (int) $seconds) * 1000000));
	}

	/**
	 * Upgrades the open connection to TLS.  Bytes that the server sent after its reply
	 * to STARTTLS and before the handshake would be read as if TLS protected them, so
	 * the connection is closed when any are unread.
	 * @throws TConfigurationException when the openssl extension is not loaded.
	 * @throws TNetworkException when plaintext is unread, the handshake fails, or the connection is closed.
	 */
	public function startTls(): void
	{
		$this->ensureOpenSsl();
		$stream = $this->getStream();
		if ($this->_buffer !== '' || (int) $stream->getMetadata(TStreamMetadataKey::UnreadBytes) > 0) {
			$this->close();
			throw new TNetworkException('emailconnection_starttls_plaintext', $this->_remote);
		}
		try {
			$enabled = $this->enableCrypto($stream);
		} catch (\Throwable $e) {
			$enabled = false;
		}
		if (!$enabled) {
			throw new TNetworkException('emailconnection_starttls_failed', $this->_remote);
		}
		$this->_encrypted = true;
	}

	/**
	 * @param TSocketStream $stream the open socket.
	 * @return bool whether the TLS handshake succeeded.
	 */
	protected function enableCrypto(TSocketStream $stream): bool
	{
		return $stream->enableCrypto(true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true;
	}

	/**
	 * @throws TConfigurationException when the openssl extension is not loaded.
	 */
	protected function ensureOpenSsl(): void
	{
		if (!extension_loaded('openssl')) {
			throw new TConfigurationException('emailconnection_openssl_required');
		}
	}

	/**
	 * Writes all the data.
	 * @param string $data the bytes to write.
	 * @throws TNetworkException when the write fails or the connection is closed.
	 */
	public function write(string $data): void
	{
		$stream = $this->getStream();
		$this->_deadline = null;
		try {
			while ($data !== '') {
				if (($written = $stream->write($data)) <= 0) {
					break;
				}
				$data = (string) substr($data, $written);
			}
		} catch (\Throwable $e) {
		}
		if ($data !== '') {
			throw new TNetworkException('emailconnection_write_failed', $this->_remote);
		}
	}

	/**
	 * Writes a line followed by CRLF.
	 * @param string $line the line without its ending.
	 * @throws TNetworkException when the write fails or the connection is closed.
	 */
	public function writeLine(string $line): void
	{
		$this->write($line . self::EOL);
	}

	/**
	 * Reads one line.
	 * @throws TNetworkException when the read times out, the reply passes its ReplyTimeout, the connection ends, or the line is longer than {@see MAX_LINE_LENGTH}.
	 * @return string the line without its ending.
	 */
	public function readLine(): string
	{
		$stream = $this->getStream();
		while (($pos = strpos($this->_buffer, "\n")) === false || $pos >= self::MAX_LINE_LENGTH - 1) {
			if (strlen($this->_buffer) >= self::MAX_LINE_LENGTH - 1) {
				throw new TNetworkException('emailconnection_read_failed', $this->_remote);
			}
			$this->_buffer .= $this->readChunk($stream, self::READ_SIZE);
		}
		$line = substr($this->_buffer, 0, $pos);
		$this->_buffer = (string) substr($this->_buffer, $pos + 1);
		return rtrim($line, "\r");
	}

	/**
	 * Reads an exact number of bytes.
	 * @param int $length the number of bytes.
	 * @throws TNetworkException when the read times out, the reply passes its ReplyTimeout, or the connection ends first.
	 * @return string the bytes.
	 */
	public function readBytes(int $length): string
	{
		$stream = $this->getStream();
		$data = (string) substr($this->_buffer, 0, $length);
		$this->_buffer = (string) substr($this->_buffer, strlen($data));
		while (strlen($data) < $length) {
			$data .= $this->readChunk($stream, min(self::READ_SIZE, $length - strlen($data)));
		}
		return $data;
	}

	/**
	 * Reads the bytes that the socket has, waiting at most the Timeout and no later
	 * than the deadline of the reply.  The first read after a write starts the deadline.
	 * @param TSocketStream $stream the open socket.
	 * @param int $length the most bytes to read.
	 * @throws TNetworkException when no byte arrives in time, the reply passes its ReplyTimeout, or the connection ends.
	 * @return string the bytes, at least one.
	 */
	protected function readChunk(TSocketStream $stream, int $length): string
	{
		$now = microtime(true);
		$this->_deadline ??= $now + $this->getReplyTimeout();
		$remaining = $this->_deadline - $now;
		if ($remaining <= 0) {
			throw new TNetworkException('emailconnection_reply_timeout', $this->_remote, $this->getReplyTimeout());
		}
		$wait = min($this->getTimeout(), $remaining);
		$this->setStreamTimeout($stream, $wait);
		try {
			$chunk = $stream->read($length);
		} catch (\Throwable $e) {
			$chunk = '';
		}
		if ($chunk === '') {
			if ($wait >= $remaining && ($this->getStreamTimedOut($stream) || microtime(true) >= $this->_deadline)) {
				throw new TNetworkException('emailconnection_reply_timeout', $this->_remote, $this->getReplyTimeout());
			}
			throw new TNetworkException('emailconnection_read_failed', $this->_remote);
		}
		return $chunk;
	}

	/**
	 * Tells whether the last read timed out.  A read that waits until the deadline can
	 * return a moment before the clock reaches it, so the stream reports the timeout.
	 * @param TSocketStream $stream the socket.
	 * @return bool whether the last read ended by its timeout.
	 */
	protected function getStreamTimedOut(TSocketStream $stream): bool
	{
		try {
			return $stream->getTimedOut();
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Closes the connection.  Closing a closed connection does nothing.
	 */
	public function close(): void
	{
		if ($this->_stream !== null) {
			try {
				$this->_stream->close();
			} catch (\Throwable $e) {
			}
			$this->_stream = null;
			$this->_encrypted = false;
		}
		$this->_buffer = '';
		$this->_deadline = null;
	}

	/**
	 * @throws TNetworkException when the connection is closed.
	 * @return TSocketStream the open socket.
	 */
	protected function getStream(): TSocketStream
	{
		if ($this->_stream === null) {
			throw new TNetworkException('emailconnection_closed');
		}
		return $this->_stream;
	}

	/**
	 * @return bool whether the connection is open.
	 */
	public function getIsOpen(): bool
	{
		return $this->_stream !== null;
	}

	/**
	 * @return bool whether the connection is encrypted.
	 */
	public function getIsEncrypted(): bool
	{
		return $this->_encrypted;
	}

	/**
	 * @return float the connect and read timeout in seconds. Defaults to 30.
	 */
	public function getTimeout(): float
	{
		return $this->_timeout;
	}

	/**
	 * @param float|string $value the connect and read timeout in seconds, at least 1; it applies to the next connection.
	 */
	public function setTimeout($value)
	{
		$this->_timeout = max(1.0, TPropertyValue::ensureFloat($value));
	}

	/**
	 * @return float the seconds a whole reply may take. Defaults to {@see REPLY_TIMEOUT_FACTOR} times the Timeout.
	 */
	public function getReplyTimeout(): float
	{
		return $this->_replyTimeout > 0 ? $this->_replyTimeout : self::REPLY_TIMEOUT_FACTOR * $this->getTimeout();
	}

	/**
	 * @param float|string $value the seconds a whole reply may take, from its first read; 0 for {@see REPLY_TIMEOUT_FACTOR} times the Timeout.
	 */
	public function setReplyTimeout($value)
	{
		$this->_replyTimeout = max(0.0, TPropertyValue::ensureFloat($value));
	}

	/**
	 * @return bool whether the server certificate is verified. Defaults to true.
	 */
	public function getVerifyPeer(): bool
	{
		return $this->_verifyPeer;
	}

	/**
	 * @param bool|string $value whether the server certificate is verified; it applies to the next connection.
	 */
	public function setVerifyPeer($value)
	{
		$this->_verifyPeer = TPropertyValue::ensureBoolean($value);
	}
}
