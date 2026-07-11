<?php

declare(strict_types=1);

namespace Kabin\Repository;

use Kabin\Database;
use Kabin\Positioning;

/**
 * Kapselt die lückenbasierte Sortierung für eine Tabelle innerhalb eines
 * "Scopes" (z. B. alle Lanes eines Boards, alle aktiven Karten einer Lane).
 *
 * Wird von Board-, Lane- und Card-Controller gemeinsam genutzt, damit die
 * Positions-Strategie an genau einer Stelle liegt.
 */
final class OrderedTable
{
    private Database $db;
    private string $table;
    private string $scopeSql;
    private array $scopeParams;

    /**
     * @param string              $scopeSql    z. B. "board_id = :board_id" oder "" für Boards
     * @param array<string,mixed> $scopeParams Parameter für die Scope-Bedingung
     */
    public function __construct(Database $db, string $table, string $scopeSql = '', array $scopeParams = [])
    {
        $this->db          = $db;
        $this->table       = $table;
        $this->scopeSql    = $scopeSql;
        $this->scopeParams = $scopeParams;
    }

    /**
     * Nächste Position zum Anhängen ans Ende des Scopes.
     */
    public function appendPosition(): int
    {
        $where = $this->scopeSql !== '' ? 'WHERE ' . $this->scopeSql : '';
        $row   = $this->db->fetchOne(
            "SELECT MAX(position) AS max_pos FROM {$this->table} {$where}",
            $this->scopeParams
        );

        return Positioning::append($row['max_pos'] !== null ? (int) $row['max_pos'] : null);
    }

    /**
     * Berechnet die Position, um ein Element an 0-basierter $index-Stelle
     * innerhalb des Scopes zu platzieren – ohne die Zeile selbst zu ändern.
     * Ist die Lücke aufgebraucht, werden die Geschwister einmalig neu
     * durchnummeriert und die Position danach garantiert vergeben.
     */
    public function reserveSlot(int $excludeId, int $index): int
    {
        $siblings = $this->siblings($excludeId);
        $count    = \count($siblings);
        $index    = \max(0, \min($index, $count));

        $before = $index > 0 ? (int) $siblings[$index - 1]['position'] : null;
        $after  = $index < $count ? (int) $siblings[$index]['position'] : null;

        $position = Positioning::between($before, $after);
        if ($position !== null) {
            return $position;
        }

        // Lücke aufgebraucht: Geschwister neu durchnummeriern (100, 200, …).
        $this->renumber($siblings);

        $before = $index > 0 ? $index * Positioning::STEP : null;
        $after  = $index < $count ? ($index + 1) * Positioning::STEP : null;

        // Nach dem Umnummerieren ist immer eine Lücke vorhanden.
        return Positioning::between($before, $after) ?? Positioning::STEP;
    }

    /**
     * @return array<int,array<string,mixed>> geordnete Geschwister ohne $excludeId
     */
    private function siblings(int $excludeId): array
    {
        $where  = $this->scopeSql !== '' ? 'WHERE ' . $this->scopeSql . ' AND id != :exclude_id' : 'WHERE id != :exclude_id';
        $params = $this->scopeParams + ['exclude_id' => $excludeId];

        return $this->db->fetchAll(
            "SELECT id, position FROM {$this->table} {$where} ORDER BY position ASC, id ASC",
            $params
        );
    }

    /**
     * @param array<int,array<string,mixed>> $siblings
     */
    private function renumber(array $siblings): void
    {
        $pos = Positioning::STEP;
        foreach ($siblings as $sibling) {
            $this->db->run(
                "UPDATE {$this->table} SET position = :position WHERE id = :id",
                ['position' => $pos, 'id' => (int) $sibling['id']]
            );
            $pos += Positioning::STEP;
        }
    }
}
