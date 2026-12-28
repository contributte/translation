<?php declare(strict_types = 1);

namespace Tests\LocalesResolvers;

use Contributte\Translation\LocalesResolvers\Header;
use Contributte\Translation\Translator;
use Mockery;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tester\Assert;
use Tests\TestAbstract;

$container = require __DIR__ . '/../../bootstrap.php';

final class HeaderTest extends TestAbstract
{

	public function test01(): void
	{
		Assert::null($this->resolve(null, ['foo']));
		Assert::null($this->resolve('en', []));
		Assert::null($this->resolve('foo', ['en']));
		Assert::same('en', $this->resolve('en, cs', ['en', 'cs']));
		Assert::same('en', $this->resolve('en, cs', ['cs', 'en']));
		Assert::same('en-us', $this->resolve('da, en-us;q=0.8, en;q=0.7', ['en', 'en-us']));
		Assert::same('en', $this->resolve('da, en-us;q=0.8, en;q=0.7', ['en']));
		Assert::same('en', $this->resolve('da, en_us', ['en']));
		Assert::same('en-us', $this->resolve('da, en_us', ['en', 'en-us']));
		Assert::same('pt_PT', $this->resolve('pt-PT, pt;q=0.9', ['pt_BR', 'pt_PT']));
		Assert::same('pt_BR', $this->resolve('pt-BR', ['pt_BR', 'pt_PT']));
		Assert::same('pt', $this->resolve('pt', ['pt_BR', 'pt_PT']));
		Assert::same('en', $this->resolve('en-GB', ['en_US']));
		Assert::same('pt_BR', $this->resolve('PT-br', ['pt_BR', 'pt_PT']));
		Assert::same('es_419', $this->resolve('es-419', ['es_419', 'es_ES']));
		Assert::null($this->resolve('de-DE, fr;q=0.9', ['cs_CZ', 'en_US']));
	}

	public function test02(): void
	{
		// Quality
		Assert::same('en_US', $this->resolve('cs;q=0.5, en-US;q=0.9', ['cs_CZ', 'en_US']));
		Assert::same('pt_PT', $this->resolve('pt-BR;q=0.5, pt-PT;q=0.8', ['pt_BR', 'pt_PT']));

		// Region is preferred over language only if it is requested
		Assert::same('en_US', $this->resolve('en-US', ['en', 'en_US']));
		Assert::same('en', $this->resolve('en', ['en', 'en_US']));
		Assert::same('en', $this->resolve('en-GB', ['en', 'en_US']));

		// Script
		Assert::same('zh_Hant_TW', $this->resolve('zh-Hant-TW, zh;q=0.8', ['zh_Hans_CN', 'zh_Hant_TW']));
		Assert::same('zh_Hant', $this->resolve('zh-Hant-TW', ['zh_Hans', 'zh_Hant']));
		Assert::same('zh', $this->resolve('zh-TW', ['zh_Hans_CN', 'zh_Hant_TW']));

		// Wildcard
		Assert::same('pt_PT', $this->resolve('pt-PT, *;q=0.5', ['en_US', 'pt_BR', 'pt_PT']));
	}

	/**
	 * @param array<string> $availableLocales
	 */
	private function resolve(
		?string $locale,
		array $availableLocales
	): ?string
	{
		$request = new Request(new UrlScript(), headers: ['Accept-Language' => $locale]);
		$resolver = new Header($request);
		$translatorMock = Mockery::mock(Translator::class);

		$translatorMock->shouldReceive('getAvailableLocales')
			->once()
			->withNoArgs()
			->andReturn($availableLocales);

		return $resolver->resolve($translatorMock);
	}

}

(new HeaderTest($container))->run();
