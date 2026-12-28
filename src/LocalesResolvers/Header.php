<?php declare(strict_types = 1);

namespace Contributte\Translation\LocalesResolvers;

use Contributte\Translation\Translator;
use Nette\Http\IRequest;
use Nette\Http\Request;
use Nette\Utils\Strings;

class Header implements ResolverInterface
{

	private IRequest $httpRequest;

	public function __construct(
		IRequest $httpRequest
	)
	{
		$this->httpRequest = $httpRequest;
	}

	public function resolve(
		Translator $translator
	): ?string
	{
		/** @var array<string, string> $locales */
		$locales = [];// language tag => locale

		foreach ($translator->getAvailableLocales() as $v1) {
			$locales[strtolower(strtr($v1, '_', '-'))] = $v1;// en_US => en-us

			if (Strings::length($v1) < 3) {
				continue;
			}

			$language = Strings::substring($v1, 0, 2);// en_US => en
			$locales[strtolower($language)] ??= $language;
		}

		if (count($locales) === 0) {
			return null;
		}

		$language = (new Request(
			$this->httpRequest->getUrl(),
			headers: $this->httpRequest->getHeaders()
		))->detectLanguage(array_keys($locales));

		return $language !== null ? $locales[$language] : null;
	}

}
