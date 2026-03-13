<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ComputesSeatAllocation;
use App\Models\Analytics\TradeBalance;
use App\Models\Analytics\VotingBreakdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class AnalyticsController extends Controller
{
    use ComputesSeatAllocation;

    #[OA\Get(
        path: '/elections/{power}/{year}/votes',
        operationId: 'getVotingDetails',
        summary: 'Get the full voting breakdown (suffrage counts) per list',
        description: "Breaks down each list's total votes into: nominative modified, nominative without header, nominative compact, supplementary compact, supplementary modified, and grand total.",
        tags: ['Analysis'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Voting detail rows per list'),
        ]
    )]
    public function votes(string $power, int $year): JsonResponse
    {
        $sql = '
            SELECT
                l.list_number,
                l.list_label,
                l.short_label,

                -- Nominative votes from modified ballots (with header)
                IFNULL(SUM_MOD_NOM.votes_modifiees, 0)    AS nomin_modified,

                -- Nominative votes from ballots without header
                IFNULL(SUM_MOD_NOM.votes_sans_entete, 0)  AS nomin_without_header,

                -- Nominative compact votes: candidates × compact ballots
                (CAND_STATS.num_candidates * CAND_STATS.compact_ballots) AS nomin_compact,

                -- Supplementary compact votes: (seats − candidates) × compact ballots
                ((e.seats - CAND_STATS.num_candidates) * CAND_STATS.compact_ballots) AS compl_compact,

                -- Supplementary votes from modified ballots
                l.supplementary_votes AS compl_modified,

                -- Grand total
                (
                    IFNULL(SUM_MOD_NOM.votes_modifiees, 0) +
                    IFNULL(SUM_MOD_NOM.votes_sans_entete, 0) +
                    (e.seats * CAND_STATS.compact_ballots) +
                    l.supplementary_votes
                ) AS total

            FROM lists l
            JOIN elections e ON l.election_id = e.id

            LEFT JOIN (
                SELECT list_id, COUNT(id) AS num_candidates, MAX(compact_votes) AS compact_ballots
                FROM candidacies
                GROUP BY list_id
            ) AS CAND_STATS ON l.id = CAND_STATS.list_id

            LEFT JOIN (
                SELECT
                    c.list_id,
                    SUM(CASE WHEN mbr.source_list_id IS NOT NULL THEN mbr.vote_count ELSE 0 END) AS votes_modifiees,
                    SUM(CASE WHEN mbr.source_list_id IS NULL THEN mbr.vote_count ELSE 0 END)     AS votes_sans_entete
                FROM modified_ballot_results mbr
                JOIN candidacies c ON mbr.candidacy_id = c.id
                GROUP BY c.list_id
            ) AS SUM_MOD_NOM ON l.id = SUM_MOD_NOM.list_id

            WHERE YEAR(e.election_date) = ? AND e.power = ?
            ORDER BY l.list_number;
        ';

        return response()->json(array_map(
            fn($row) => VotingBreakdown::fromDatabase($row),
            DB::select($sql, [$year, $power])
        ));
    }

    #[OA\Get(
        path: '/elections/{power}/{year}/external-support',
        operationId: 'getExternalSupportDetails',
        summary: 'Get cross-list vote transfers for an election (panachage matrix)',
        description: 'Returns for each target list how many votes it received from each source list and from blank ballots.',
        tags: ['Analysis'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Panachage matrix',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            description: 'One entry per receiving list, with columns for each source',
                            items: new OA\Items(type: 'object')
                        ),
                        new OA\Property(
                            property: 'sources',
                            type: 'array',
                            description: 'List of all donor list numbers',
                            items: new OA\Items(type: 'integer')
                        ),
                    ]
                )
            ),
        ]
    )]
    public function externalSupport(string $power, int $year): JsonResponse
    {
        $sql = '
            SELECT
                target_list.list_number AS target_list_number,
                source_list.list_number AS source_list_number,
                SUM(mbr.vote_count)     AS votes_given
            FROM modified_ballot_results mbr
            JOIN candidacies c          ON mbr.candidacy_id = c.id
            JOIN lists target_list      ON c.list_id = target_list.id
            JOIN elections e            ON e.id = target_list.election_id
            LEFT JOIN lists source_list ON mbr.source_list_id = source_list.id
            WHERE YEAR(e.election_date) = ? AND e.power = ?
              AND (mbr.source_list_id != c.list_id OR mbr.source_list_id IS NULL)
            GROUP BY
                target_list.id, target_list.list_number,
                source_list.id, source_list.list_number
            ORDER BY target_list.list_number;
        ';

        $results = DB::select($sql, [$year, $power]);

        $formattedData = [];
        $allSources = [];

        foreach ($results as $row) {
            $target = $row->target_list_number;
            $source = $row->source_list_number;
            $votes = (int) $row->votes_given;

            if (!isset($formattedData[$target])) {
                $formattedData[$target] = ['list_number' => $target, 'total_external' => 0];
            }

            $formattedData[$target][$source] = $votes;
            $formattedData[$target]['total_external'] += $votes;

            if (!in_array($source, $allSources)) {
                $allSources[] = $source;
            }
        }

        return response()->json([
            'data' => array_values($formattedData),
            'sources' => $allSources,
        ]);
    }

    #[OA\Get(
        path: '/elections/{power}/{year}/trade-balance',
        operationId: 'getTradeBalance',
        summary: 'Get the vote trade balance for each list',
        description: 'Returns incoming votes (received from other lists), outgoing votes (given to other lists), and the net score for each list.',
        tags: ['Analysis'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Trade balance per list'),
        ]
    )]
    public function tradeBalance(string $power, int $year): JsonResponse
    {
        $sql = '
            SELECT
                l.list_number,
                COALESCE(l.short_label, l.list_label)    AS party_name,
                IFNULL(inc.incoming_votes, 0)            AS incoming_votes,
                IFNULL(outg.outgoing_votes, 0)           AS outgoing_votes,
                (IFNULL(inc.incoming_votes, 0) - IFNULL(outg.outgoing_votes, 0)) AS net_score
            FROM lists l

            LEFT JOIN (
                SELECT c.list_id, SUM(mbr.vote_count) AS incoming_votes
                FROM modified_ballot_results mbr
                JOIN candidacies c ON mbr.candidacy_id = c.id
                WHERE mbr.source_list_id != c.list_id OR mbr.source_list_id IS NULL
                GROUP BY c.list_id
            ) inc ON l.id = inc.list_id

            LEFT JOIN (
                SELECT mbr.source_list_id, SUM(mbr.vote_count) AS outgoing_votes
                FROM modified_ballot_results mbr
                JOIN candidacies c ON mbr.candidacy_id = c.id
                WHERE mbr.source_list_id != c.list_id
                GROUP BY mbr.source_list_id
            ) outg ON l.id = outg.source_list_id

            JOIN elections e ON l.election_id = e.id

            WHERE YEAR(e.election_date) = ? AND e.power = ?
            ORDER BY l.list_number;
        ';

        return response()->json(array_map(
            fn($row) => TradeBalance::fromDatabase($row),
            DB::select($sql, [$year, $power])
        ));
    }

    #[OA\Get(
        path: '/elections/{power}/seats/history',
        operationId: 'getSeatsEvolution',
        summary: 'Get seat count evolution across all elections for a power type',
        description: 'Returns for each election year a map of party group → seats won and votes obtained.',
        tags: ['Analysis'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Nested object keyed by year → party group → { seats, votes, listId }',
                content: new OA\JsonContent(type: 'object')
            ),
        ]
    )]
    public function seatsHistory(string $power): JsonResponse
    {
        $elections = DB::select('
            SELECT id, YEAR(election_date) AS year
            FROM elections
            WHERE power = ?
            ORDER BY election_date ASC
        ', [$power]);

        $res = [];

        foreach ($elections as $election) {
            $year = $election->year;
            $rows = $this->getSeatSummaryRows($power, $year);

            foreach ($rows as $row) {
                $groupId = $row->party_group ?? 'indep_' . $row->list_id;

                if (!isset($res[$year])) {
                    $res[$year] = [];
                }

                $res[$year][$groupId] = [
                    'seats' => (int) $row->seats_won,
                    'votes' => (int) $row->party_votes,
                    'listId' => $row->list_id,
                ];
            }
        }

        return response()->json($res);
    }

    #[OA\Get(
        path: '/elections/{power}/candidates/history',
        operationId: 'getCandidatesEvolution',
        summary: 'Get elected candidates evolution across all elections',
        description: 'Returns a map of year → person_id → candidate data, plus a people metadata map.',
        tags: ['Analysis'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Evolution object with elected candidates per year',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'evolution', type: 'object', description: 'Keyed by year → person_id → candidate data'),
                        new OA\Property(property: 'people', type: 'object', description: 'Keyed by person_id → { name, gender, age }'),
                    ]
                )
            ),
        ]
    )]
    public function candidatesHistory(string $power): JsonResponse
    {
        $elections = DB::select('
            SELECT id, YEAR(election_date) AS year
            FROM elections
            WHERE power = ?
            ORDER BY election_date ASC
        ', [$power]);

        $res = [];
        $peopleMeta = [];

        foreach ($elections as $election) {
            $year = $election->year;

            $candidates = DB::select('
                SELECT
                    p.id AS person_id,
                    p.gender,
                    (YEAR(e.election_date) - p.birth_year) AS age,
                    c.ballot_name,
                    c.elected,
                    c.incumbent,
                    l.id AS list_id,
                    l.list_number,
                    c.party_if_alliance,
                    (c.compact_votes + COALESCE(SUM_MOD.votes, 0)) AS total_votes,
                    (SELECT GROUP_CONCAT(party_id ORDER BY party_id ASC)
                     FROM list_party_affiliation
                     WHERE list_id = l.id) AS party_ids
                FROM candidacies c
                JOIN people p ON c.person_id = p.id
                JOIN lists l ON c.list_id = l.id
                JOIN elections e ON l.election_id = e.id
                LEFT JOIN (
                    SELECT candidacy_id, SUM(vote_count) AS votes
                    FROM modified_ballot_results
                    GROUP BY candidacy_id
                ) AS SUM_MOD ON c.id = SUM_MOD.candidacy_id
                WHERE e.id = ? AND c.elected = 1
                GROUP BY
                    p.id, p.gender, p.birth_year, c.ballot_name, c.elected, c.incumbent,
                    l.id, l.list_number, c.party_if_alliance, l.short_label, l.list_label,
                    e.election_date, c.compact_votes, SUM_MOD.votes
            ', [$election->id]);

            foreach ($candidates as $cand) {
                if (!isset($res[$year])) {
                    $res[$year] = [];
                }

                $res[$year][$cand->person_id] = [
                    'votes' => (int) $cand->total_votes,
                    'elected' => (bool) $cand->elected,
                    'incumbent' => (bool) $cand->incumbent,
                    'party_if_alliance' => $cand->party_if_alliance ? (int) $cand->party_if_alliance : null,
                    'party_ids' => $cand->party_ids ? array_map('intval', explode(',', $cand->party_ids)) : [],
                    'list_id' => $cand->list_id,
                    'list_number' => $cand->list_number,
                ];

                $peopleMeta[$cand->person_id] = [
                    'name' => $cand->ballot_name,
                    'gender' => $cand->gender,
                    'age' => $cand->age,
                ];
            }
        }

        return response()->json([
            'evolution' => $res,
            'people' => $peopleMeta,
        ]);
    }
}
