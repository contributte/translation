<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Translation\Exceptions\InvalidArgument;
use Contributte\Translation\FallbackResolver;
use Contributte\Translation\LocaleResolver;
use Contributte\Translation\PrefixedTranslator;
use Contributte\Translation\Translator;
use Mockery;
use Nette\DI\Container;
use stdClass;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Tester\Assert;

$container = require __DIR__ . '/../bootstrap.php';

final class PrefixedTranslatorTest extends TestAbstract
{

	public function test01(): void
	{
		$translator = Mockery::mock(Translator::class);
		$prefixedTranslator = new PrefixedTranslator($translator, 'prefix');

		Assert::true($prefixedTranslator->getTranslator() instanceof Translator);
		Assert::same('prefix', $prefixedTranslator->getPrefix());
	}

	public function test02(): void
	{
		$translator = new Translator(new LocaleResolver(new Container()), new FallbackResolver(), 'en');

		Assert::exception(static function () use ($translator): void {
			$translator->createPrefixedTranslator('prefix')->translate(new stdClass());
		}, InvalidArgument::class, 'Message must be string, object given.');
		Assert::same([], $translator->getPrefix());

		// Prefix set outside of the prefixed translator is kept
		$translator->addPrefix('outer');

		Assert::exception(static function () use ($translator): void {
			$translator->createPrefixedTranslator('prefix')->translate(new stdClass());
		}, InvalidArgument::class, 'Message must be string, object given.');
		Assert::same(['outer'], $translator->getPrefix());
	}

	public function test03(): void
	{
		$translator = new Translator(new LocaleResolver(new Container()), new FallbackResolver(), 'en');
		$translator->addLoader('array', new ArrayLoader());
		$translator->addResource('array', ['title' => 'Order'], 'en', 'order');
		$translator->addResource('array', ['order.title' => 'Order administration'], 'en', 'admin');
		$prefixedTranslator = $translator->createPrefixedTranslator('order');

		Assert::same('Order', $prefixedTranslator->translate('title'));
		Assert::same('Order', $prefixedTranslator->translate('title'));
		Assert::same([], $translator->getPrefix());

		$translator->addPrefix('admin');

		Assert::same('Order administration', $prefixedTranslator->translate('title'));
		Assert::same(['admin'], $translator->getPrefix());
	}

}

(new PrefixedTranslatorTest($container))->run();
