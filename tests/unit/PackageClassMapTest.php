<?php

/**
 * Tests the package class map that composer.json's extra.prado.class-map names, in
 * config/classes.json.  The map lets application configuration use the short class
 * names; the phpunit bootstrap registers it with Prado\Prado::registerClassMap() as
 * TApplicationConfiguration does for an installed package.
 */
class PackageClassMapTest extends PHPUnit\Framework\TestCase
{
	/**
	 * @return array<string,string> the short name => FQN map from config/classes.json.
	 */
	private function classMap(): array
	{
		return json_decode((string) file_get_contents(__DIR__ . '/../../config/classes.json'), true);
	}

	private static function typeExists(string $name): bool
	{
		return class_exists($name) || interface_exists($name) || trait_exists($name);
	}

	public function testClassesJsonIsANonEmptyObject(): void
	{
		$this->assertIsArray($this->classMap());
		$this->assertNotEmpty($this->classMap());
	}

	public function testEveryMappedFqnAutoloads(): void
	{
		foreach ($this->classMap() as $fqn) {
			$this->assertTrue(self::typeExists($fqn), "Mapped FQN does not autoload: {$fqn}");
		}
	}

	public function testEveryShortNameResolvesToItsClass(): void
	{
		foreach ($this->classMap() as $shortName => $fqn) {
			$this->assertTrue(self::typeExists($shortName), "Short name does not resolve: {$shortName}");
			$this->assertSame($fqn, (new ReflectionClass($shortName))->getName(), "Short name {$shortName}");
		}
	}

	public function testEverySourceClassIsMapped(): void
	{
		$map = array_flip($this->classMap());
		$src = realpath(__DIR__ . '/../../src');
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$fqn = 'Prado\\' . strtr(substr($file->getPathname(), strlen($src) + 1, -4), '/', '\\');
			$this->assertArrayHasKey($fqn, $map, "{$fqn} is not in config/classes.json");
		}
	}

	public function testComposerDeclaresTheClassMapAndBootstrap(): void
	{
		$prado = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true)['extra']['prado'];
		$this->assertSame('config/classes.json', $prado['class-map']);
		$this->assertSame(\Prado\Email\TEmailModule::class, $prado['bootstrap']);
	}

	public function testShortNameInstantiates(): void
	{
		$this->assertInstanceOf(\Prado\Email\TEmailMessage::class, new TEmailMessage());
	}
}
