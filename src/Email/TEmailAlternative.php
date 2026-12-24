<?php

/**
 * TEmailAlternative class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-email
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Email;

use Prado\Exceptions\TInvalidDataValueException;

/**
 * TEmailAlternative class.
 *
 * TEmailAlternative is an immutable representation of the content of an email in
 * another format than plain text and HTML, such as a calendar invitation (RFC 6047).
 * {@see Mime\TEmailMimeBuilder} writes it into the `multipart/alternative` after the
 * Text and the Html.
 *
 * <code>
 * $email->addAlternative($ics, 'text/calendar', ['method' => 'REQUEST', 'charset' => 'UTF-8']);
 * </code>
 *
 * The parameters are written in the Content-Type in their order, and a value is quoted
 * when it needs to be.  A text type without a "charset" parameter gets the Charset of
 * the email.  The content is sent as given and is not converted to the charset.
 *
 * A parameter value is printable ASCII.  For other text, name the parameter with a
 * trailing "*" and encode the value as RFC 2231 defines: `['name*' => "UTF-8''Gr%C3%BC%C3%9Fe"]`.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TEmailAlternative
{
	/** The pattern of a MIME type without parameters (RFC 6838 section 4.2). */
	protected const TYPE_PATTERN = '/\A[a-z0-9][a-z0-9!#$&^_.+\-]{0,126}\/[a-z0-9][a-z0-9!#$&^_.+\-]{0,126}\z/i';

	/** The pattern of a token (RFC 2045 section 5.1): a parameter name, or a value that needs no quotes. */
	protected const TOKEN_PATTERN = '/\A[!#$%&\'*+\-.0-9A-Z^_`a-z{|}~]+\z/';

	/** @var array<string, string> the Content-Type parameters, value by name. */
	private array $_parameters = [];

	/**
	 * @param string $_content the content, in the charset of its "charset" parameter.
	 * @param string $_type the MIME type without parameters; not a "multipart" or "message" type, which take no transfer encoding.
	 * @param array<string, scalar|\Stringable> $parameters the Content-Type parameters, value by name.
	 * @throws TInvalidDataValueException when the type, a parameter name, or a parameter value is invalid.
	 */
	final public function __construct(
		private string $_content,
		private string $_type,
		array $parameters = []
	) {
		if (!preg_match(self::TYPE_PATTERN, $_type) || preg_match('/\A(?:multipart|message)\//i', $_type)) {
			throw new TInvalidDataValueException('emailalternative_type_invalid', $_type);
		}
		$names = [];
		foreach ($parameters as $name => $value) {
			$key = strtolower((string) $name);
			if (!is_string($name) || !preg_match(self::TOKEN_PATTERN, $name) || isset($names[$key])) {
				throw new TInvalidDataValueException('emailalternative_parameter_invalid', $name);
			}
			if (!(is_scalar($value) || $value instanceof \Stringable) || !preg_match('/\A[\x20-\x7E]*\z/', $value = (string) $value)) {
				throw new TInvalidDataValueException('emailalternative_value_invalid', $name);
			}
			$names[$key] = true;
			$this->_parameters[$name] = $value;
		}
	}

	/**
	 * Restores an alternative from the array of {@see toArray}.
	 * @param array $array the stored alternative.
	 * @throws TInvalidDataValueException when a stored value is invalid.
	 * @return static the alternative.
	 */
	public static function fromArray(array $array): static
	{
		$type = (string) ($array['type'] ?? '');
		$content = base64_decode((string) ($array['data'] ?? ''), true);
		if ($content === false || !isset($array['data'])) {
			throw new TInvalidDataValueException('emailalternative_content_invalid', $type);
		}
		return new static($content, $type, (array) ($array['parameters'] ?? []));
	}

	/**
	 * Converts the alternative to a JSON-safe array.  The content is base64 encoded.
	 * @return array the keys "type", "parameters", and "data".
	 */
	public function toArray(): array
	{
		return [
			'type' => $this->_type,
			'parameters' => $this->_parameters,
			'data' => base64_encode($this->_content),
		];
	}

	/**
	 * @return string the content.
	 */
	public function getContent(): string
	{
		return $this->_content;
	}

	/**
	 * @return string the MIME type without parameters.
	 */
	public function getType(): string
	{
		return $this->_type;
	}

	/**
	 * @return array<string, string> the Content-Type parameters, value by name.
	 */
	public function getParameters(): array
	{
		return $this->_parameters;
	}

	/**
	 * @param string $name the parameter name, in any case.
	 * @return ?string the value of the parameter, null when it is not set.
	 */
	public function getParameter(string $name): ?string
	{
		return array_change_key_case($this->_parameters)[strtolower($name)] ?? null;
	}

	/**
	 * @return bool whether the type is a "text" type.
	 */
	public function getIsText(): bool
	{
		return stripos($this->_type, 'text/') === 0;
	}

	/**
	 * Returns the Content-Type header value.
	 * @param string $charset the charset of a text type that has no "charset" parameter.
	 * @return string the type and its parameters, on one line.
	 */
	public function getContentType(string $charset = 'UTF-8'): string
	{
		$parameters = $this->_parameters;
		if ($this->getIsText() && $this->getParameter('charset') === null) {
			$parameters['charset'] = $charset;
		}
		$header = $this->_type;
		foreach ($parameters as $name => $value) {
			$header .= '; ' . $name . '=' . (preg_match(self::TOKEN_PATTERN, $value) ? $value : '"' . addcslashes($value, '"\\') . '"');
		}
		return $header;
	}
}
