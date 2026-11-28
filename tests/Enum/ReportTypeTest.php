<?php

namespace App\Tests\Enum;

use App\Enum\ReportType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Nový typ hlásenia = nový case v ReportType — tento test stráži, že nezabudneš na preklady.
 */
class ReportTypeTest extends KernelTestCase
{
    public function testEveryTypeHasLabelAndHelpInSlovakAndCzech(): void
    {
        $translator = static::getContainer()->get('translator');

        $missing = [];
        foreach (['sk', 'cs'] as $locale) {
            $catalogue = $translator->getCatalogue($locale);
            foreach (ReportType::cases() as $type) {
                foreach ([$type->labelKey(), $type->helpKey()] as $key) {
                    if (!$catalogue->defines($key)) {
                        $missing[] = "$locale: $key";
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Chýbajú preklady typov hlásení:\n" . implode("\n", $missing));
    }

    public function testOtherRequiresTextAndOnlyDuplicateNeedsTarget(): void
    {
        $this->assertTrue(ReportType::Other->requiresText());
        $this->assertFalse(ReportType::Destroyed->requiresText());
        $this->assertSame([ReportType::Duplicate], array_values(array_filter(ReportType::cases(), fn (ReportType $t) => $t->needsDuplicateTarget())));
    }
}
