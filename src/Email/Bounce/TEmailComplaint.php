<?php

/**
 * TEmailComplaint class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Bounce;

/**
 * TEmailComplaint class.
 *
 * TEmailComplaint is a spam complaint about one email, read from the report of a mail
 * provider's feedback loop by {@see TEmailBounceParser::parseComplaint}.  Its fields
 * follow the Abuse Reporting Format (RFC 5965).
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailComplaint extends \Prado\TComponent
{
	/**
	 * @param string[] $recipients the addresses that the report names, empty when it names none.
	 * @param string $originalMessageId the Message-ID of the reported email, empty when unknown.
	 */
	public function __construct(
		private array $recipients = [],
		private string $originalMessageId = ''
	) {
		parent::__construct();
	}

	/**
	 * @return string[] the addresses that the report names; empty when the provider withholds them.
	 */
	public function getRecipients(): array
	{
		return $this->recipients;
	}

	/**
	 * @return string the Message-ID of the reported email, empty when unknown.
	 */
	public function getOriginalMessageId(): string
	{
		return $this->originalMessageId;
	}
}
