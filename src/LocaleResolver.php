<?php declare(strict_types = 1);

namespace Contributte\Translation;

use Contributte\Translation\Exceptions\InvalidState;
use Contributte\Translation\LocalesResolvers\ResolverInterface;
use Nette\DI\Container;
use Nette\Utils\Strings;

class LocaleResolver
{

	private Container $container;

	/** @var array<class-string> */
	private array $resolvers = [];

	public function __construct(
		Container $container
	)
	{
		$this->container = $container;
	}

	/**
	 * @return array<class-string>
	 */
	public function getResolvers(): array
	{
		return $this->resolvers;
	}

	/**
	 * @param class-string $resolver
	 * @return self
	 */
	public function addResolver(
		string $resolver
	): self
	{
		$this->resolvers[] = $resolver;
		return $this;
	}

	public function resolve(
		Translator $translator
	): string
	{
		foreach ($this->resolvers as $v1) {
			$resolver = $this->container
				->getByType($v1);

			if (!$resolver instanceof ResolverInterface) {
				throw new InvalidState('Resolver "' . $v1 . '" must implement interface "' . ResolverInterface::class . '".');
			}

			$locale = $resolver->resolve($translator);

			if ($locale === null) {
				continue;
			}

			$locale = $this->findKnownLocale($translator, $locale);

			if (
				$locale !== null &&
				(
					$translator->getLocalesWhitelist() === null ||
					in_array(
						Strings::substring($locale, 0, 2),
						array_map(
							fn (string $locale): string => Strings::substring($locale, 0, 2),
							$translator->getLocalesWhitelist()
						),
						true
					)
				)
			) {
				return $locale;
			}
		}

		return $translator->getDefaultLocale();
	}

	/**
	 * Returns the given locale in the form of an available or whitelisted locale (or its language code),
	 * unknown regional variant is mapped to its known language code, null for unknown locales
	 */
	private function findKnownLocale(
		Translator $translator,
		string $locale
	): ?string
	{
		$known = array_merge($translator->getAvailableLocales(), $translator->getLocalesWhitelist() ?? []);

		// Messages in the default locale may be written directly in the source code, so it may have no resources
		if ($known !== []) {
			$known[] = $translator->getDefaultLocale();
		}

		foreach ($known as $v1) {
			$language = $this->getLanguage($v1);

			if ($language !== $v1) {
				$known[] = $language;// en_US => en
			}
		}

		// Without any available or whitelisted locale only well-formed locales are accepted
		if ($known === []) {
			return preg_match('~^[a-z]{2,3}(?:[_-][a-z0-9]{2,8}){0,2}$~Di', $locale) === 1 ? $locale : null;
		}

		$normalize = static fn (string $locale): string => strtolower(str_replace('-', '_', $locale));

		// zh_Hant_TW => zh_Hant => zh
		$candidates = [$locale];

		while (($position = max((int) strrpos($locale, '_'), (int) strrpos($locale, '-'))) > 0) {
			$locale = substr($locale, 0, $position);
			$candidates[] = $locale;
		}

		foreach ($candidates as $candidate) {
			foreach ($known as $v1) {
				if ($normalize($v1) === $normalize($candidate)) {
					return $v1;
				}
			}
		}

		return null;
	}

	private function getLanguage(
		string $locale
	): string
	{
		return preg_split('~[_-]~', $locale, 2)[0] ?? $locale;
	}

}
