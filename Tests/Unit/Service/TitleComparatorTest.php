<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Service;

use Mpc\MpcVidply\Service\TitleComparator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;

#[CoversClass(TitleComparator::class)]
final class TitleComparatorTest extends TestCase
{
    /**
     * @param list<string> $titles
     * @return list<string>
     */
    private function sort(TitleComparator $subject, array $titles): array
    {
        usort($titles, $subject->compare(...));

        return $titles;
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function sortsUmlautsNextToTheirBaseLetter(): void
    {
        self::assertSame(
            ['Apfel', 'Äpfel', 'Öl', 'Zebra'],
            $this->sort(new TitleComparator('de-DE'), ['Zebra', 'Öl', 'Apfel', 'Äpfel'])
        );
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function followsTheRulesOfTheLanguage(): void
    {
        $site = new Site('main', 1, [
            'base' => '/',
            'languages' => [
                ['languageId' => 0, 'title' => 'German', 'locale' => 'de_DE.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'Swedish', 'locale' => 'sv_SE.UTF-8', 'base' => '/sv/'],
            ],
        ]);

        self::assertSame(['Öl', 'Zebra'], $this->sort(TitleComparator::forSite($site, 0), ['Zebra', 'Öl']));
        self::assertSame(['Zebra', 'Öl'], $this->sort(TitleComparator::forSite($site, 1), ['Öl', 'Zebra']));
        // An unknown language falls back to the general order.
        self::assertSame(['Öl', 'Zebra'], $this->sort(TitleComparator::forSite($site, 7), ['Zebra', 'Öl']));
    }

    #[Test]
    public function ignoresUpperAndLowerCase(): void
    {
        self::assertSame(0, (new TitleComparator())->compare('Same', 'same'));
    }

    #[Test]
    public function comparesDigitsByValueOnlyInNaturalOrder(): void
    {
        $titles = ['Part 2', 'Part 10'];

        self::assertSame(['Part 10', 'Part 2'], $this->sort(new TitleComparator('en-US'), $titles));
        self::assertSame(['Part 2', 'Part 10'], $this->sort(new TitleComparator('en-US', true), $titles));
    }
}
