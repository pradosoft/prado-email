<?php

/**
 * IEmailTransport interface file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Transport;

use Prado\Email\TEmailMessage;

/**
 * IEmailTransport interface.
 *
 * IEmailTransport delivers a final {@see TEmailMessage} to a mail system.  {@see send}
 * returns when the mail system accepted the email and throws when it did not.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
interface IEmailTransport
{
	/**
	 * Delivers an email.
	 * @param TEmailMessage $email the final email.
	 * @throws TEmailTransportException when the mail system does not accept the email.
	 */
	public function send(TEmailMessage $email): void;

	/**
	 * Releases the connection that {@see send} keeps open between emails.
	 */
	public function close(): void;
}
