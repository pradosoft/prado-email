<?php

namespace Prado\Test\Unit\Email\Log;

use PHPUnit\Framework\TestCase;
use Prado\Email\Log\TEmailLogRouteBehavior;
use Prado\Email\Log\TEmailModuleLogRoute;
use Prado\Email\TEmailModule;
use Prado\Email\Transport\TEmailTransportException;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TLogException;
use Prado\Test\Unit\Email\TEmailModuleCleanupTrait;
use Prado\Test\Unit\Email\Transport\TCaptureTransport;
use Prado\Test\Unit\Harness\TTestApplication;
use Prado\Util\Log\TEmailLogRoute;
use Prado\Util\Log\TLogger;

/**
 * Records the mail() calls of a route and runs its processLogs().
 */
trait TEmailLogRouteBehaviorTestRecording
{
	public array $sent = [];

	protected function sendMail(string $email, string $subject, string $message, string $headers): bool
	{
		$this->sent[] = [$email, $subject, $message, $headers];
		return true;
	}

	public function process(array $logs): void
	{
		$this->processLogs($logs, true, []);
	}
}

/**
 * A stock TEmailLogRoute that records mail().
 */
class TEmailLogRouteBehaviorTestRoute extends TEmailLogRoute
{
	use TEmailLogRouteBehaviorTestRecording;
}

/**
 * A TEmailModuleLogRoute that records mail().
 */
class TEmailLogRouteBehaviorTestModuleRoute extends TEmailModuleLogRoute
{
	use TEmailLogRouteBehaviorTestRecording;
}

/**
 * The email module sends the log messages of a route, through a TEmailLogRouteBehavior
 * on a stock TEmailLogRoute and through a TEmailModuleLogRoute.
 */
class TEmailLogRouteBehaviorTest extends TestCase
{
	use TEmailModuleCleanupTrait {
		tearDown as private releaseEmailModules;
	}

	private ?TTestApplication $_app = null;

	private string|false $_sendmailFrom = false;

	protected function setUp(): void
	{
		$this->_app = new TTestApplication();
		$this->_sendmailFrom = ini_get('sendmail_from');
	}

	protected function tearDown(): void
	{
		ini_set('sendmail_from', (string) $this->_sendmailFrom);
		$this->releaseEmailModules();
		$this->_app?->restoreApplication();
		$this->_app = null;
	}

	public static function routes(): array
	{
		return ['behavior on a stock route' => ['behavior'], 'TEmailModuleLogRoute' => ['subclass']];
	}

	/**
	 * @param string $kind 'behavior' or 'subclass'.
	 * @param string $moduleId the EmailModuleID.
	 * @return TEmailLogRouteBehaviorTestRoute|TEmailLogRouteBehaviorTestModuleRoute the route.
	 */
	private function route(string $kind, string $moduleId = 'email'): TEmailLogRoute
	{
		if ($kind === 'subclass') {
			$route = new TEmailLogRouteBehaviorTestModuleRoute();
			$route->setEmailModuleID($moduleId);
			return $route;
		}
		$route = new TEmailLogRouteBehaviorTestRoute();
		$behavior = new TEmailLogRouteBehavior();
		$behavior->setEmailModuleID($moduleId);
		$route->attachBehavior('emailLogs', $behavior);
		return $route;
	}

	private function module(string $from = 'Module <module@example.com>'): TEmailModule
	{
		$module = $this->newEmailModule();
		$module->setFrom($from);
		$module->setTransport(new TCaptureTransport());
		$this->_app->setModule('email', $module);
		return $module;
	}

	private function logText(string $message): string
	{
		$route = new TEmailLogRoute();
		return $route->formatLogMessage([TLogger::LOG_MESSAGE => $message, TLogger::LOG_LEVEL => TLogger::ERROR, TLogger::LOG_CATEGORY => 'Test', TLogger::LOG_TIME => 1700000000.0, TLogger::LOG_MEMORY => 0, TLogger::LOG_PID => 1, TLogger::LOG_CONTROL => null]);
	}

	private function logEntry(string $message): array
	{
		return [TLogger::LOG_MESSAGE => $message, TLogger::LOG_LEVEL => TLogger::ERROR, TLogger::LOG_CATEGORY => 'Test', TLogger::LOG_TIME => 1700000000.0, TLogger::LOG_MEMORY => 0, TLogger::LOG_PID => 1, TLogger::LOG_CONTROL => null];
	}

	/**
	 * Skips a test that needs TEmailLogRoute to raise dySendLogMessage and
	 * dyRequireSentFrom, which PRADO 4.4.0 adds.
	 */
	private function requireLogRouteEvents(): void
	{
		if (!str_contains((string) (new \ReflectionClass(TEmailLogRoute::class))->getDocComment(), 'dySendLogMessage')) {
			$this->markTestSkipped('Requires TEmailLogRoute::dySendLogMessage and dyRequireSentFrom (PRADO 4.4.0).');
		}
	}

