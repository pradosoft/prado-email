<?php

/**
 * IEmailBody interface file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email;

/**
 * IEmailBody interface.
 *
 * IEmailBody produces the content of a {@see TEmailMessage}.  {@see TEmailMessage::render} calls
 * {@see renderEmail} once; the body sets the Html, and may set the Text, the
 * subject, files, and tracked links.  {@see UI\TEmailBody} renders a ".email" template.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
interface IEmailBody
{
	/**
	 * Renders the content into the email.
	 * @param TEmailMessage $email the email that receives the content.
	 */
	public function renderEmail(TEmailMessage $email): void;
}
