<?php
/**
 * Common settings for the unit tests of the prado-email package.
 *
 * Autoloads the framework, the package, and the PRADO test harness, starts a TTestApplication,
 * and registers the package's class map and message files.  In an application,
 * TApplicationConfiguration reads them from composer.json's extra.prado section of an installed
 * package; the package under test is the root package, so this bootstrap registers them.
 */

require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/../../vendor/pradosoft/prado/framework/Prado.php');

use Prado\Test\Unit\PradoUnit;

PradoUnit::captureInitialState();

$application = new \Prado\Test\Unit\Harness\TTestApplication();

$config = __DIR__ . '/../../config';
\Prado\Prado::registerClassMap(json_decode((string) file_get_contents($config . '/classes.json'), true));
\Prado\Exceptions\TException::addMessageFile($config . '/messages.txt');
\Prado\Exceptions\TException::addMessageFile($config . '/visitor-messages.txt');
