<?php

namespace Prado\Test\Unit\Email\Bounce;

use PHPUnit\Framework\TestCase;
use Prado\Email\Bounce\TEmailBounce;
use Prado\Email\Bounce\TEmailBounceParser;
use Prado\Email\Bounce\TEmailComplaint;

class TEmailBounceParserTest extends TestCase
{
	private function dsn(string $action = 'failed', string $status = '5.1.1'): string
	{
		return "From: Mail Delivery Subsystem <mailer-daemon@googlemail.com>\r\n"
			. "To: sender@example.com\r\n"
			. "Subject: Delivery Status Notification (Failure)\r\n"
			. "In-Reply-To: <reply-id@example.com>\r\n"
			. "Content-Type: multipart/report; boundary=\"BOUND\"; report-type=delivery-status\r\n"
			. "\r\n"
			. "--BOUND\r\n"
			. "Content-Type: text/plain; charset=UTF-8\r\n"
			. "\r\n"
			. "Address not found.\r\n"
			. "--BOUND\r\n"
			. "Content-Type: message/delivery-status\r\n"
			. "\r\n"
			. "Reporting-MTA: dns; googlemail.com\r\n"
			. "X-Original-Message-ID: <abc123@example.com>\r\n"
			. "\r\n"
			. "Final-Recipient: rfc822; nobody@google.com\r\n"
			. "Action: {$action}\r\n"
			. "Status: {$status}\r\n"
			. "Remote-MTA: dns; mx.google.com\r\n"
			. "Diagnostic-Code: smtp; 550 5.1.1 The email account does not\r\n"
			. "    exist.\r\n"
			. "\r\n"
			. "Final-Recipient: rfc822; ok@google.com\r\n"
			. "Action: delivered\r\n"
			. "Status: 2.0.0\r\n"
			. "--BOUND\r\n"
			. "Content-Type: text/rfc822-headers\r\n"
			. "\r\n"
			. "Message-ID: <headers-id@example.com>\r\n"
			. "Subject: Hello\r\n"
			. "--BOUND--\r\n";
	}

	public function testParsesDeliveryStatusNotification()
	{
		$bounces = (new TEmailBounceParser())->parse($this->dsn());
		$this->assertCount(1, $bounces);
		$bounce = $bounces[0];
		$this->assertInstanceOf(TEmailBounce::class, $bounce);
		$this->assertSame('nobody@google.com', $bounce->getRecipient());
		$this->assertSame('failed', $bounce->getAction());
		$this->assertSame('5.1.1', $bounce->getStatus());
		$this->assertSame('550 5.1.1 The email account does not exist.', $bounce->getDiagnosticCode());
		$this->assertSame('<abc123@example.com>', $bounce->getOriginalMessageId());
		$this->assertSame('mx.google.com', $bounce->getRemoteMta());
		$this->assertTrue($bounce->getIsPermanent());
	}

	public function testDelayedIsTransient()
	{
		$bounces = (new TEmailBounceParser())->parse($this->dsn('delayed', '4.4.7'));
		$this->assertSame('delayed', $bounces[0]->getAction());
		$this->assertFalse($bounces[0]->getIsPermanent());
	}

	public function testOriginalIdFallsBackToReturnedHeaders()
	{
		$message = str_replace("X-Original-Message-ID: <abc123@example.com>\r\n", '', $this->dsn());
		$this->assertSame('<headers-id@example.com>', (new TEmailBounceParser())->parse($message)[0]->getOriginalMessageId());
	}

	public function testBase64DeliveryStatus()
	{
		$status = "Reporting-MTA: dns; mx.example.com\n\nFinal-Recipient: rfc822; gone@example.org\nAction: failed\nStatus: 5.2.1\n";
		$message = "Content-Type: multipart/report; boundary=b\n\n--b\nContent-Type: message/delivery-status\nContent-Transfer-Encoding: base64\n\n"
			. chunk_split(base64_encode($status)) . "--b--\n";
		$bounces = (new TEmailBounceParser())->parse($message);
		$this->assertSame('gone@example.org', $bounces[0]->getRecipient());
		$this->assertSame('5.2.1', $bounces[0]->getStatus());
	}

	public function testFailedRecipientsHeaderWithoutDsn()
	{
		$message = "From: postmaster@example.net\nX-Failed-Recipients: a@example.net, b@example.net\nIn-Reply-To: <orig@example.com>\n\nThe message could not be delivered.\n550 5.1.1 User unknown\n";
		$bounces = (new TEmailBounceParser())->parse($message);
		$this->assertCount(2, $bounces);
		$this->assertSame('b@example.net', $bounces[1]->getRecipient());
		$this->assertSame('5.1.1', $bounces[1]->getStatus());
		$this->assertSame('550 5.1.1 User unknown', $bounces[1]->getDiagnosticCode());
		$this->assertSame('<orig@example.com>', $bounces[1]->getOriginalMessageId());
	}

