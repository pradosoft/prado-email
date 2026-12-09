<?php

use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\THttpException;

/**
 * Tests the package message files that composer.json's extra.prado.error-messages names:
 * config/messages.txt for the developer and config/visitor-messages.txt (with its
 * translations) for the visitor.
 *
 * The source throws exceptions by message code.  A code missing from the files surfaces as
 * the bare code, so these tests scan src/ for every thrown code and check it against them.
 */
class PackageMessagesTest extends PHPUnit\Framework\TestCase
{
	private const CONFIG = __DIR__ . '/../../config/';

	/**
	 * @param string $file the message file in config/.
	 * @return array<string,string> the code => message map of a message file.
	 */
	private static function readMessages(string $file): array
	{
		$messages = [];
		foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
			if (!str_contains($line, '=') || $line[0] === '#') {
				continue;
			}
			[$code, $message] = explode('=', $line, 2);
			$messages[trim($code)] = trim($message);
		}
		return $messages;
	}

	/**
	 * @return array<string,string> the code => message map of the package.
	 */
	private function messages(): array
	{
		return self::readMessages(self::CONFIG . 'messages.txt') + self::readMessages(self::CONFIG . 'visitor-messages.txt');
	}

	/**
	 * @return array<string,string> the code => message map of the framework.
	 */
	private function frameworkMessages(): array
	{
		return self::readMessages(__DIR__ . '/../../vendor/pradosoft/prado/framework/Exceptions/messages/messages.txt');
	}

	/**
	 * @return string the PHP source of src/.
	 */
	private function source(): string
	{
		$source = '';
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src'));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php') {
				$source .= file_get_contents($file->getPathname());
			}
		}
		return $source;
	}

	/**
	 * @return array<string,int> the code => argument count of every exception constructed in src/.
	 */
	private function thrownCodes(): array
	{
		$codes = [];
		preg_match_all("/new \\w*Exception\\((?:\\d+,\\s*)?'([a-z0-9_]+)'([^;]*)\\);/", $this->source(), $matches, PREG_SET_ORDER);
		foreach ($matches as [, $code, $args]) {
			$codes[$code] = max($codes[$code] ?? 0, substr_count($args, ','));
		}
		return $codes;
	}

	public function testSourceThrowsEmailCodes(): void
	{
		$codes = $this->thrownCodes();
		$this->assertArrayHasKey('emailmodule_from_required', $codes);
		$this->assertArrayHasKey('emailservice_email_unknown', $codes);
	}

	public function testEveryThrownCodeHasAMessage(): void
	{
		$messages = $this->messages() + $this->frameworkMessages();
		foreach (array_keys($this->thrownCodes()) as $code) {
			$this->assertArrayHasKey($code, $messages, "No message for thrown code {$code}");
			$this->assertNotSame('', $messages[$code], "Empty message for code {$code}");
		}
	}

	public function testEveryMessageIsUsed(): void
	{
		$source = $this->source();
		foreach (array_keys($this->messages()) as $code) {
			$this->assertStringContainsString("'{$code}'", $source, "Message code {$code} is not used in src/");
		}
	}

	public function testNoCodeIsInTheFrameworkFiles(): void
	{
		$framework = $this->frameworkMessages();
		foreach (array_keys($this->messages()) as $code) {
			$this->assertArrayNotHasKey($code, $framework, "Message code {$code} is also a framework code");
		}
	}

	public function testEveryPlaceholderHasAnArgument(): void
	{
		$messages = $this->messages();
		foreach ($this->thrownCodes() as $code => $argCount) {
			preg_match_all('/(?<!\')\{(\d+)\}/', $messages[$code] ?? '', $matches);
			foreach ($matches[1] as $index) {
				$this->assertLessThan($argCount, (int) $index, "Message {$code} uses {{$index}} but receives {$argCount} argument(s)");
			}
		}
	}

	public function testVisitorMessagesAreTranslated(): void
	{
		$codes = array_keys(self::readMessages(self::CONFIG . 'visitor-messages.txt'));
		$this->assertSame(['emailservice_email_forbidden', 'emailservice_email_unknown', 'emailservice_link_unknown'], $codes);
		foreach (['fr', 'id', 'zh'] as $lang) {
			$translated = self::readMessages(self::CONFIG . "visitor-messages-{$lang}.txt");
			$this->assertSame($codes, array_keys($translated), "visitor-messages-{$lang}.txt has the visitor codes");
		}
		$this->assertSame([], array_intersect($codes, array_keys(self::readMessages(self::CONFIG . 'messages.txt'))), 'a visitor code is in one file');
	}

	public function testComposerDeclaresTheMessageFiles(): void
	{
		$prado = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true)['extra']['prado'];
		$this->assertSame(['config/messages.txt', 'config/visitor-messages.txt'], $prado['error-messages']);
	}

	public function testMessageResolvesWithArguments(): void
	{
		$e = new TConfigurationException('emailmodule_storeid_invalid', 'mailstore');
		$this->assertSame("TEmailModule.StoreID 'mailstore' is not the ID of an IEmailStore module.", $e->getMessage());
		$e = new THttpException(404, 'emailservice_link_unknown');
		$this->assertSame('The link of the email is not found.', $e->getMessage());
	}
}
