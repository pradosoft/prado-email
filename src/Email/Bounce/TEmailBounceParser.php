<?php

/**
 * TEmailBounceParser class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Bounce;

/**
 * TEmailBounceParser class.
 *
 * TEmailBounceParser reads the failed and delayed recipients from a bounce message.
 *
 * - A delivery status notification (RFC 3464, `multipart/report`) gives one
 *   {@see TEmailBounce} per recipient whose Action is "failed" or "delayed".
 * - A message without a DSN part that has an X-Failed-Recipients header gives one
 *   bounce per listed address.  The status is the first enhanced status code in the
 *   body, or 5.0.0.
 * - A message with neither whose body begins as a qmail-send bounce does
 *   (https://cr.yp.to/proto/qsbmf.txt) gives one bounce per failure paragraph.
 * - Any other message gives no bounces.
 *
 * {@see parseComplaint} reads a spam complaint from the report of a feedback loop
 * (RFC 5965, `message/feedback-report`), which providers send to the same mailbox.
 *
 * The original Message-ID comes from, in order: the DSN's X-Original-Message-ID, the
 * Message-ID of the returned headers (`text/rfc822-headers` or `message/rfc822`), and
 * the bounce's In-Reply-To or References header.
 *
 * Anyone can send a message to the bounce address, so the parser bounds its work.
 * It scans the message by offsets without copying its parts, and it decodes only the
 * first delivery-status part, the first feedback report, and the first returned headers.
 *
 * | Limit | Value | Past it |
 * |---|---|---|
 * | {@see MAX_PARTS} | MIME parts read | the rest of the message is not read |
 * | {@see MAX_DEPTH} | multipart nesting | a deeper multipart is not read |
 * | {@see MAX_RECIPIENTS} | bounces from one message, each recipient once | the rest are dropped |
 *
 * A DSN has two or three parts and names few recipients, so a genuine bounce is
 * within the limits.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailBounceParser
{
	/** DSN actions that are bounces. */
	public const BOUNCE_ACTIONS = ['failed', 'delayed'];

	/** The most MIME parts read from one message. */
	public const MAX_PARTS = 100;

	/** The deepest multipart nesting read; the message itself is depth 0. */
	public const MAX_DEPTH = 5;

	/** The most bounces read from one message. */
	public const MAX_RECIPIENTS = 100;

	/** What the body of a qmail-send bounce begins with. */
	protected const QMAIL_INTRODUCTION = 'Hi. This is the';

	/** The content types of a delivery-status part. */
	protected const STATUS_TYPES = ['message/delivery-status', 'message/global-delivery-status'];

	/** The content type of a feedback report. */
	protected const FEEDBACK_TYPE = 'message/feedback-report';

	/** The feedback type that is a spam complaint. */
	protected const COMPLAINT_TYPE = 'abuse';

	/** The content types of a part that returns the headers of the original message. */
	protected const RETURNED_TYPES = ['text/rfc822-headers', 'message/rfc822', 'message/global', 'message/global-headers'];

	/**
	 * Parses a raw message.
	 * @param string $message the raw RFC 5322 message, headers and body.
	 * @return TEmailBounce[] the bounced recipients; empty when the message is not a bounce.
	 */
	public function parse(string $message): array
	{
		$message = str_replace(["\r\n", "\r"], "\n", $message);
		$end = strlen($message);
		[$headers, $bodyStart] = static::readHeaders($message, 0, $end);
		$found = ['status' => null, 'feedback' => null, 'returned' => null];
		$count = 0;
		$this->findParts($message, $headers, $bodyStart, $end, 0, $found, $count);
		$originalId = (string) ($found['returned']['message-id'][0] ?? '');
		if ($originalId === '') {
			$originalId = $this->getReplyMessageId($headers);
		}
		if ($found['status'] !== null) {
			return $this->parseDeliveryStatus($found['status'], $originalId);
		}
		$body = (string) substr($message, $bodyStart);
		return $this->parseFailedRecipients($headers, $body, $originalId) ?: $this->parseQmailBounce($headers, $body, $originalId);
	}

	/**
	 * Reads a raw message as the feedback report of a spam complaint (RFC 5965).  A
	 * report of another feedback type, such as "not-spam", is not a complaint.
	 * @param string $message the raw RFC 5322 message, headers and body.
	 * @return ?TEmailComplaint the complaint, null when the message is not one.
	 */
	public function parseComplaint(string $message): ?TEmailComplaint
	{
		$message = str_replace(["\r\n", "\r"], "\n", $message);
		$end = strlen($message);
		[$headers, $bodyStart] = static::readHeaders($message, 0, $end);
		$found = ['status' => null, 'feedback' => null, 'returned' => null];
		$count = 0;
		$this->findParts($message, $headers, $bodyStart, $end, 0, $found, $count);
		if ($found['feedback'] === null) {
			return null;
		}
		$fields = static::parseHeaders($found['feedback']);
		if (strtolower($fields['feedback-type'][0] ?? '') !== static::COMPLAINT_TYPE) {
			return null;
		}
		$recipients = array_map([static::class, 'stripAddressType'], array_slice($fields['original-rcpt-to'] ?? [], 0, static::MAX_RECIPIENTS));
		return new TEmailComplaint(
			array_values(array_unique(array_filter($recipients, fn (string $recipient) => $recipient !== ''))),
			(string) ($found['returned']['message-id'][0] ?? '')
		);
	}

	/**
	 * Finds the first delivery-status part, feedback report, and returned headers in an
	 * entity of the message, within {@see MAX_PARTS} and {@see MAX_DEPTH}.
	 * @param string $message the whole message with "\n" line endings.
	 * @param array $headers the headers of the entity.
	 * @param int $start the offset of the body of the entity.
	 * @param int $end the offset after the body of the entity.
	 * @param int $depth the nesting depth of the entity.
	 * @param array $found the "status" and "feedback" contents and the "returned" headers found so far, by reference.
	 * @param int $count the number of parts read so far, by reference.
	 */
	protected function findParts(string $message, array $headers, int $start, int $end, int $depth, array &$found, int &$count): void
	{
		$contentType = (string) ($headers['content-type'][0] ?? 'text/plain');
		$type = strtolower(trim(explode(';', $contentType)[0]));
		$boundary = static::getHeaderParameter($contentType, 'boundary');
		if (str_starts_with($type, 'multipart/') && $boundary !== null && $boundary !== '') {
			if ($depth < static::MAX_DEPTH) {
				$this->findMultipartParts($message, "\n--" . $boundary, $start, $end, $depth, $found, $count);
			}
			return;
		}
		if ($found['status'] === null && in_array($type, static::STATUS_TYPES, true)) {
			$found['status'] = static::decodeContent((string) substr($message, $start, $end - $start), (string) ($headers['content-transfer-encoding'][0] ?? ''));
		} elseif ($found['feedback'] === null && $type === static::FEEDBACK_TYPE) {
			$found['feedback'] = static::decodeContent((string) substr($message, $start, $end - $start), (string) ($headers['content-transfer-encoding'][0] ?? ''));
		} elseif ($found['returned'] === null && in_array($type, static::RETURNED_TYPES, true)) {
			$content = static::decodeContent((string) substr($message, $start, $end - $start), (string) ($headers['content-transfer-encoding'][0] ?? ''));
			$found['returned'] = static::readHeaders($content, 0, strlen($content))[0];
		}
	}

	/**
	 * Reads the parts of a multipart body.
	 * @param string $message the whole message with "\n" line endings.
	 * @param string $delimiter the line break and "--" and the boundary.
	 * @param int $start the offset of the multipart body.
	 * @param int $end the offset after the multipart body.
	 * @param int $depth the nesting depth of the multipart.
	 * @param array $found the parts found so far, by reference.
	 * @param int $count the number of parts read so far, by reference.
	 */
	protected function findMultipartParts(string $message, string $delimiter, int $start, int $end, int $depth, array &$found, int &$count): void
	{
		$length = strlen($delimiter);
		$pos = strpos($message, $delimiter, max(0, $start - 1));
		while ($pos !== false && $pos + $length <= $end && $count < static::MAX_PARTS) {
			if (substr($message, $pos + $length, 2) === '--') {
				return;
			}
			$lineEnd = strpos($message, "\n", $pos + $length);
			if ($lineEnd === false || $lineEnd >= $end) {
				return;
			}
			$next = strpos($message, $delimiter, $lineEnd);
			$partEnd = ($next === false || $next > $end) ? $end : $next;
			$count++;
			[$partHeaders, $bodyStart] = static::readHeaders($message, $lineEnd + 1, $partEnd);
			$this->findParts($message, $partHeaders, $bodyStart, $partEnd, $depth + 1, $found, $count);
			if ($found['status'] !== null && $found['returned'] !== null) {
				return;
			}
			$pos = $partEnd === $end ? false : $next;
		}
	}

	/**
	 * Reads the headers of an entity of a message, up to its first blank line.
	 * @param string $message the message with "\n" line endings.
	 * @param int $start the offset of the entity.
	 * @param int $end the offset after the entity.
	 * @return array{0: array, 1: int} the headers, lowercased names to lists of values, and the offset of the body.
	 */
	protected static function readHeaders(string $message, int $start, int $end): array
	{
		if ($start >= $end || $message[$start] === "\n") {
			return [[], min($start + 1, $end)];
		}
		$pos = strpos($message, "\n\n", $start);
		if ($pos === false || $pos >= $end) {
			return [static::parseHeaders((string) substr($message, $start, $end - $start)), $end];
		}
		return [static::parseHeaders((string) substr($message, $start, $pos - $start)), $pos + 2];
	}

	/**
	 * Reads the recipient blocks of a message/delivery-status part, at most
	 * {@see MAX_RECIPIENTS}, each recipient once.
	 * @param string $status the decoded delivery-status content.
	 * @param string $originalId the Message-ID found outside the DSN.
	 * @return TEmailBounce[] the failed and delayed recipients.
	 */
	protected function parseDeliveryStatus(string $status, string $originalId): array
	{
		$limit = static::MAX_RECIPIENTS + 1;
		$blocks = preg_split('/\n\s*\n/', trim($status), $limit + 1);
		if (count($blocks) > $limit) {
			array_pop($blocks);
		}
		$perMessage = static::parseHeaders($blocks[0] ?? '');
		if (!isset($perMessage['action']) && !isset($perMessage['final-recipient'])) {
			array_shift($blocks);
		}
		$originalId = (string) ($perMessage['x-original-message-id'][0] ?? $originalId);
		$bounces = [];
		foreach ($blocks as $block) {
			if (count($bounces) >= static::MAX_RECIPIENTS) {
				break;
			}
			$fields = static::parseHeaders($block);
			$action = strtolower(trim((string) ($fields['action'][0] ?? '')));
			if (!in_array($action, self::BOUNCE_ACTIONS, true)) {
				continue;
			}
			$recipient = static::stripAddressType((string) ($fields['final-recipient'][0] ?? $fields['original-recipient'][0] ?? ''));
			$original = static::stripAddressType((string) ($fields['original-recipient'][0] ?? ''));
			$key = strtolower($recipient . "\n" . $original);
			if ($recipient === '' || isset($bounces[$key])) {
				continue;
			}
			$code = preg_match('/\b([245]\.\d{1,3}\.\d{1,3})\b/', (string) ($fields['status'][0] ?? ''), $m) ? $m[1] : ($action === 'delayed' ? '4.0.0' : '5.0.0');
			$bounces[$key] = new TEmailBounce(
				$recipient,
				$action,
				$code,
				static::stripAddressType((string) ($fields['diagnostic-code'][0] ?? '')),
				$originalId,
				static::stripAddressType((string) ($fields['remote-mta'][0] ?? '')),
				$original
			);
		}
		return array_values($bounces);
	}

	/**
	 * Reads a non-DSN bounce that lists its recipients in X-Failed-Recipients.
	 * @param array $headers the message headers.
	 * @param string $body the message body.
	 * @param string $originalId the Message-ID found in the message.
	 * @return TEmailBounce[] the failed recipients.
	 */
	protected function parseFailedRecipients(array $headers, string $body, string $originalId): array
	{
		$list = implode(',', $headers['x-failed-recipients'] ?? []);
		$items = explode(',', $list, static::MAX_RECIPIENTS + 1);
		if (count($items) > static::MAX_RECIPIENTS) {
			array_pop($items);
		}
		$recipients = array_values(array_unique(array_filter(array_map('trim', $items))));
		if (!$recipients) {
			return [];
		}
		$code = preg_match('/\b([45]\.\d{1,3}\.\d{1,3})\b/', $body, $m) ? $m[1] : '5.0.0';
		$diagnostic = preg_match('/^.*\b' . preg_quote($code, '/') . '\b.*$/m', $body, $m) ? trim($m[0]) : '';
		if ($originalId === '' && preg_match('/^Message-ID:\s*(<[^>]+>)/mi', $body, $m)) {
			$originalId = $m[1];
		}
		$bounces = [];
		foreach ($recipients as $recipient) {
			$bounces[] = new TEmailBounce($recipient, $code[0] === '4' ? 'delayed' : 'failed', $code, $diagnostic, $originalId);
		}
		return $bounces;
	}

	/**
	 * Reads a plain-text bounce in the qmail-send bounce message format.  Its body is an
	 * introduction, a paragraph per failed recipient that begins with "<address>:", a
	 * paragraph that begins with "-", and the original message.
	 * @param array $headers the message headers.
	 * @param string $body the message body.
	 * @param string $originalId the Message-ID found in the headers.
	 * @return TEmailBounce[] the failed recipients; empty when the body has another format.
	 */
	protected function parseQmailBounce(array $headers, string $body, string $originalId): array
	{
		$body = ltrim(static::decodeContent($body, (string) ($headers['content-transfer-encoding'][0] ?? '')), "\n");
		if (!str_starts_with($body, static::QMAIL_INTRODUCTION)) {
			return [];
		}
		$failures = [];
		$end = strlen($body);
		$pos = strpos($body, "\n\n");
		while ($pos !== false && ($start = $pos + 2) < $end) {
			$pos = strpos($body, "\n\n", $start);
			if ($body[$start] === '-') {
				$returned = $pos === false ? [] : static::readHeaders($body, $pos + 2, $end)[0];
				$originalId = (string) ($returned['message-id'][0] ?? $originalId);
				break;
			}
			$paragraph = (string) substr($body, $start, ($pos === false ? $end : $pos) - $start);
			if (count($failures) < static::MAX_RECIPIENTS && preg_match('/^<([^\n]+)>:[ \t]*(?:\n(.*))?$/s', $paragraph, $m)) {
				$failures[strtolower($m[1])] ??= [$m[1], trim($m[2] ?? '')];
			}
		}
		$bounces = [];
		foreach ($failures as [$recipient, $diagnostic]) {
			$bounces[] = new TEmailBounce($recipient, 'failed', static::findStatus($diagnostic), $diagnostic, $originalId);
		}
		return $bounces;
	}

	/**
	 * Finds the status in the free text of a failure: its enhanced status code, or the
	 * class of its SMTP reply code.  A part of an IP address is not a status.
	 * @param string $text the text.
	 * @return string the enhanced status code, 5.0.0 when the text has none.
	 */
	protected static function findStatus(string $text): string
	{
		if (preg_match('/(?<![\d.])[45]\.\d{1,3}\.\d{1,3}(?!\.?\d)/', $text, $m)) {
			return $m[0];
		}
		return preg_match('/(?<![\d.])([45])[0-5]\d[ -]/', $text, $m) ? $m[1] . '.0.0' : '5.0.0';
	}

	/**
	 * @param array $headers the message headers.
	 * @return string the In-Reply-To Message-ID, or the last References Message-ID, or empty.
	 */
	protected function getReplyMessageId(array $headers): string
	{
		if (($id = trim((string) ($headers['in-reply-to'][0] ?? ''))) !== '') {
			return $id;
		}
		if (preg_match_all('/<[^>]+>/', (string) ($headers['references'][0] ?? ''), $m)) {
			return end($m[0]);
		}
		return '';
	}

	/**
	 * Splits a message into headers and body at the first blank line.
	 * @param string $message the message with "\n" line endings.
	 * @return array [headers, body]; headers are lowercased names to lists of values.
	 */
	public static function splitMessage(string $message): array
	{
		$message = ltrim($message, "\n");
		$pos = strpos($message, "\n\n");
		if ($pos === false) {
			return [static::parseHeaders($message), ''];
		}
		return [static::parseHeaders(substr($message, 0, $pos)), substr($message, $pos + 2)];
	}

	/**
	 * Parses a header block, joining folded lines.
	 * @param string $block the header lines.
	 * @return array lowercased header names to lists of values.
	 */
	public static function parseHeaders(string $block): array
	{
		$block = preg_replace('/\n[ \t]+/', ' ', str_replace(["\r\n", "\r"], "\n", $block));
		$headers = [];
		foreach (explode("\n", $block) as $line) {
			if (($colon = strpos($line, ':')) !== false && $colon > 0) {
				$headers[strtolower(trim(substr($line, 0, $colon)))][] = trim(substr($line, $colon + 1));
			}
		}
		return $headers;
	}

	/**
	 * Splits a multipart body into its parts.
	 * @param string $body the multipart body.
	 * @param string $boundary the boundary parameter.
	 * @return string[] the parts, headers and body each.
	 */
	public static function splitMultipart(string $body, string $boundary): array
	{
		$delimiter = '--' . $boundary;
		$parts = [];
		$sections = explode("\n" . $delimiter, "\n" . $body);
		array_shift($sections);
		foreach ($sections as $section) {
			if (str_starts_with($section, '--')) {
				break;
			}
			$parts[] = (string) substr($section, (int) strpos($section . "\n", "\n") + 1);
		}
		return $parts;
	}

	/**
	 * @param string $value the header value, e.g. 'multipart/report; boundary="b"'.
	 * @param string $name the parameter name.
	 * @return ?string the parameter value, null when absent.
	 */
	public static function getHeaderParameter(string $value, string $name): ?string
	{
		if (preg_match('/;\s*' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|([^\s;]+))/i', $value, $m)) {
			return $m[1] !== '' ? $m[1] : ($m[2] ?? '');
		}
		return null;
	}

	/**
	 * @param string $content the encoded content.
	 * @param string $encoding the Content-Transfer-Encoding.
	 * @return string the decoded content.
	 */
	public static function decodeContent(string $content, string $encoding): string
	{
		return match (strtolower(trim($encoding))) {
			'base64' => (string) base64_decode(preg_replace('/\s+/', '', $content)),
			'quoted-printable' => quoted_printable_decode($content),
			default => $content,
		};
	}

	/**
	 * Removes the address or diagnostic type of a DSN field, e.g. "rfc822; a@b.c" becomes "a@b.c".
	 * @param string $value the field value.
	 * @return string the value without its type.
	 */
	public static function stripAddressType(string $value): string
	{
		$value = trim($value);
		if (preg_match('/^[\w-]+\s*;\s*(.*)$/s', $value, $m)) {
			$value = trim($m[1]);
		}
		return trim($value, '<> ');
	}
}
