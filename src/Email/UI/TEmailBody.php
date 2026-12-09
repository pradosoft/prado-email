<?php

/**
 * TEmailBody class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\UI;

use Prado\Email\IEmailBody;
use Prado\Email\TEmailMessage;
use Prado\Email\TEmailModule;
use Prado\TPropertyValue;
use Prado\Web\UI\TDocumentPage;

/**
 * TEmailBody class.
 *
 * TEmailBody renders the content of a {@see TEmailMessage} from a ".email" template.  It
 * is the base class of the email classes of an application:
 *
 * <code>
 * // Emails/Order/Shipped.php
 * class Shipped extends TEmailBody
 * {
 *     public function setOrder($order) { ... }
 *     public function onLoad($param) { parent::onLoad($param); $this->Items->DataSource = ...; }
 * }
 * </code>
 * <code>
 * <!-- Emails/Order/Shipped.email -->
 * <%@ MasterClass="Application.Layouts.EmailLayout" Email.Subject="Your order shipped" %>
 * <com:TContent ID="Main">Hello {{NAME}}, ...</com:TContent>
 * </code>
 *
 * A body is a {@see TDocumentPage}: it runs the page life cycle once without a
 * request, view state, or a page service, so it renders in a web request, a cron
 * task, and the shell alike.  A control that needs a postback or a callback cannot
 * be used in it.  The style sheets of the Theme and StyleSheetTheme are written into
 * the head, since a mail client does not load a linked style sheet.
 *
 * {@see getEmail} is the email being rendered; the body and its controls set the
 * subject, files, and tracked links on it.  {@see renderEmail} sets the Html of
 * the email, and the Text when the email has a ".text" file and no Text.
 *
 * | Property | Effect |
 * |---|---|
 * | {@see setPublishStyle PublishStyle} | how template files reach the recipient ({@see TEmailPublishStyle}); `Attachment` embeds the file as a related MIME part |
 * | {@see setAbsoluteUrl AbsoluteUrl} | the base of the asset URLs of the `Url` publish style |
 * | {@see setInlineStyles InlineStyles} | copies style sheet rules into style attributes; defaults to true |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailBody extends TDocumentPage implements IEmailBody
{
	/** @var ?TEmailMessage the email being rendered. */
	private ?TEmailMessage $_email = null;

	/** @var ?TEmailModule the module that created the body. */
	private ?TEmailModule $_emailModule = null;

	/** @var string the email path of the body. */
	private string $_emailPath = '';

	/** @var ?string the path of the plain-text file. */
	private ?string $_textFile = null;

	/**
	 * Turns on {@see setInlineStyles InlineStyles}, since a mail client applies few style sheets.
	 */
	public function __construct()
	{
		parent::__construct();
		$this->setInlineStyles(true);
	}

	/**
	 * Renders the template into the Html of the email, and sets the Text from the
	 * ".text" file when the email has no Text.  A body renders once.
	 * @param TEmailMessage $email the email that receives the content.
	 */
	public function renderEmail(TEmailMessage $email): void
	{
		$this->_email = $email;
		$this->renderDocument();
	}

	/**
	 * Sets the HTML on the email, and the Text from the ".text" file when the email has no Text.
	 * @param string $html the rendered HTML.
	 * @return string the HTML of the email.
	 */
	protected function processDocument(string $html): string
	{
		$html = parent::processDocument($html);
		$email = $this->getEmail();
		if ($html !== '') {
			$email->setHtml($html);
		}
		if ($email->getText() === null && $this->_textFile !== null && is_file($this->_textFile)) {
			$email->setText((string) file_get_contents($this->_textFile));
		}
		return $html;
	}

	/**
	 * @return TEmailMessage the email being rendered; a body used alone gets a new one.
	 */
	public function getEmail(): TEmailMessage
	{
		return $this->_email ??= new TEmailMessage();
	}

	/**
	 * @param TEmailMessage $email the email being rendered.
	 */
	public function setEmail(TEmailMessage $email)
	{
		$this->_email = $email;
	}

	/**
	 * @return ?TEmailModule the module that created the body, null for a body used alone.
	 */
	public function getEmailModule(): ?TEmailModule
	{
		return $this->_emailModule;
	}

	/**
	 * @param ?TEmailModule $module the module that created the body.
	 */
	public function setEmailModule(?TEmailModule $module)
	{
		$this->_emailModule = $module;
	}

	/**
	 * @return string the email path of the body, e.g. "Order.Shipped". Defaults to ''.
	 */
	public function getEmailPath(): string
	{
		return $this->_emailPath;
	}

	/**
	 * @param string $value the email path of the body.
	 */
	public function setEmailPath($value)
	{
		$this->_emailPath = TPropertyValue::ensureString($value);
	}

	/**
	 * @return ?string the path of the plain-text file, null when there is none.
	 */
	public function getTextFile(): ?string
	{
		return $this->_textFile;
	}

	/**
	 * @param ?string $value the path of the file that holds the plain text of the email.
	 */
	public function setTextFile($value)
	{
		$this->_textFile = ($value === null || $value === '') ? null : TPropertyValue::ensureString($value);
	}

	/**
	 * Publishes a file by a publish style.  `Attachment` embeds the file in the email
	 * and returns its "cid:" reference; the other styles are those of {@see TDocumentPage}.
	 * @param string $style the publish style.
	 * @param string $fullPath the absolute path of the file.
	 * @param bool $checkTimestamp whether a published file is republished when the source is newer.
	 * @return string an absolute URL, "cid:...", or a data URI.
	 */
	protected function publishDocumentFile(string $style, $fullPath, $checkTimestamp)
	{
		if ($style === TEmailPublishStyle::Attachment) {
			return 'cid:' . $this->getEmail()->embed($fullPath);
		}
		return parent::publishDocumentFile($style, $fullPath, $checkTimestamp);
	}

	/**
	 * @return string {@see TEmailPublishStyle}, which adds `Attachment`.
	 */
	protected function getPublishStyleClass(): string
	{
		return TEmailPublishStyle::class;
	}
}
