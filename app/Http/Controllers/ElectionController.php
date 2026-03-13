<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ComputesSeatAllocation;
use App\Models\Elections\Election;
use App\Models\Elections\ElectionDetailedResult;
use App\Models\Elections\ElectionList;
use App\Models\Elections\ElectionSeatSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class ElectionController extends Controller
{
    use ComputesSeatAllocation;

    // -----------------------------------------------------------------------
    // Public endpoints
    // -----------------------------------------------------------------------

    #[OA\Get(
        path: '/elections/{power}',
        operationId: 'listElectionYears',
        summary: 'List all elections for a given power type',
        tags: ['Elections'],
        parameters: [
            new OA\Parameter(
                name: 'power',
                in: 'path',
                required: true,
                description: 'Type of political power',
                schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'List of elections ordered by date descending',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/Election')
                )
            ),
        ]
    )]
    public function index(string $power): JsonResponse
    {
        $years = DB::select('
            SELECT election_date, YEAR(election_date) AS election_year, label, available, info, warning, seats
            FROM elections e
            WHERE e.power = ?
            ORDER BY election_date DESC
        ', [$power]);

        $models = array_map(
            fn($row) => Election::fromDatabase($row),
            $years
        );

        return response()->json($models);
    }

    #[OA\Get(
        path: '/elections/{power}/lists',
        operationId: 'getListsMeta',
        summary: 'Get metadata for all lists of a power type across all elections',
        tags: ['Elections'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Object keyed by list_id containing list metadata',
                content: new OA\JsonContent(type: 'object')
            ),
        ]
    )]
    public function lists(string $power): JsonResponse
    {
        $rows = DB::select('
            SELECT l.id AS list_id, l.list_number, l.list_label, l.short_label, l.color, e.election_date
            FROM lists l
            JOIN elections e ON l.election_id = e.id
            WHERE e.power = ?
            ORDER BY e.election_date DESC, l.list_number ASC
        ', [$power]);

        $meta = [];
        foreach ($rows as $list) {
            $meta[$list->list_id] = [
                'list_number' => $list->list_number,
                'list_label' => $list->list_label,
                'short_label' => $list->short_label,
                'color' => $list->color,
            ];
        }

        return response()->json($meta);
    }

    #[OA\Get(
        path: '/elections/{power}/{year}/summary',
        operationId: 'getElectionSummary',
        summary: 'Get the seat allocation summary for a specific election',
        description: 'Returns seat counts per list, computed with the Hare quota (≤ 2001) or Hagenbach-Bischoff quota (> 2001).',
        tags: ['Results'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, description: 'Election year', schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Seat summary',
                content: new OA\JsonContent(
                    required: ['election_year', 'total_seats', 'results'],
                    properties: [
                        new OA\Property(property: 'election_year', type: 'integer', example: 2021),
                        new OA\Property(property: 'total_seats', type: 'integer', example: 110),
                        new OA\Property(
                            property: 'results',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/ElectionSeatSummary')
                        ),
                    ]
                )
            ),
        ]
    )]
    public function summary(string $power, int $year): JsonResponse
    {
        $results = $this->getSeatSummaryRows($power, $year);

        $models = array_map(
            fn($row) => ElectionSeatSummary::fromDatabase($row),
            $results
        );

        $election = DB::table('elections')->whereYear('election_date', $year)->where('power', $power)->first();

        return response()->json([
            'election_year' => (int) explode('-', $election->election_date)[0],
            'total_seats' => $election->seats,
            'results' => $models,
        ]);
    }

    #[OA\Get(
        path: '/elections/{power}/{year}/lists',
        operationId: 'listsByElectionYear',
        summary: 'List all party lists participating in an election',
        tags: ['Elections'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lists ordered by list number',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/ElectionList'))
            ),
            new OA\Response(response: 400, description: 'Invalid query parameters'),
        ]
    )]
    public function yearLists(string $power, int $year): JsonResponse
    {
        if (!in_array($power, ['executive', 'legislative'], true)) {
            return response()->json(['error' => 'Invalid value for parameter: power'], 400);
        }

        $rows = DB::select('
            SELECT l.id, l.list_number, l.list_label, l.short_label, l.color
            FROM lists l
            JOIN elections e ON l.election_id = e.id
            WHERE YEAR(e.election_date) = ? AND e.power = ?
            ORDER BY list_number ASC
        ', [$year, $power]);

        $models = array_map(
            fn($row) => ElectionList::fromDatabase($row),
            $rows
        );

        return response()->json($models);
    }

    #[OA\Get(
        path: '/elections/{power}/{year}/{list_no}/results',
        operationId: 'getDetailedResults',
        summary: 'Get detailed candidate results for a specific list',
        description: 'Returns each candidate with their panachage breakdown: votes received from each list, from blank ballots, and from compact ballots.',
        tags: ['Results'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
            new OA\Parameter(name: 'list_no', in: 'path', required: true, description: 'List number', schema: new OA\Schema(type: 'integer', example: 3)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Candidate results ordered by total votes descending',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/ElectionDetailedResult'))
            ),
        ]
    )]
    public function results(string $power, int $year, int $list_no): JsonResponse
    {
        $participatingLists = DB::select('
            SELECT l.list_number
            FROM lists l
            JOIN elections e ON e.id = l.election_id
            WHERE YEAR(e.election_date) = ? AND e.power = ?
            ORDER BY list_number ASC
        ', [$year, $power]);

        $pivotColumns = '';
        foreach ($participatingLists as $list) {
            $colName = str_pad($list->list_number, 2, '0', STR_PAD_LEFT);
            $pivotColumns .= "SUM(CASE WHEN l_src.list_number = {$list->list_number} THEN mbr.vote_count ELSE 0 END) AS '{$colName}', \n";
        }

        $sql = "
            SELECT
                CONCAT(LPAD(l_own.list_number, 2, '0'), '.', LPAD(c.candidate_position, 2, '0')) AS no_candidate,
                c.ballot_name AS name,
                c.incumbent,
                c.party_if_alliance,
                {$pivotColumns}
                SUM(CASE WHEN mbr.source_list_id IS NULL THEN mbr.vote_count ELSE 0 END) AS without_header,
                c.compact_votes AS compact,
                (SUM(IFNULL(mbr.vote_count, 0)) + c.compact_votes) AS total
            FROM candidacies c
            JOIN lists l_own ON c.list_id = l_own.id
            JOIN elections e ON l_own.election_id = e.id
            LEFT JOIN modified_ballot_results mbr ON c.id = mbr.candidacy_id
            LEFT JOIN lists l_src ON mbr.source_list_id = l_src.id
            WHERE YEAR(e.election_date) = ?
              AND l_own.list_number = ?
              AND e.power = ?
            GROUP BY
                c.id, c.candidate_position, c.ballot_name,
                c.incumbent, c.party_if_alliance, c.compact_votes, l_own.list_number
            ORDER BY total DESC, c.candidate_position
        ";

        $rows = DB::select($sql, [$year, $list_no, $power]);

        $listNumbers = array_map(fn($l) => $l->list_number, $participatingLists);

        $models = array_map(
            fn($row) => new ElectionDetailedResult($row, $listNumbers),
            $rows
        );

        return response()->json($models);
    }
}
