<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\CardPresenter;
use Kabin\Database;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;
use Kabin\Repository\OrderedTable;

/**
 * Karten: anlegen, bearbeiten, innerhalb/zwischen Lanes verschieben,
 * archivieren und reaktivieren, löschen.
 *
 * headline/body werden als rohes Markdown gespeichert; das Rendern zu
 * sicherem HTML passiert erst bei der Ausgabe (CardPresenter).
 */
final class CardController extends Controller
{
    private CardPresenter $cards;

    public function __construct(Database $db, Request $request, CardPresenter $cards)
    {
        parent::__construct($db, $request);
        $this->cards = $cards;
    }

    /** GET /cards/{id} – einzelne Karte (roh + gerendert). */
    public function show(int $id): void
    {
        Response::json(['card' => $this->cards->present($this->findCard($id))]);
    }

    /** POST /cards – Karte in einer Lane anlegen (ans Ende der aktiven Karten). */
    public function create(): void
    {
        $laneId = $this->requireInt('lane_id');
        $this->requireLane($laneId);

        $headline = $this->requireString('headline');
        $body     = $this->optionalString('body') ?? '';

        $position = $this->activeScope($laneId)->appendPosition();

        $this->db->run(
            'INSERT INTO card (lane_id, headline, body, position) VALUES (:lane_id, :headline, :body, :position)',
            ['lane_id' => $laneId, 'headline' => $headline, 'body' => $body, 'position' => $position]
        );

        Response::json(['card' => $this->cards->present($this->findCard($this->db->lastInsertId()))], 201);
    }

    /** PATCH /cards/{id} – headline/body bearbeiten. */
    public function update(int $id): void
    {
        $this->findCard($id);

        $headline = $this->optionalString('headline');
        $body     = $this->optionalString('body');

        if ($headline === null && $body === null) {
            throw ApiException::badRequest('Nichts zu aktualisieren.');
        }
        if ($headline !== null && $headline === '') {
            throw ApiException::badRequest("Feld 'headline' darf nicht leer sein.");
        }

        $sets   = [];
        $params = ['id' => $id];
        if ($headline !== null) {
            $sets[]             = 'headline = :headline';
            $params['headline'] = $headline;
        }
        if ($body !== null) {
            $sets[]         = 'body = :body';
            $params['body'] = $body;
        }

        $this->db->run('UPDATE card SET ' . \implode(', ', $sets) . ' WHERE id = :id', $params);
        Response::json(['card' => $this->cards->present($this->findCard($id))]);
    }

    /** PATCH /cards/{id}/move – in Ziel-Lane an 0-basierte Position. */
    public function move(int $id): void
    {
        $this->findCard($id);
        $targetLane = $this->requireInt('lane_id');
        $this->requireLane($targetLane);
        $index = $this->requireInt('index');

        $position = $this->activeScope($targetLane)->reserveSlot($id, $index);

        $this->db->run(
            'UPDATE card SET lane_id = :lane_id, position = :position WHERE id = :id',
            ['lane_id' => $targetLane, 'position' => $position, 'id' => $id]
        );

        Response::json(['card' => $this->cards->present($this->findCard($id))]);
    }

    /** POST /cards/{id}/archive – Karte archivieren. */
    public function archive(int $id): void
    {
        $this->findCard($id);
        $this->db->run('UPDATE card SET archived_at = NOW() WHERE id = :id AND archived_at IS NULL', ['id' => $id]);
        Response::json(['card' => $this->cards->present($this->findCard($id))]);
    }

    /** POST /cards/{id}/unarchive – Karte reaktivieren (ans Ende ihrer Lane). */
    public function unarchive(int $id): void
    {
        $card = $this->findCard($id);
        $position = $this->activeScope((int) $card['lane_id'])->appendPosition();

        $this->db->run(
            'UPDATE card SET archived_at = NULL, position = :position WHERE id = :id',
            ['position' => $position, 'id' => $id]
        );

        Response::json(['card' => $this->cards->present($this->findCard($id))]);
    }

    /** DELETE /cards/{id}. */
    public function delete(int $id): void
    {
        $this->findCard($id);
        $this->db->run('DELETE FROM card WHERE id = :id', ['id' => $id]);
        Response::noContent();
    }

    private function activeScope(int $laneId): OrderedTable
    {
        return new OrderedTable(
            $this->db,
            'card',
            'lane_id = :lane_id AND archived_at IS NULL',
            ['lane_id' => $laneId]
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function findCard(int $id): array
    {
        $card = $this->db->fetchOne(
            'SELECT id, lane_id, headline, body, position, archived_at FROM card WHERE id = :id',
            ['id' => $id]
        );
        if ($card === null) {
            throw ApiException::notFound('Karte nicht gefunden.');
        }

        return $card;
    }

    private function requireLane(int $id): void
    {
        $lane = $this->db->fetchOne('SELECT id FROM lane WHERE id = :id', ['id' => $id]);
        if ($lane === null) {
            throw ApiException::notFound('Lane nicht gefunden.');
        }
    }
}
