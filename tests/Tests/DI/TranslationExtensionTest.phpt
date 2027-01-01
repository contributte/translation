<?php declare(strict_types = 1);

namespace Tests\DI;

use Contributte\Translation\DI\TranslationExtension;
use Contributte\Translation\DI\TranslationProviderInterface;
use Contributte\Translation\Exceptions\InvalidArgument;
use Contributte\Translation\LocalesResolvers\Header;
use Contributte\Translation\LocalesResolvers\ResolverInterface;
use Contributte\Translation\Tracy\Panel;
use Contributte\Translation\Translator;
use Nette\DI\Compiler;
use Nette\DI\CompilerExtension;
use Nette\DI\Container as NetteContainer;
use Nette\DI\ContainerLoader;
use Nette\DI\Definitions\Statement;
use Nette\DI\MissingServiceException;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\InvalidStateException;
use Nette\Localization\ITranslator;
use Nette\Utils\Strings;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Config\ConfigCacheFactoryInterface;
use Symfony\Component\Translation\Loader\LoaderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tester\Assert;
use Tests\CustomTranslatorMock;
use Tests\Fixtures\DummyLoader;
use Tests\Helpers;
use Tests\LocaleResolverMock;
use Tests\PsrLoggerMock;
use Tests\TestAbstract;
use Tests\Toolkit\Container;
use Tests\Toolkit\Helpers as ToolkitHelpers;
use Tests\Toolkit\Tests as ToolkitTests;
use UnexpectedValueException;

$container = require __DIR__ . '/../../bootstrap.php';

final class TranslationExtensionTest extends TestAbstract
{

