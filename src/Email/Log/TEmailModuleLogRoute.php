<?php

/**
 * TEmailModuleLogRoute class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Log;

use Prado\Util\Log\TEmailLogRoute;

/**
 * TEmailModuleLogRoute class.
 *
 * TEmailModuleLogRoute is a {@see TEmailLogRoute} that sends its messages through
 * the {@see \Prado\Email\TEmailModule} of {@see setEmailModuleID EmailModuleID}.
 * Setting the ID attaches a {@see TEmailLogRouteBehavior} named {@see BEHAVIOR_NAME}.
 * <code>
 * <module id="log" class="Prado\Util\Log\TLogRouter">
 *   <route class="Prado\Email\Log\TEmailModuleLogRoute" EmailModuleID="mail"
 *       Emails="admin@example.com" Levels="Error" />
 * </module>
 * </code>
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailModuleLogRoute extends TEmailLogRoute
{
	/** The name of the attached {@see TEmailLogRouteBehavior}. */
	public const BEHAVIOR_NAME = 'emailModule';

	/**
	 * @return string the ID of the email module that sends the messages. Defaults to ''.
	 */
	public function getEmailModuleID(): string
	{
		$behavior = $this->asa(self::BEHAVIOR_NAME);
		return $behavior instanceof TEmailLogRouteBehavior ? $behavior->getEmailModuleID() : '';
	}

	/**
	 * Attaches the {@see TEmailLogRouteBehavior} on the first call and sets its EmailModuleID.
	 * @param string $value the ID of the {@see \Prado\Email\TEmailModule} that sends the messages.
	 */
	public function setEmailModuleID($value)
	{
		$behavior = $this->asa(self::BEHAVIOR_NAME);
		if (!($behavior instanceof TEmailLogRouteBehavior)) {
			$behavior = new TEmailLogRouteBehavior();
			$this->attachBehavior(self::BEHAVIOR_NAME, $behavior);
		}
		$behavior->setEmailModuleID($value);
	}
}
