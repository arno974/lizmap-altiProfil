<?php

use PHPUnit\Framework\TestCase;
use AltiProfil\Elevation\IgnProvider;

/**
 * Tests des deux fonctions de IgnProvider qui ne dépendent pas du réseau.
 *
 * getElevation() / getProfile() appellent le service IGN : impossible en test
 * unitaire. On teste donc la logique pure, sortie dans deux méthodes statiques :
 *   - normalizeElevation() : valeur IGN -> altitude ou null ("pas de donnée") ;
 *   - distanceAxis()       : distances des points le long de la ligne.
 */
class IgnProviderTest extends TestCase
{
    /**
     * Valeurs "pas de donnée" : -99999 exact, mais aussi les valeurs que l'IGN
     * interpole entre -99999 et le relief près des côtes.
     */
    public static function noDataProvider(): array
    {
        return [
            'null'                          => [null],
            '-99999 exact (mer)'            => [-99999],
            '-99999.0 en chaîne'            => ['-99999.0'],
            'interpolation côtière'         => [-95859.39],
            'juste sous le seuil'           => [-1000.01],
            'texte non numérique'           => ['abc'],
        ];
    }

    /**
     * @dataProvider noDataProvider
     */
    public function testNoDataBecomesNull($z): void
    {
        $this->assertNull(IgnProvider::normalizeElevation($z));
    }

    /**
     * Altitudes réelles, y compris négatives (côtes, polders) : conservées et
     * renvoyées en float.
     */
    public static function elevationProvider(): array
    {
        return [
            'zéro'                  => [0, 0.0],
            'altitude positive'     => [2508.84, 2508.84],
            'altitude en chaîne'    => ['12.5', 12.5],
            'légèrement négative'   => [-26.42, -26.42],
            'seuil exact'           => [-1000, -1000.0],
        ];
    }

    /**
     * @dataProvider elevationProvider
     */
    public function testRealElevationIsKept($z, float $expected): void
    {
        $this->assertSame($expected, IgnProvider::normalizeElevation($z));
    }

    public function testDistanceAxisStartsAtZeroAndEndsOnTheDistance(): void
    {
        $x = IgnProvider::distanceAxis(50, 20760);

        $this->assertCount(50, $x);
        $this->assertSame(0.0, $x[0]);
        $this->assertEqualsWithDelta(20760, $x[49], 1e-6);   // dernier point = distance
        $this->assertEqualsWithDelta(20760 / 49, $x[1], 1e-6); // pas régulier
    }

    public function testDistanceAxisWithTwoSamples(): void
    {
        $this->assertSame(array(0.0, 1000.0), IgnProvider::distanceAxis(2, 1000));
    }

    public function testDistanceAxisWithOneSample(): void
    {
        $this->assertSame(array(0.0), IgnProvider::distanceAxis(1, 1000));
    }

    public function testDistanceAxisWithNoSample(): void
    {
        $this->assertSame(array(), IgnProvider::distanceAxis(0, 1000));
    }
}