	public function testOriginalRecipientOfAForwardedEmail()
	{
		$parser = new TEmailBounceParser();
		$this->assertSame('', $parser->parse($this->dsn())[0]->getOriginalRecipient());
		$message = str_replace("Final-Recipient: rfc822; nobody@google.com\r\n", "Final-Recipient: rfc822; inner@forward.example\r\nOriginal-Recipient: rfc822;reader@example.net\r\n", $this->dsn());
		$bounce = $parser->parse($message)[0];
		$this->assertSame('inner@forward.example', $bounce->getRecipient());
		$this->assertSame('reader@example.net', $bounce->getOriginalRecipient());
	}

	public function testTwoRecipientsForwardedToOneAddress()
	{
		$status = "Reporting-MTA: dns; x\n\n";
		foreach (['ann@example.com', 'bob@example.com', 'ann@example.com'] as $original) {
			$status .= "Final-Recipient: rfc822; inner@forward.example\nOriginal-Recipient: rfc822; {$original}\nAction: failed\nStatus: 5.1.1\n\n";
		}
		$bounces = (new TEmailBounceParser())->parse("Content-Type: message/delivery-status\n\n" . $status);
		$this->assertSame(['ann@example.com', 'bob@example.com'], array_map(fn ($bounce) => $bounce->getOriginalRecipient(), $bounces));
	}

	private function qmail(string $failures): string
	{
		return "From: MAILER-DAEMON@mx.example.net\r\nSubject: failure notice\r\n\r\n"
			. str_replace("\n", "\r\n", "Hi. This is the qmail-send program at mx.example.net.\nI'm afraid I wasn't able to deliver your message to the following addresses.\n\n"
			. $failures . "--- Below this line is a copy of the message.\n\nReturn-Path: <news@example.com>\nMessage-ID: <m1@example.com>\nSubject: Hi\n\nBody\n\n<copied@example.net>:\n550 5.1.1 in the copy\n");
	}

	public function testQmailBounce()
	{
		$bounces = (new TEmailBounceParser())->parse($this->qmail("<ann@example.net>:\n5.9.10.22 does not like recipient.\nRemote host said: 550 5.1.1 User unknown\nGiving up on 5.9.10.22.\n\n"
			. "<bob@example.net>:\nSorry, no mailbox here by that name. (#5.1.2)\n\n<Ann@example.net>:\nagain\n\n"));
		$this->assertSame(['ann@example.net', 'bob@example.net'], array_map(fn ($bounce) => $bounce->getRecipient(), $bounces), 'the copy of the message is not read');
		$this->assertSame(['5.1.1', '5.1.2'], array_map(fn ($bounce) => $bounce->getStatus(), $bounces));
		$this->assertSame('<m1@example.com>', $bounces[1]->getOriginalMessageId());
		$this->assertSame('Sorry, no mailbox here by that name. (#5.1.2)', $bounces[1]->getDiagnosticCode());
		$this->assertTrue($bounces[0]->getIsPermanent());
	}

	public function testQmailStatus()
	{
		$statuses = [
			'Remote host said: 452 4.2.2 Mailbox full' => '4.2.2',
			'Remote host said: 452 Mailbox full' => '4.0.0',
			'Remote host said: 550-No such user' => '5.0.0',
			"Sorry, I couldn't find any host by that name." => '5.0.0',
			"4.2.2.1 does not like recipient.\nRemote host said: 554 refused" => '5.0.0',
		];
		foreach ($statuses as $text => $status) {
			$bounce = (new TEmailBounceParser())->parse($this->qmail("<ann@example.net>:\n{$text}\n\n"))[0];
			$this->assertSame($status, $bounce->getStatus(), $text);
			$this->assertSame($status[0] === '5', $bounce->getIsPermanent(), $text);
		}
	}

	public function testQmailBounceEdges()
	{
		$parser = new TEmailBounceParser();
		$many = '';
		for ($i = 0; $i < 500; $i++) {
			$many .= "<r{$i}@example.net>:\nno\n\n";
		}
		$bounces = $parser->parse($this->qmail($many));
		$this->assertCount(TEmailBounceParser::MAX_RECIPIENTS, $bounces);
		$this->assertSame('<m1@example.com>', $bounces[0]->getOriginalMessageId());
		$this->assertSame([], $parser->parse($this->qmail('')));
		$this->assertSame([], $parser->parse("Subject: help\n\nI got this:\n\nHi. This is the qmail-send program.\n\n<ann@example.net>:\n550 no\n"), 'a quoted bounce is not a bounce');
		$cut = $parser->parse("In-Reply-To: <m2@example.com>\n\nHi. This is the qmail-send program.\n\n<ann@example.net>:");
		$this->assertSame(['ann@example.net', '', '<m2@example.com>'], [$cut[0]->getRecipient(), $cut[0]->getDiagnosticCode(), $cut[0]->getOriginalMessageId()]);
	}

