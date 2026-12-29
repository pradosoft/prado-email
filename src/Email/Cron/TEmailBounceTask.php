<?php

/**
 * TEmailBounceTask class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\Cron;

use Prado\Email\Mailbox\IEmailMailbox;
use Prado\Email\Mailbox\TImapMailbox;
use Prado\Exceptions\TConfigurationException;
use Prado\Prado;
use Prado\TPropertyValue;

/**
 * TEmailBounceTask class.
 *
 * TEmailBounceTask reads the unseen messages of the mailbox that receives
 * bounces, the Return-Path of the emails, and hands each to
 * {@see \Prado\Email\TEmailModule::processBounceMessage}.  A message that is not
 * a bounce goes to {@see \Prado\Email\TEmailModule::processComplaintMessage}, so the
 * mailbox can receive the reports of feedback loops too.  Any other message is ignored.
 *
 * Anyone can send to the bounce address, so one message must not stop the task.
 * Each message is marked seen before it is fetched and parsed, and a failure of one
 * message is logged with its UID and the task goes on with the next.  A message that
 * ends the process, such as one that exhausts the memory, stays seen, so the next run
 * does not meet it again.  A bounce that met a transient failure, such as a database
 * error, is not retried; the log names its UID, and clearing its \Seen flag retries it.
 * The mailbox fetches messages of at most {@see setMaxMessageSize MaxMessageSize}
 * bytes; a DSN with returned headers is a few kilobytes.
 * The mailbox is a {@see TImapMailbox}; {@see setMailboxClass MailboxClass} names
 * another {@see IEmailMailbox}.
 *
 * <code>
 * <job Name="emailbounce" Schedule="5,35 * * * *" Task="Prado\Email\Cron\TEmailBounceTask"
 *     ModuleId="email" Dsn="imaps://bounces%40example.com:password@imap.example.com/INBOX" />
 * </code>
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailBounceTask extends TEmailTask
{
	/** @var string the DSN of the bounce mailbox. */
	private string $_dsn = '';

	/** @var int the most messages per run. */
	private int $_limit = 100;

	/** @var string the class of the bounce mailbox. */
	private string $_mailboxClass = TImapMailbox::class;

	/** @var int the largest message, in bytes, that is fetched. */
	private int $_maxMessageSize = 1048576;

	/**
	 * Processes the unseen messages of the bounce mailbox.
	 * @param \Prado\Util\Cron\TCronModule $cronModule the cron module running the task.
	 */
	public function execute($cronModule)
	{
		$module = $this->getEmailModule();
		$mailbox = $this->createMailbox();
		$messages = $bounces = $complaints = $failed = 0;
		try {
			$mailbox->open();
			$ids = $mailbox->getUnseenMessageIds();
			if (($limit = $this->getLimit()) > 0) {
				$ids = array_slice($ids, 0, $limit);
			}
			foreach ($ids as $id) {
				try {
					$mailbox->markSeen($id);
					$message = $mailbox->fetchMessage($id);
					$recipients = count($module->processBounceMessage($message));
					$bounces += $recipients;
					if ($recipients === 0 && $module->processComplaintMessage($message) !== null) {
						$complaints++;
					}
					$messages++;
				} catch (\Throwable $e) {
					$failed++;
					Prado::warning('Bounce message ' . $id . ' is skipped: ' . $e->getMessage(), static::class);
				}
			}
		} finally {
			$mailbox->close();
		}
		$this->writeLine($cronModule, "Processed {$messages} messages with {$bounces} bounced recipients" . ($complaints ? " and {$complaints} spam complaints" : '') . ($failed ? ", skipped {$failed}" : ''));
	}

	/**
	 * Creates the bounce mailbox from the MailboxClass and gives it the Dsn.
	 * @throws TConfigurationException when the MailboxClass is not an IEmailMailbox.
	 * @return IEmailMailbox the bounce mailbox.
	 */
	protected function createMailbox(): IEmailMailbox
	{
		$mailbox = Prado::createComponent($this->getMailboxClass());
		if (!($mailbox instanceof IEmailMailbox)) {
			throw new TConfigurationException('emailbouncetask_mailboxclass_invalid', $this->getMailboxClass());
		}
		if (method_exists($mailbox, 'setDsn')) {
			$mailbox->setDsn($this->getDsn());
		}
		if (method_exists($mailbox, 'setMaxMessageSize')) {
			$mailbox->setMaxMessageSize($this->getMaxMessageSize());
		}
		return $mailbox;
	}

	/**
	 * @return string the class of the bounce mailbox. Defaults to {@see TImapMailbox}.
	 */
	public function getMailboxClass(): string
	{
		return $this->_mailboxClass;
	}

	/**
	 * @param string $value the class of the bounce mailbox, an {@see IEmailMailbox}; its "Dsn" property receives the Dsn.
	 */
	public function setMailboxClass($value)
	{
		$this->_mailboxClass = TPropertyValue::ensureString($value);
	}

	/**
	 * @return string the DSN of the bounce mailbox. Defaults to ''.
	 */
	public function getDsn(): string
	{
		return $this->_dsn;
	}

	/**
	 * @param string $value the DSN of the bounce mailbox, as {@see TImapMailbox::setDsn} reads it.
	 */
	public function setDsn($value)
	{
		$this->_dsn = TPropertyValue::ensureString($value);
	}

	/**
	 * @return int the largest message, in bytes, that the mailbox fetches. Defaults to 1 MiB.
	 */
	public function getMaxMessageSize(): int
	{
		return $this->_maxMessageSize;
	}

	/**
	 * @param int|string $value the largest message, in bytes, that the mailbox fetches; a larger one is skipped.
	 */
	public function setMaxMessageSize($value)
	{
		$this->_maxMessageSize = max(1, TPropertyValue::ensureInteger($value));
	}

	/**
	 * @return int the most messages per run; 0 for all. Defaults to 100.
	 */
	public function getLimit(): int
	{
		return $this->_limit;
	}

	/**
	 * @param int|string $value the most messages per run; 0 for all.
	 */
	public function setLimit($value)
	{
		$this->_limit = max(0, TPropertyValue::ensureInteger($value));
	}
}
