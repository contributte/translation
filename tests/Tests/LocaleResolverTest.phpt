<?php declare(strict_types = 1);

namespace Tests;

use Contributte\Translation\FallbackResolver;
use Contributte\Translation\LocalesResolvers\Parameter;
use Contributte\Translation\Translator;
use Nette\DI\Definitions\Statement;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Localization\ITranslator;
use Tester\Assert;

$container = require __DIR__ . '/../bootstrap.php';

final class LocaleResolverTest extends TestAbstract
{

	public function test01(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => [
					'default' => 'cs',
					'whitelist' => ['cs', 'en'],
				],
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		/** @var \Tests\LocaleResolverMock $mockResolver */
		$mockResolver = $container->getByType(LocaleResolverMock::class);

		$localeResolver = $translator->getLocaleResolver();

		Assert::count(1, $localeResolver->getResolvers());
		Assert::same('cs', $localeResolver->resolve($translator));
		$mockResolver->setLocale('en');
		Assert::same('en', $localeResolver->resolve($translator));
		$mockResolver->setLocale('sk');
		Assert::same('cs', $localeResolver->resolve($translator));
	}

	public function test02(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => [
					'default' => 'cs',
					'whitelist' => ['cs', 'en'],
				],
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		/** @var \Tests\LocaleResolverMock $mockResolver */
		$mockResolver = $container->getByType(LocaleResolverMock::class);

		$localeResolver = $translator->getLocaleResolver();

		// Available locales and their language codes are returned in their form, other regional variants as language code
		foreach (['en_US' => 'en_US', 'en-us' => 'en_US', 'EN' => 'en', 'cs_CZ' => 'cs_CZ', 'en_GB' => 'en'] as $locale => $expected) {
			$mockResolver->setLocale($locale);
			Assert::same($expected, $localeResolver->resolve($translator));
		}

		// Unknown locales are ignored
		foreach (['de_DE', 'sk', 'en/x'] as $locale) {
			$mockResolver->setLocale($locale);
			Assert::same('cs', $localeResolver->resolve($translator));
		}
	}

	public function test03(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => [
					'default' => 'cs',
				],
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		/** @var \Tests\LocaleResolverMock $mockResolver */
		$mockResolver = $container->getByType(LocaleResolverMock::class);

		$localeResolver = $translator->getLocaleResolver();

		// Without whitelist available locales are used
		foreach (['en_US' => 'en_US', 'en_GB' => 'en', 'de' => 'cs', 'en/x' => 'cs'] as $locale => $expected) {
			$mockResolver->setLocale($locale);
			Assert::same($expected, $localeResolver->resolve($translator));
		}

		// Without any available or whitelisted locale well-formed locales are accepted
		$emptyTranslator = new Translator($localeResolver, new FallbackResolver(), 'cs');

		foreach (['en-US' => 'en-US', 'zh_Hant_TW' => 'zh_Hant_TW', 'en/x' => 'cs', "en\n" => 'cs', 'en_' => 'cs', 'e' => 'cs'] as $locale => $expected) {
			$mockResolver->setLocale($locale);
			Assert::same($expected, $localeResolver->resolve($emptyTranslator));
		}
	}