	public function testOrdinaryMessageIsNotABounce()
	{
		$this->assertSame([], (new TEmailBounceParser())->parse("From: a@b.c\nSubject: Hi\n\nHello\n"));
	}

	public function testHelpers()
	{
		$this->assertSame('b c', TEmailBounceParser::getHeaderParameter('multipart/mixed; boundary="b c"', 'boundary'));
		$this->assertSame('xyz', TEmailBounceParser::getHeaderParameter('multipart/mixed; Boundary=xyz; x=1', 'boundary'));
		$this->assertNull(TEmailBounceParser::getHeaderParameter('text/plain', 'boundary'));
		$this->assertSame('a@b.c', TEmailBounceParser::stripAddressType('rfc822; <a@b.c>'));
		$this->assertSame('caf=C3', TEmailBounceParser::decodeContent('caf=3DC3', 'quoted-printable'));
		$this->assertSame(['subject' => ['a b']], TEmailBounceParser::parseHeaders("Subject: a\n b"));
	}

	public function testIsPermanent()
	{
		$this->assertTrue((new TEmailBounce('a@b.c', 'failed', '5.0.0'))->getIsPermanent());
		$this->assertFalse((new TEmailBounce('a@b.c', 'failed', '4.2.2'))->getIsPermanent());
		$this->assertFalse((new TEmailBounce('a@b.c', 'delayed', '4.0.0'))->getIsPermanent());
		$this->assertTrue((new TEmailBounce('a@b.c', 'failed', ''))->getIsPermanent());
	}

	public function testManyPartsAreReadWithinTheLimit()
	{
		// Audit R03a (ADV-2): 524k empty parts took about 54 times the message in memory.
		$message = "Subject: x\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n" . str_repeat("--b\n\n", 200000)
			. "--b\nContent-Type: message/delivery-status\n\nFinal-Recipient: rfc822; late@example.com\nAction: failed\nStatus: 5.1.1\n\n--b--\n";
		memory_reset_peak_usage();
		$before = memory_get_usage();
		$this->assertSame([], (new TEmailBounceParser())->parse($message), 'a part after MAX_PARTS is not read');
		$this->assertLessThan(3 * strlen($message), memory_get_peak_usage() - $before, 'the parts are not copied');
	}

	public function testDeepNestingIsNotRead()
	{
		// Audit R03b (ADV-2): ten nested multiparts kept a copy of the message at each level.
		$inner = "Content-Type: message/delivery-status\n\nFinal-Recipient: rfc822; deep@example.com\nAction: failed\n";
		for ($level = 9; $level >= 0; $level--) {
			$inner = "Content-Type: multipart/mixed; boundary=\"b{$level}\"\n\n--b{$level}\n{$inner}\n--b{$level}--\n";
		}
		$this->assertSame([], (new TEmailBounceParser())->parse($inner));
		$shallow = "Content-Type: message/delivery-status\n\nFinal-Recipient: rfc822; near@example.com\nAction: failed\n";
		for ($level = TEmailBounceParser::MAX_DEPTH - 1; $level >= 0; $level--) {
			$shallow = "Content-Type: multipart/mixed; boundary=\"b{$level}\"\n\n--b{$level}\n{$shallow}\n--b{$level}--\n";
		}
		$this->assertSame(['near@example.com'], array_map(fn (TEmailBounce $b) => $b->getRecipient(), (new TEmailBounceParser())->parse($shallow)));
	}

