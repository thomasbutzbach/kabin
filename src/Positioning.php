<?php

declare(strict_types=1);

namespace Kabin;

/**
 * Lückenbasierte Positionierung (Schrittweite 100).
 *
 * Elemente werden über einen Integer `position` mit Lücken sortiert.
 * Anhängen = MAX+100, Einfügen = Mittelwert der Nachbarn. Ist die Lücke
 * aufgebraucht, meldet between() dies (null) und der Aufrufer nummeriert
 * die Geschwister einmalig neu (100, 200, 300, …).
 */
final class Positioning
{
    public const STEP = 100;

    /**
     * Neue Position zwischen zwei Nachbarn.
     *
     * @param int|null $before Position des linken Nachbarn (null = ganz vorn)
     * @param int|null $after  Position des rechten Nachbarn (null = ganz hinten)
     * @return int|null        neue Position, oder null wenn keine Lücke frei ist
     */
    public static function between(?int $before, ?int $after): ?int
    {
        if ($before === null && $after === null) {
            return self::STEP;
        }
        if ($before === null) {
            $candidate = \intdiv($after, 2);
            return $candidate > 0 ? $candidate : null;
        }
        if ($after === null) {
            return $before + self::STEP;
        }
        if ($after - $before <= 1) {
            return null; // Lücke aufgebraucht -> Aufrufer muss umnummerieren
        }

        return \intdiv($before + $after, 2);
    }

    /**
     * Position zum Anhängen ans Ende einer Liste.
     */
    public static function append(?int $currentMax): int
    {
        return ($currentMax ?? 0) + self::STEP;
    }
}
