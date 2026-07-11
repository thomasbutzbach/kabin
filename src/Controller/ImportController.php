<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\Database;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;
use Kabin\TrelloImporter;

/**
 * Import von Board-Exporten. Aktuell: Trello (JSON).
 */
final class ImportController
{
    private Database $db;
    private Request $request;

    public function __construct(Database $db, Request $request)
    {
        $this->db      = $db;
        $this->request = $request;
    }

    /** POST /import/trello – Body: { "data": <Trello-Export> }. */
    public function trello(): void
    {
        $data = $this->request->input('data');
        if (!\is_array($data)) {
            throw ApiException::badRequest('Feld "data" mit dem Trello-Export erforderlich.');
        }

        $result = (new TrelloImporter($this->db))->import($data);
        Response::json(['import' => $result], 201);
    }
}