	public function test01(): void
	{
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'locales' => [
						'whitelist' => ['en', 'en'],
					],
				],
			]);
		}, InvalidArgument::class, 'Whitelist settings have not unique values.');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'locales' => [
						'whitelist' => ['en'],
						'default' => 'cs',
					],
				],
			]);
		}, InvalidArgument::class, 'If you set whitelist, default locale must be on him.');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'localeResolvers' => [stdClass::class],
				],
			]);
		}, InvalidArgument::class, 'Resolver must implement interface "' . ResolverInterface::class . '".');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'cache' => [
						'factory' => stdClass::class,
					],
				],
			]);
		}, InvalidArgument::class, 'Cache factory must implement interface "' . ConfigCacheFactoryInterface::class . '".');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'loaders' => [stdClass::class],
				],
			]);
		}, InvalidArgument::class, 'Loader must implement interface "' . LoaderInterface::class . '".');
		Assert::exception(function (): void {
				Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
					'translation' => [
						'dirs' => [__DIR__ . '/__no_exists__'],
					],
				]);
		}, $this->isNewNetteUtils ? InvalidStateException::class : UnexpectedValueException::class);
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'logger' => true,
					'localeResolvers' => [],
				],
			]);
		}, MissingServiceException::class);
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'logger' => stdClass::class,
					'localeResolvers' => [],
				],
			]);
		}, InvalidArgument::class, 'Logger must implement interface "' . LoggerInterface::class . '".');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'logger' => 1,
					'localeResolvers' => [],
				],
			]);
		}, InvalidArgument::class, 'Option "logger" must be bool for autowired or class name as string.');
		Assert::exception(function (): void {
			Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
				'translation' => [
					'translatorFactory' => stdClass::class,
				],
			]);
		}, InvalidArgument::class, 'Translator must extends class "' . Translator::class . '".');
	}

	public function test02(): void
	{
		$e = Assert::exception(function (): void {
			$loader = new ContainerLoader($this->container->getParameters()['tempDir'], true);

			$loader->load(function (Compiler $compiler): void {
				$compiler->addExtension('translation', new TranslationExtension());
				$compiler->addExtension('translationProvider', new class extends CompilerExtension implements TranslationProviderInterface {

					/**
					 * @return string[]
					 */
					public function getTranslationResources(): array
					{
						return [__DIR__ . '/__translation_provider_dir__'];
					}

				});
				$compiler->addConfig(['parameters' => $this->container->getParameters(), 'translation' => ['dirs' => [__DIR__ . '__config_dir__']]]);
			});
		}, $this->isNewNetteUtils ? InvalidStateException::class : UnexpectedValueException::class);
		Assert::true(Strings::contains($e->getMessage(), __DIR__ . '/__translation_provider_dir__'));// translation provider dirs first !!
	}

	public function test03(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => ['whitelist' => ['en']],
			],
		]);

		/** @var Panel $panel */
		$panel = $container->getByType(Panel::class);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		$tracyPanel = $translator->getTracyPanel();

		Assert::count(1, $tracyPanel->getResources());
		Assert::count(1, $panel->getResources());
		Assert::count(1, $tracyPanel->getIgnoredResources());
		Assert::count(1, $panel->getIgnoredResources());

		Assert::count(2, $panel->getIgnoredResources()['cs_CZ']);

		$symfonyTranslator = $container->getByType(TranslatorInterface::class);
		Assert::same($translator, $symfonyTranslator);

		$contributteTranslator = $container->getByType(Translator::class);
		Assert::same($translator, $contributteTranslator);
	}

	public function test04(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'logger' => PsrLoggerMock::class,
			],
		]);

		Assert::count(1, $container->findByType(PsrLoggerMock::class));
	}

	public function test05(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => [
					'fallback' => ['cs_CZ'],
				],
			],
		]);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same($translator->getFallbackLocales(), ['cs_CZ']);
	}

	public function test06(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'locales' => ['whitelist' => ['en']],
				'translatorFactory' => CustomTranslatorMock::class,
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::type(CustomTranslatorMock::class, $translator);

		$factoryTranslator = $container->getByType(CustomTranslatorMock::class);
		Assert::same($translator, $factoryTranslator);
	}

	public function test07(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'returnOriginalMessage' => false,
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::false($translator->returnOriginalMessage);
	}

	public function test08(): void
	{
		$container = Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
			'translation' => [
				'returnOriginalMessage' => false,
			],
		]);

		/** @var \Contributte\Translation\Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::false($translator->returnOriginalMessage);
	}

	public function test09(): void
	{
		Assert::exception(
			function (): void {
				Helpers::createContainerFromConfigurator($this->container->getParameters()['tempDir'], [
					'translation' => [
						'autowired' => false,
					],
				]);
			},
			MissingServiceException::class
		);
	}

	public function test10(): void
	{
		$container = Container::of()
			->withDefaults()
			->withCompiler(function (Compiler $compiler): void {
				$compiler->addConfig(ToolkitHelpers::neon('
				translation:
					loaders:
						dummy: Tests\Fixtures\DummyLoader
				'));
			})
			->build();

		Assert::notNull($container->getByType(DummyLoader::class));
	}

	public function test11(): void
	{
		$container = Container::of()
			->withDefaults()
			->withCompiler(function (Compiler $compiler): void {
				$compiler->addConfig(ToolkitHelpers::neon('
				services:
					myservice: Tests\Fixtures\DummyService

				translation:
					loaders:
						dummy: Tests\Fixtures\DummyServiceLoader(@myservice)
				'));
			})
			->build();

		Assert::notNull($container->getByType(DummyLoader::class));
	}

	public function test12(): void
	{
		Assert::exception(static function () {
			Container::of()
				->withDefaults()
				->withCompiler(function (Compiler $compiler): void {
					$compiler->addConfig(ToolkitHelpers::neon('
				translation:
					loaders:
						dummy: Tests\Fixtures\DummyService
				'));
				})
				->build();
		}, InvalidArgument::class, 'Loader must implement interface "Symfony\Component\Translation\Loader\LoaderInterface".');
	}

	public function test13(): void
	{
		$create = static function (mixed $localeResolver): NetteContainer {
			$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

			/** @var class-string $class */
			$class = $loader->load(static function (Compiler $compiler) use ($localeResolver): void {
				$compiler->addExtension('translation', new TranslationExtension());
				$compiler->addConfig([
					'parameters' => ['tempDir' => ToolkitTests::TEMP_PATH, 'debugMode' => false],
					'translation' => [
						'localeResolvers' => [$localeResolver],
					],
				]);
			}, uniqid(random_bytes(16)));

			$container = new $class();
			assert($container instanceof NetteContainer);

			return $container;
		};

		foreach ([LocaleResolverMock::class, new Statement(LocaleResolverMock::class)] as $localeResolver) {
			$container = $create($localeResolver);

			/** @var Translator $translator */
			$translator = $container->getByType(ITranslator::class);

			$container->getByType(LocaleResolverMock::class)->setLocale('cs');

			Assert::same([LocaleResolverMock::class], $translator->getLocaleResolver()->getResolvers());
			Assert::same('cs', $translator->getLocale());
		}

		// Statement with arguments
		$container = $create(new Statement(Header::class, [new Statement(Request::class, [new Statement(UrlScript::class), 'headers' => ['Accept-Language' => 'cs']])]));

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);
		$translator->addResource('array', [], 'cs');

		Assert::same([Header::class], $translator->getLocaleResolver()->getResolvers());
		Assert::same('cs', $translator->getLocale());

		Assert::exception(static function () use ($create): void {
			$create(new Statement(stdClass::class));
		}, InvalidArgument::class, 'Resolver must implement interface "Contributte\Translation\LocalesResolvers\ResolverInterface".');
	}

	public function testCacheDirFromStringTempDir(): void
	{
		$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

		/** @var class-string $class */
		$class = $loader->load(function (Compiler $compiler): void {
			$compiler->addExtension('translation', new TranslationExtension());
			$compiler->addConfig([
				'parameters' => ['tempDir' => 'relative/temp', 'debugMode' => false],
				'translation' => [
					'localeResolvers' => [LocaleResolverMock::class],
					'dirs' => [__DIR__ . '/../../lang'],
				],
			]);
		}, uniqid(random_bytes(16)));

		$container = new $class();
		assert($container instanceof NetteContainer);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same('relative/temp/cache/translation', $translator->getCacheDir());
	}

	public function testCacheDirFromNullTempDir(): void
	{
		$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

		/** @var class-string $class */
		$class = $loader->load(function (Compiler $compiler): void {
			$compiler->addExtension('translation', new TranslationExtension());
			$compiler->addConfig([
				'parameters' => ['tempDir' => null, 'debugMode' => false],
				'translation' => [
					'localeResolvers' => [LocaleResolverMock::class],
					'dirs' => [__DIR__ . '/../../lang'],
				],
			]);
		}, uniqid(random_bytes(16)));

		$container = new $class();
		assert($container instanceof NetteContainer);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same('/cache/translation', $translator->getCacheDir());
	}

	public function testCacheDirFromDynamicTempDir(): void
	{
		$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

		/** @var class-string $class */
		$class = $loader->load(function (Compiler $compiler): void {
			$compiler->addExtension('translation', new TranslationExtension());
			$compiler->addConfig([
				'parameters' => ['debugMode' => false],
				'translation' => [
					'localeResolvers' => [LocaleResolverMock::class],
					'dirs' => [__DIR__ . '/../../lang'],
				],
			]);
			$compiler->setDynamicParameterNames(['tempDir']);
		}, uniqid(random_bytes(16)));

		$container = new $class(['tempDir' => 'relative/temp']);
		assert($container instanceof NetteContainer);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same('relative/temp/cache/translation', $translator->getCacheDir());
	}

	public function testCacheDirFromExplicitConfig(): void
	{
		$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

		/** @var class-string $class */
		$class = $loader->load(function (Compiler $compiler): void {
			$compiler->addExtension('translation', new TranslationExtension());
			$compiler->addConfig([
				'parameters' => ['tempDir' => 'relative/temp', 'debugMode' => false],
				'translation' => [
					'localeResolvers' => [LocaleResolverMock::class],
					'dirs' => [__DIR__ . '/../../lang'],
					'cache' => ['dir' => 'explicit/cache/dir'],
				],
			]);
		}, uniqid(random_bytes(16)));

		$container = new $class();
		assert($container instanceof NetteContainer);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same('explicit/cache/dir', $translator->getCacheDir());
	}

	public function testCacheDirFromExplicitConfigWithDynamicTempDir(): void
	{
		$loader = new ContainerLoader(ToolkitTests::TEMP_PATH, true);

		/** @var class-string $class */
		$class = $loader->load(function (Compiler $compiler): void {
			$compiler->addExtension('translation', new TranslationExtension());
			$compiler->addConfig([
				'parameters' => ['debugMode' => false],
				'translation' => [
					'localeResolvers' => [LocaleResolverMock::class],
					'dirs' => [__DIR__ . '/../../lang'],
					'cache' => ['dir' => '%tempDir%/custom/translation'],
				],
			]);
			$compiler->setDynamicParameterNames(['tempDir']);
		}, uniqid(random_bytes(16)));

		$container = new $class(['tempDir' => 'relative/temp']);
		assert($container instanceof NetteContainer);

		/** @var Translator $translator */
		$translator = $container->getByType(ITranslator::class);

		Assert::same('relative/temp/custom/translation', $translator->getCacheDir());
	}

}

(new TranslationExtensionTest($container))->run();
