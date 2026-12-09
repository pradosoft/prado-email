<?php

/**
 * TEmailBodyTemplate class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\UI;

use Prado\Web\UI\TTemplate;

/**
 * TEmailBodyTemplate class.
 *
 * TEmailBodyTemplate is the parsed ".email" template of a {@see TEmailBody}.
 *
 * The template directive sets properties of the body and of its email.  A name
 * that starts with "Email." is a property of the {@see \Prado\Email\TEmailMessage}:
 *
 * <code>
 * <%@ MasterClass="Application.Layouts.EmailLayout" Email.Subject="Your order shipped" %>
 * </code>
 *
 * {@see getEmailDirective} returns the email properties, which
 * {@see \Prado\Email\TEmailModule::createEmail} applies when it creates the email,
 * so the application code that follows can replace them.  {@see getDirective}
 * returns the others, which the body applies when it renders.
 *
 * The files the template publishes with `<%~ file %>` follow the
 * {@see TEmailBody::getPublishStyle PublishStyle} of the body, through
 * {@see \Prado\Web\UI\TControl::publishFilePath()}.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailBodyTemplate extends TTemplate
{
	/** The prefix of a directive name that is a property of the email. */
	public const EMAIL_PREFIX = 'Email.';

	/**
	 * @return array the directive values of the body, by property name.
	 */
	public function getDirective()
	{
		return array_filter(parent::getDirective(), fn ($name) => !static::isEmailName($name), ARRAY_FILTER_USE_KEY);
	}

	/**
	 * @return array the directive values of the email, by property name without the "Email." prefix.
	 */
	public function getEmailDirective(): array
	{
		$directive = [];
		foreach (parent::getDirective() as $name => $value) {
			if (static::isEmailName($name)) {
				$directive[substr($name, strlen(self::EMAIL_PREFIX))] = $value;
			}
		}
		return $directive;
	}

	/**
	 * @param string $name the directive name.
	 * @return bool whether the name starts with "Email.", in any case.
	 */
	protected static function isEmailName(string $name): bool
	{
		return stripos($name, self::EMAIL_PREFIX) === 0;
	}
}
