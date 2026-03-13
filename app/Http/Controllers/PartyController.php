<?php

namespace App\Http\Controllers;

use App\Models\Parties\Party;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class PartyController extends Controller
{
    #[OA\Get(
        path: '/parties',
        operationId: 'getPartiesMeta',
        summary: 'Get all parties with their historical names and colors',
        tags: ['Parties'],
        responses: [
            new OA\Response(response: 200, description: 'List of party history records'),
        ]
    )]
    public function index(): JsonResponse
    {
        $sql = '
            SELECT
                ph.id,
                p.id   AS party_id,
                ph.name,
                ph.short_name,
                ph.color,
                ph.valid_from,
                ph.valid_to
            FROM parties p
            JOIN party_history ph ON p.id = ph.party_id;
        ';

        return response()->json(array_map(
            fn($row) => Party::fromDatabase($row),
            DB::select($sql)
        ));
    }
}
