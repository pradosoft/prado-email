<?php

/**
 * TEmailPublishStyle class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email\UI;

use Prado\Web\UI\TDocumentPublishStyle;

/**
 * TEmailPublishStyle class.
 *
 * TEmailPublishStyle is how a {@see TEmailBody} makes the files of its template,
 * such as images, reach the recipient.  It adds `Attachment` to the styles of
 * {@see TDocumentPublishStyle}.
 *
 * | Style | The file is |
 * |---|---|
 * | Url | published as a web asset and referenced by an absolute URL |
 * | Attachment | added to the email inline and referenced as "cid:..." |
 * | Embed | written into the HTML as a base64 data URI |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailPublishStyle extends TDocumentPublishStyle
{
	public const Attachment = 'Attachment';
}
