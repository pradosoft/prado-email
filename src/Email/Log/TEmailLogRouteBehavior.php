<?php

/**
 * TEmailLogRouteBehavior class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Log;

use Prado\Email\TEmailMessage;
use Prado\Email\TEmailModule;
use Prado\Email\TEmailStatus;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TLogException;
use Prado\TPropertyValue;
use Prado\Util\Log\TEmailLogRoute;
use Prado\Util\TBehavior;
use Prado\Util\TCallChain;

/**
 * TEmailLogRouteBehavior class.
 *
 * TEmailLogRouteBehavior sends the messages of a {@see TEmailLogRoute} through a
 * {@see TEmailModule} and its transport in place of the PHP mail() function.
 * {@see setEmailModuleID EmailModuleID} is the ID of the module.  The route's
 * SentFrom may be empty; the From of the module then applies.
 *
 * The behavior attaches to one route, or to every route by class:
 * <code>
 * <behavior name="emailLogs" Class="Prado\Email\Log\TEmailLogRouteBehavior"
 *     AttachToClass="Prado\Util\Log\TEmailLogRoute" EmailModuleID="mail" />
 * </code>
 * {@see TEmailModuleLogRoute} is a route with the behavior attached.
 *
 * | Dynamic event | Result |
 * |---|---|
 * | `dySendLogMessage` | sends one email to each address of the route and returns true |
 * | `dyRequireSentFrom` | returns false, so the route needs no SentFrom |
 *
 * The route raises both events from PRADO 4.4.0.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailLogRouteBehavior extends TBehavior
{
	/** @var string the ID of the email module that sends the messages. */
	private string $_emailModuleID = '';

	/**
	 * Sends the log text to each address of the route through the email module.  The
	 * text is a placeholder value, so "{{...}}" in a log message stays as it is.  A
	 * message that an earlier handler sent is not sent again.
	 * @param bool $sent whether the message is sent.
	 * @param string $message the log text.
	 * @param TCallChain $chain the chain of the dynamic event.
	 * @throws TLogException when an email fails.
	 * @return bool true; the message is sent.
	 */
	public function dySendLogMessage($sent, $message, TCallChain $chain)
	{
		if (!$sent) {
			$this->sendLogMessage((string) $message);
		}
		return $chain->dySendLogMessage(true, $message);
	}

	/**
	 * Lifts the SentFrom requirement of the route, since the module has a From.
	 * @param bool $required whether the route requires a SentFrom.
	 * @param TCallChain $chain the chain of the dynamic event.
	 * @return bool false; the route needs no SentFrom.
	 */
	public function dyRequireSentFrom($required, TCallChain $chain)
	{
		return $chain->dyRequireSentFrom(false);
	}

	/**
	 * Sends the log text to each address of the route through the email module.
	 * @param string $message the log text.
	 * @throws TLogException when an email fails.
	 */
	protected function sendLogMessage(string $message): void
	{
		$route = $this->getOwner();
		if (!($route instanceof TEmailLogRoute)) {
			return;
		}
		$module = $this->getEmailModule();
		foreach ($route->getEmails() as $address) {
			$email = new TEmailMessage();
			$email->setTo($address);
			$email->setFrom($route->getSentFrom());
			$email->setSubject($route->getSubject());
			$email->setText('{{{LOG}}}');
			$email->setData(['LOG' => $message]);
			if ($module->sendEmail($email) === TEmailStatus::Failed) {
				throw new TLogException('emaillogroute_mail_failed', $address);
			}
		}
	}

	/**
	 * @throws TConfigurationException when the EmailModuleID is not the ID of a TEmailModule.
	 * @return TEmailModule the email module that sends the messages.
	 */
	protected function getEmailModule(): TEmailModule
	{
		$module = $this->getApplication()->getModule($this->_emailModuleID);
		if (!($module instanceof TEmailModule)) {
			throw new TConfigurationException('emaillogroute_emailmoduleid_invalid', $this->_emailModuleID);
		}
		return $module;
	}

	/**
	 * @return string the ID of the email module that sends the messages. Defaults to ''.
	 */
	public function getEmailModuleID(): string
	{
		return $this->_emailModuleID;
	}

	/**
	 * @param string $value the ID of the {@see TEmailModule} that sends the messages.
	 */
	public function setEmailModuleID($value)
	{
		$this->_emailModuleID = TPropertyValue::ensureString($value);
	}
}