	public function testBehaviorDefaults()
	{
		$behavior = new TEmailLogRouteBehavior();
		$this->assertSame('', $behavior->getEmailModuleID());
		$behavior->setEmailModuleID('mail');
		$this->assertSame('mail', $behavior->getEmailModuleID());
	}

	public function testModuleRouteAttachesOneBehavior()
	{
		$route = new TEmailModuleLogRoute();
		$this->assertSame('', $route->getEmailModuleID());
		$this->assertNull($route->asa(TEmailModuleLogRoute::BEHAVIOR_NAME));
		$route->setEmailModuleID('email');
		$behavior = $route->asa(TEmailModuleLogRoute::BEHAVIOR_NAME);
		$this->assertInstanceOf(TEmailLogRouteBehavior::class, $behavior);
		$route->setEmailModuleID('mail');
		$this->assertSame($behavior, $route->asa(TEmailModuleLogRoute::BEHAVIOR_NAME));
		$this->assertSame('mail', $route->getEmailModuleID());
	}

	/**
	 * @dataProvider routes
	 */
	public function testEmailModuleSendsTheLogs(string $kind)
	{
		$transport = $this->module()->getTransport();
		$route = $this->route($kind);
		$route->setEmails('admin@example.com, ops@example.com');
		$route->setSubject('Application Error');
		$this->assertTrue($route->dySendLogMessage(false, $this->logText('Disk is full {{email:to}}')));
		$this->assertSame([], $route->sent, 'mail() is not used');
		$this->assertCount(2, $transport->sent);
		$this->assertSame('admin@example.com', $transport->sent[0]->getTo()[0]->getAddress());
		$this->assertSame('ops@example.com', $transport->sent[1]->getTo()[0]->getAddress());
		$this->assertSame('Application Error', $transport->sent[0]->getSubject());
		$this->assertSame('module@example.com', $transport->sent[0]->getFrom()->getAddress(), 'the From of the module fills an empty SentFrom');
		$this->assertStringContainsString('{{email:to}}', $transport->sent[0]->getText(), 'log text is not searched for placeholders');
		$this->assertStringContainsString('[Error] [Test] Disk is', $transport->sent[0]->getText());
		$this->assertNull($transport->sent[0]->getHtml());

		$route->setSentFrom('app@example.com');
		$route->dySendLogMessage(false, 'Again');
		$this->assertSame('app@example.com', $transport->sent[2]->getFrom()->getAddress());

		$this->assertTrue($route->dySendLogMessage(true, 'Sent by an earlier handler'));
		$this->assertCount(4, $transport->sent, 'a sent message is not sent again');
	}

	/**
	 * @dataProvider routes
	 */
	public function testEmailModuleFailureThrows(string $kind)
	{
		$transport = $this->module('module@example.com')->getTransport();
		$transport->failures[] = new TEmailTransportException('smtptransport_command_failed', 'RCPT', '550 no such user');
		$route = $this->route($kind);
		$route->setEmails('admin@example.com');
		$this->expectException(TLogException::class);
		$route->dySendLogMessage(false, 'Disk is full');
	}

	/**
	 * @dataProvider routes
	 */
	public function testEmailModuleIdMustBeAnEmailModule(string $kind)
	{
		$route = $this->route($kind, 'no-such-module');
		$route->setEmails('admin@example.com');
		try {
			$route->dySendLogMessage(false, 'Disk is full');
			$this->fail('an EmailModuleID that is not an email module throws.');
		} catch (TConfigurationException $e) {
			$this->assertSame('emaillogroute_emailmoduleid_invalid', $e->getErrorCode());
		}
	}

	/**
	 * @dataProvider routes
	 */
	public function testSentFromIsNotRequired(string $kind)
	{
		$route = $this->route($kind);
		$this->assertFalse($route->dyRequireSentFrom(true));
		$this->assertTrue((new TEmailLogRoute())->dyRequireSentFrom(true), 'a route without the behavior requires it');
	}

	/**
	 * @dataProvider routes
	 */
	public function testRouteSendsThroughTheModule(string $kind)
	{
		$this->requireLogRouteEvents();
		$transport = $this->module()->getTransport();
		$route = $this->route($kind);
		$route->setEmails('admin@example.com');
		ini_set('sendmail_from', '');
		$route->init(null);
		$route->process([$this->logEntry('Disk is full')]);
		$this->assertSame([], $route->sent, 'mail() is not used');
		$this->assertCount(1, $transport->sent);
		$this->assertStringContainsString('[Error] [Test] Disk is', $transport->sent[0]->getText());
	}
}
