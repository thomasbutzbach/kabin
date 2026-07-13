<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\Http\ApiException;
use Kabin\Http\Response;
use Kabin\Repository\OrderedTable;

/**
 * Lanes: anlegen, umbenennen, innerhalb ihres Boards sortieren, löschen.
 */
final class LaneController extends Controller
{
    /** POST /lanes – Lane in einem Board anlegen (ans Ende). */
    public function create(): void
    {
        $boardId = $this->requireInt('board_id');
        $this->requireBoard($boardId);
        $title = $this->requireString('title', 255);

        $position = $this->scope($boardId)->appendPosition();

        $this->db->run(
            'INSERT INTO lane (board_id, title, position) VALUES (:board_id, :title, :position)',
            ['board_id' => $boardId, 'title' => $title, 'position' => $position]
        );

        Response::json([
            'lane' => [
                'id'       => $this->db->lastInsertId(),
                'board_id' => $boardId,
                'title'    => $title,
                'position' => $position,
            ],
        ], 201);
    }

    /** PATCH /lanes/{id} – umbenennen. */
    public function update(int $id): void
    {
        $this->findLane($id);
        $title = $this->requireString('title', 255);

        $this->db->run('UPDATE lane SET title = :title WHERE id = :id', ['title' => $title, 'id' => $id]);
        Response::json(['lane' => ['id' => $id, 'title' => $title]]);
    }

    /** PATCH /lanes/{id}/move – innerhalb des Boards an 0-basierte Position. */
    public function move(int $id): void
    {
        $lane  = $this->findLane($id);
        $index = $this->requireInt('index');

        $position = $this->scope((int) $lane['board_id'])->reserveSlot($id, $index);

        $this->db->run('UPDATE lane SET position = :position WHERE id = :id', ['position' => $position, 'id' => $id]);
        Response::json(['lane' => ['id' => $id, 'position' => $position]]);
    }

    /**
     * DELETE /lanes/{id} – nur erlaubt, wenn die Lane leer ist.
     * Bewusst inkl. archivierter Karten: der FK kaskadiert (ON DELETE CASCADE),
     * ein Löschen würde also auch archivierte Karten still entfernen.
     */
    public function delete(int $id): void
    {
        $this->findLane($id);

        $cardCount = (int) $this->db->fetchOne(
            'SELECT COUNT(*) AS n FROM card WHERE lane_id = :id',
            ['id' => $id]
        )['n'];
        if ($cardCount > 0) {
            throw ApiException::conflict('Lane ist nicht leer. Bitte zuerst alle Karten (auch archivierte) verschieben oder löschen.');
        }

        $this->db->run('DELETE FROM lane WHERE id = :id', ['id' => $id]);
        Response::noContent();
    }

    private function scope(int $boardId): OrderedTable
    {
        return new OrderedTable($this->db, 'lane', 'board_id = :board_id', ['board_id' => $boardId]);
    }

    /**
     * @return array<string,mixed>
     */
    private function findLane(int $id): array
    {
        $lane = $this->db->fetchOne('SELECT id, board_id, title, position FROM lane WHERE id = :id', ['id' => $id]);
        if ($lane === null) {
            throw ApiException::notFound('Lane nicht gefunden.');
        }

        return $lane;
    }

    private function requireBoard(int $id): void
    {
        $board = $this->db->fetchOne('SELECT id FROM board WHERE id = :id', ['id' => $id]);
        if ($board === null) {
            throw ApiException::notFound('Board nicht gefunden.');
        }
    }
}
