<?php

namespace Prado\Test\Unit\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prado\Email\TEmailAlternative;
use Prado\Exceptions\TInvalidDataValueException;

class TEmailAlternativeTest extends TestCase
{
	public function testAccessors()
	{
		$alternative = new TEmailAlternative('BEGIN:VCALENDAR', 'text/calendar', ['method' => 'REQUEST', 'Charset' => 'UTF-8']);
		$this->assertSame('BEGIN:VCALENDAR', $alternative->getContent());
		$this->assertSame('text/calendar', $alternative->getType());
		$this->assertSame(['method' => 'REQUEST', 'Charset' => 'UTF-8'], $alternative->getParameters());
		$this->assertSame('REQUEST', $alternative->getParameter('METHOD'));
		$this->assertSame('UTF-8', $alternative->getParameter('charset'));
		$this->assertNull($alternative->getParameter('name'));
		$this->assertTrue($alternative->getIsText());
		$this->assertFalse((new TEmailAlternative('{}', 'application/ld+json'))->getIsText());
	}

	public function testContentType()
	{
		$this->assertSame('text/calendar; method=REQUEST; charset=UTF-8', (new TEmailAlternative('x', 'text/calendar', ['method' => 'REQUEST', 'charset' => 'UTF-8']))->getContentType('ISO-8859-1'));
		$this->assertSame('text/calendar; CHARSET=UTF-8', (new TEmailAlternative('x', 'text/calendar', ['CHARSET' => 'UTF-8']))->getContentType('ISO-8859-1'), 'the charset is written once');
		$this->assertSame('text/calendar; charset=ISO-8859-1', (new TEmailAlternative('x', 'text/calendar'))->getContentType('ISO-8859-1'));
		$this->assertSame('application/json', (new TEmailAlternative('x', 'application/json'))->getContentType());
	}

	public function testContentTypeQuotesValues()
	{
		$alternative = new TEmailAlternative('x', 'application/x-a', ['a' => 'two words', 'b' => 'q"\\', 'c' => '', 'd' => 'x; method=CANCEL', 'e*' => "UTF-8''%C3%BC", 'f' => 7]);
		$this->assertSame('application/x-a; a="two words"; b="q\\"\\\\"; c=""; d="x; method=CANCEL"; e*=UTF-8\'\'%C3%BC; f=7', $alternative->getContentType());
	}

	public function testArrayRoundTrip()
	{
		$array = (new TEmailAlternative("\x00\xFFbinary", 'application/x-bin', ['v' => '1']))->toArray();
		$this->assertSame(['type' => 'application/x-bin', 'parameters' => ['v' => '1'], 'data' => base64_encode("\x00\xFFbinary")], $array);
		$restored = TEmailAlternative::fromArray(json_decode(json_encode($array), true));
		$this->assertSame("\x00\xFFbinary", $restored->getContent());
		$this->assertSame($array, $restored->toArray());
	}

	public static function invalidArrayProvider(): array
	{
		return [
			'no data' => [['type' => 'text/calendar']],
			'data not base64' => [['type' => 'text/calendar', 'data' => '*']],
			'no type' => [['data' => '']],
			'injected parameter' => [['type' => 'text/calendar', 'data' => '', 'parameters' => ['a' => "b\r\nBcc: x@example.com"]]],
		];
	}

	#[DataProvider('invalidArrayProvider')]
	public function testInvalidArrayThrows(array $array)
	{
		$this->expectException(TInvalidDataValueException::class);
		TEmailAlternative::fromArray($array);
	}

	public static function invalidProvider(): array
	{
		$type = 'emailalternative_type_invalid';
		$parameter = 'emailalternative_parameter_invalid';
		$value = 'emailalternative_value_invalid';
		return [
			'type empty' => ['', [], $type],
			'type without subtype' => ['text', [], $type],
			'type with parameter' => ['text/calendar; method=REQUEST', [], $type],
			'type with CRLF' => ["text/calendar\r\nBcc: x@example.com", [], $type],
			'type with trailing LF' => ["text/calendar\n", [], $type],
			'type with NUL' => ["text/calendar\0", [], $type],
			'type non-ASCII' => ['text/cälendar', [], $type],
			'multipart type' => ['Multipart/mixed', [], $type],
			'message type' => ['message/rfc822', [], $type],
			'name empty' => ['text/calendar', ['' => 'x'], $parameter],
			'name with CRLF' => ['text/calendar', ["a\r\nBcc" => 'x'], $parameter],
			'name with trailing LF' => ['text/calendar', ["method\n" => 'x'], $parameter],
			'name with space' => ['text/calendar', ['a b' => 'x'], $parameter],
			'name with equals' => ['text/calendar', ['a=b' => 'x'], $parameter],
			'name with semicolon' => ['text/calendar', ['a;b' => 'x'], $parameter],
			'name non-ASCII' => ['text/calendar', ['ä' => 'x'], $parameter],
			'list instead of map' => ['text/calendar', ['REQUEST'], $parameter],
			'name twice' => ['text/calendar', ['method' => 'REQUEST', 'METHOD' => 'CANCEL'], $parameter],
			'value with CRLF' => ['text/calendar', ['method' => "REQUEST\r\nBcc: x@example.com"], $value],
			'value with CR' => ['text/calendar', ['method' => "REQUEST\rx"], $value],
			'value with trailing LF' => ['text/calendar', ['method' => "REQUEST\n"], $value],
			'value with NUL' => ['text/calendar', ['method' => "REQUEST\0"], $value],
			'value with tab' => ['text/calendar', ['method' => "a\tb"], $value],
			'value with DEL' => ['text/calendar', ['method' => "a\x7F"], $value],
			'value non-ASCII' => ['text/calendar', ['name' => 'Größe'], $value],
			'value array' => ['text/calendar', ['method' => ['REQUEST']], $value],
			'value null' => ['text/calendar', ['method' => null], $value],
		];
	}

	#[DataProvider('invalidProvider')]
	public function testInvalidThrows(string $type, array $parameters, string $code)
	{
		try {
			new TEmailAlternative('x', $type, $parameters);
			$this->fail('an invalid type or parameter throws');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame($code, $e->getErrorCode());
		}
	}
}
