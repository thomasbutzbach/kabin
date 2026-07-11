<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\CardPresenter;
use Kabin\Database;
use Kabin\Http\Request;
use Kabin\Http\Response;

/**
 * Archiv-View (Variante A): zeigt Karten mit archived_at IS NOT NULL und
 * zieht Board und Lane per Join nach. Es wird nichts dupliziert – die
 * Struktur erscheint automatisch, sobald sie archivierte Karten enthält.
 */
final class ArchiveController extends Controller
{
    private CardPresenter $cards;

    public function __construct(Database $db, Request $request, CardPresenter $cards)
    {
        parent::__construct($db, $request);
        $this->cards = $cards;
    }

    /** GET /archive – archivierte Karten, gruppiert nach Board und Lane. */
    public function index(): void
    {
        $rows = $this->db->fetchAll(
            'SELECT c.id, c.lane_id, c.headline, c.body, c.position, c.archived_at,
                    l.id AS l_id, l.title AS l_title, l.position AS l_position,
                    b.id AS b_id, b.name AS b_name, b.position AS b_position
               FROM card c
               JOIN lane l  ON l.id = c.lane_id
               JOIN board b ON b.id = l.board_id
              WHERE c.archived_at IS NOT NULL
              ORDER BY b.position ASC, b.id ASC, l.position ASC, l.id ASC, c.archived_at DESC'
        );

        // Nach Board -> Lane gruppieren, Reihenfolge des ersten Auftretens bewahren.
        $boards = [];
        foreach ($rows as $row) {
            $boardId = (int) $row['b_id'];
            $laneId  = (int) $row['l_id'];

            if (!isset($boards[$boardId])) {
                $boards[$boardId] = [
                    'id'    => $boardId,
                    'name'  => (string) $row['b_name'],
                    'lanes' => [],
                ];
            }
            if (!isset($boards[$boardId]['lanes'][$laneId])) {
                $boards[$boardId]['lanes'][$laneId] = [
                    'id'    => $laneId,
                    'title' => (string) $row['l_title'],
                    'cards' => [],
                ];
            }

            $boards[$boardId]['lanes'][$laneId]['cards'][] = $this->cards->present([
                'id'          => $row['id'],
                'lane_id'     => $row['lane_id'],
                'headline'    => $row['headline'],
                'body'        => $row['body'],
                'position'    => $row['position'],
                'archived_at' => $row['archived_at'],
            ]);
        }

        // Assoziative Zwischen-Maps in Listen umwandeln.
        $out = [];
        foreach ($boards as $board) {
            $board['lanes'] = \array_values($board['lanes']);
            $out[]          = $board;
        }

        Response::json(['boards' => $out]);
    }
}