	public function test04(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => [
					'default' => 'cs',
				],
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		/** @var \Tests\LocaleResolverMock $mockResolver */
		$mockResolver = $container->getByType(LocaleResolverMock::class);

		$localeResolver = $translator->getLocaleResolver();
		$cases = [
			// The most specific known locale is preferred
			[['pt-BR', 'pt'], ['pt_br' => 'pt-BR', 'pt-PT' => 'pt']],
			// Language code of whitelisted locale with hyphen is known too
			[['pt-BR'], ['pt' => 'pt', 'pt-PT' => 'pt']],
			// Language code of whitelisted locale with script and region is known too
			[['zh_Hant_TW'], ['zh-hant-tw' => 'zh_Hant_TW', 'zh' => 'zh', 'zh_CN' => 'zh']],
			// Script is preferred to language code
			[['sr_Cyrl', 'sr_Latn'], ['sr_Latn_RS' => 'sr_Latn', 'sr-cyrl-rs' => 'sr_Cyrl', 'sr_RS' => 'sr']],
			// Three-letter language code is not mixed up with two-letter one
			[['fil'], ['fil' => 'fil', 'fi' => 'cs']],
			// Incomplete locales
			[['en_US'], ['' => 'cs', '_' => 'cs', '_US' => 'cs', "en\n" => 'cs']],
			// Nothing is allowed by empty whitelist
			[[], ['en' => 'cs']],
		];

		foreach ($cases as [$whitelist, $locales]) {
			$emptyTranslator = new Translator($localeResolver, new FallbackResolver(), 'cs');
			$emptyTranslator->setLocalesWhitelist($whitelist);

			foreach ($locales as $locale => $expected) {
				$mockResolver->setLocale($locale);
				Assert::same($expected, $localeResolver->resolve($emptyTranslator));
			}
		}
	}

	public function test05(): void
	{
		// The next resolver is used if the previous one gives no locale or an unknown one
		$cases = [
			['https://example.com/', 'en_US', 'en_US'],
			['https://example.com/?locale=de', 'en_US', 'en_US'],
			['https://example.com/?locale=de', 'sk', 'cs'],
			['https://example.com/?locale=en-us', 'cs_CZ', 'en_US'],
		];

		foreach ($cases as [$url, $locale, $expected]) {
			$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'locales' => [
						'default' => 'cs',
					],
					'localeResolvers' => [
						Parameter::class,
					],
				],
				'services' => [
					'http.request' => new Statement(Request::class, [new Statement(UrlScript::class, [$url])]),
				],
			]);

			/** @var \Contributte\Translation\Translator $translator */
			$translator = $container->getByType(ITranslator::class);

			/** @var \Tests\LocaleResolverMock $mockResolver */
			$mockResolver = $container->getByType(LocaleResolverMock::class);
			$mockResolver->setLocale($locale);

			$localeResolver = $translator->getLocaleResolver();

			Assert::same([Parameter::class, LocaleResolverMock::class], $localeResolver->getResolvers());
			Assert::same($expected, $localeResolver->resolve($translator));
		}
	}

	public function test06(): void
	{
		// Default locale without resources is known too, the next resolver must not be used
		$cases = [
			['sk', 'sk', 'sk'],
			['sk_SK', 'sk', 'sk'],
			['sk_SK', 'sk-sk', 'sk_SK'],
			['sk', 'de', 'cs_CZ'],
		];

		foreach ($cases as [$default, $locale, $expected]) {
			$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'locales' => [
						'default' => $default,
					],
					'localeResolvers' => [
						Parameter::class,
					],
				],
				'services' => [
					'http.request' => new Statement(Request::class, [new Statement(UrlScript::class, ['https://example.com/?locale=' . $locale])]),
				],
			]);

			/** @var \Contributte\Translation\Translator $translator */
			$translator = $container->getByType(ITranslator::class);

			/** @var \Tests\LocaleResolverMock $mockResolver */
			$mockResolver = $container->getByType(LocaleResolverMock::class);
			$mockResolver->setLocale('cs_CZ');

			Assert::notContains($default, $translator->getAvailableLocales());
			Assert::same($expected, $translator->getLocaleResolver()->resolve($translator));
		}
	}

	public function test07(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir']);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		/** @var \Tests\LocaleResolverMock $mockResolver */
		$mockResolver = $container->getByType(LocaleResolverMock::class);
		$mockResolver->setLocale('sk');

		// Default locale which is not whitelisted is used only as the last resort
		$emptyTranslator = new Translator($translator->getLocaleResolver(), new FallbackResolver(), 'sk_SK');
		$emptyTranslator->setLocalesWhitelist(['en']);

		Assert::same('sk_SK', $translator->getLocaleResolver()->resolve($emptyTranslator));
	}

}

(new LocaleResolverTest($container))->run();