	public function testRecipientBlocksAreLimitedAndDistinct()
	{
		// Audit R18 (ADV-2): 60k blocks each became a bounce and about six queries.
		$blocks = str_repeat("Final-Recipient: rfc822; r@example.org\nAction: failed\nStatus: 5.1.1\n\n", 5000);
		for ($i = 0; $i < 300; $i++) {
			$blocks .= "Final-Recipient: rfc822; r{$i}@example.org\nAction: failed\nStatus: 5.1.1\n\n";
		}
		$message = "Content-Type: multipart/report; boundary=\"R\"\n\n--R\nContent-Type: message/delivery-status\n\nReporting-MTA: dns; x\n\n"
			. $blocks . "--R\nContent-Type: text/rfc822-headers\n\nMessage-ID: <id@example.com>\n\n--R--\n";
		$bounces = (new TEmailBounceParser())->parse($message);
		$this->assertSame(['r@example.org'], array_map(fn (TEmailBounce $b) => $b->getRecipient(), $bounces), 'the blocks past MAX_RECIPIENTS are not read, and a recipient counts once');

		$distinct = "Content-Type: message/delivery-status\n\n";
		for ($i = 0; $i < 300; $i++) {
			$distinct .= "Final-Recipient: rfc822; r{$i}@example.org\nAction: failed\n\n";
		}
		$this->assertCount(TEmailBounceParser::MAX_RECIPIENTS, (new TEmailBounceParser())->parse($distinct));
	}

	public function testFailedRecipientsAreLimitedAndDistinct()
	{
		$list = implode(', ', array_merge(['a@example.com', 'a@example.com'], array_map(fn ($i) => "r{$i}@example.com", range(1, 300))));
		$bounces = (new TEmailBounceParser())->parse("X-Failed-Recipients: {$list}\n\nFailed.");
		$this->assertCount(TEmailBounceParser::MAX_RECIPIENTS - 1, $bounces);
		$this->assertSame('a@example.com', $bounces[0]->getRecipient());
		$this->assertSame('r1@example.com', $bounces[1]->getRecipient());
	}

	private function complaint(string $messageId, string $fields = "Original-Rcpt-To: <ann@example.com>\r\n", string $type = 'abuse'): string
	{
		return "From: fbl@provider.example\r\nContent-Type: multipart/report; report-type=feedback-report; boundary=\"b\"\r\n\r\n"
			. "--b\r\nContent-Type: text/plain\r\n\r\nAn abuse report.\r\n"
			. "--b\r\nContent-Type: message/feedback-report\r\n\r\nFeedback-Type: {$type}\r\nUser-Agent: Loop/1.0\r\nVersion: 1\r\n{$fields}"
			. "\r\n--b\r\nContent-Type: message/rfc822\r\n\r\nMessage-ID: <{$messageId}>\r\nSubject: Hello\r\n\r\nHi\r\n--b--\r\n";
	}

	public function testParsesAComplaint()
	{
		$parser = new TEmailBounceParser();
		$message = $this->complaint('m1@example.com', "Original-Rcpt-To: <Ann@example.com>\r\nOriginal-Rcpt-To: rfc822; bob@example.com\r\nOriginal-Rcpt-To: bob@example.com\r\n", 'Abuse');
		$complaint = $parser->parseComplaint($message);
		$this->assertInstanceOf(TEmailComplaint::class, $complaint);
		$this->assertSame(['Ann@example.com', 'bob@example.com'], $complaint->getRecipients());
		$this->assertSame('<m1@example.com>', $complaint->getOriginalMessageId());
		$this->assertSame([], $parser->parse($message), 'a complaint is not a bounce');
		$this->assertSame([], $parser->parseComplaint($this->complaint('m1@example.com', ''))->getRecipients());
	}

	public function testOtherReportsAreNotComplaints()
	{
		$parser = new TEmailBounceParser();
		foreach (['not-spam', 'fraud', 'virus', 'other', ''] as $type) {
			$this->assertNull($parser->parseComplaint($this->complaint('m1@example.com', '', $type)), "feedback type '{$type}'");
		}
		$this->assertNull($parser->parseComplaint($this->dsn()));
		$this->assertNull($parser->parseComplaint("Subject: hello\r\n\r\nFeedback-Type: abuse"));
	}

	public function testBase64ComplaintWithoutTheReturnedEmail()
	{
		$message = "Content-Type: multipart/report; boundary=b\n\n--b\nContent-Type: message/feedback-report\nContent-Transfer-Encoding: base64\n\n"
			. chunk_split(base64_encode("Feedback-Type: abuse\nOriginal-Rcpt-To: ann@example.com\n")) . "\n--b--\n";
		$complaint = (new TEmailBounceParser())->parseComplaint($message);
		$this->assertSame(['ann@example.com'], $complaint->getRecipients());
		$this->assertSame('', $complaint->getOriginalMessageId());
	}

	public function testComplaintRecipientsAreLimited()
	{
		$fields = '';
		for ($i = 0; $i < 500; $i++) {
			$fields .= "Original-Rcpt-To: r{$i}@example.com\r\n";
		}
		$this->assertCount(TEmailBounceParser::MAX_RECIPIENTS, (new TEmailBounceParser())->parseComplaint($this->complaint('m1@example.com', $fields))->getRecipients());
	}
}
