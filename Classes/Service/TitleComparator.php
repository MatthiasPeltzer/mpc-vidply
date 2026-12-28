<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Service;

use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Compares titles by the rules of a language, so "Äpfel" is listed next to
 * "Apfel" instead of after "Z". Case and accents do not count, like in the
 * client-side sorting (`shared/sort.js`). Falls back to a byte comparison
 * without the intl extension.
 */
final class TitleComparator
{
    private readonly ?\Collator $collator;

    /**
     * @param bool $natural Compare digits by value ("Part 2" before "Part 10")
     */
    public function __construct(?string $locale = null, private readonly bool $natural = false)
    {
        $this->collator = self::createCollator($locale, $natural);
    }

    public static function forSite(?SiteInterface $site, int $languageId, bool $natural = false): self
    {
        try {
            $locale = $site?->getLanguageById($languageId)->getLocale()->getName();
        } catch (\InvalidArgumentException) {
            $locale = null;
        }

        return new self($locale, $natural);
    }

    public function compare(string $a, string $b): int
    {
        $result = $this->collator?->compare($a, $b);
        if (is_int($result)) {
            return $result;
        }

        return $this->natural ? strnatcasecmp($a, $b) : strcasecmp($a, $b);
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public function compareRecords(array $a, array $b): int
    {
        return $this->compare((string)($a['title'] ?? ''), (string)($b['title'] ?? ''));
    }

    private static function createCollator(?string $locale, bool $natural): ?\Collator
    {
        if (!class_exists(\Collator::class)) {
            return null;
        }

        try {
            $collator = new \Collator($locale !== null && $locale !== '' ? $locale : 'root');
        } catch (\Throwable) {
            return null;
        }
        $collator->setStrength(\Collator::PRIMARY);
        if ($natural) {
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
        }

        return $collator;
    }
}
