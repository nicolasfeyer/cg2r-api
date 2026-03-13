<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class PeopleController extends Controller
{
    #[OA\Get(
        path: '/people/results',
        operationId: 'getPeopleResults',
        summary: 'Get the full election career for a person',
        description: 'Returns every election the person participated in, with their panachage breakdown per election.',
        tags: ['People'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'query',
                required: true,
                description: 'Person identifier',
                schema: new OA\Schema(type: 'integer', example: 42)
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Career data keyed by election year',
                content: new OA\JsonContent(type: 'object')
            ),
        ]
    )]
    public function results(Request $request): JsonResponse
    {
        $person_id = $request->query('id', '');

        $sql = "
            SELECT
                e.label     AS election_name,
                YEAR(e.election_date) AS election_year,
                c.id        AS candidacy_id,
                CONCAT(LPAD(l.list_number, 2, '0'), '.', LPAD(c.candidate_position, 2, '0')) AS candidate_number,
                c.ballot_name,
                c.profession,
                c.compact_votes,
                c.elected,
                c.incumbent,
                (SELECT GROUP_CONCAT(party_id ORDER BY party_id ASC SEPARATOR '-')
                 FROM list_party_affiliation WHERE list_id = l.id) AS candidate_party_group,

                IFNULL(
                    (SELECT GROUP_CONCAT(party_id ORDER BY party_id ASC SEPARATOR '-')
                     FROM list_party_affiliation WHERE list_id = source_list.id),
                'S/EN-T.') AS source_party_id,
                source_list.list_number AS source_list_number,

                IFNULL(SUM(mbr.vote_count), 0) AS votes_received,

                ROUND(
                    (IFNULL(SUM(mbr.vote_count), 0) / NULLIF(MAX(src_stats.total_distributed_votes), 0)) * 100,
                    3
                ) AS score_percentage

            FROM candidacies c
            JOIN lists l ON c.list_id = l.id
            JOIN elections e ON l.election_id = e.id
            LEFT JOIN modified_ballot_results mbr ON c.id = mbr.candidacy_id
            LEFT JOIN lists source_list ON mbr.source_list_id = source_list.id

            LEFT JOIN (
                SELECT
                    mbr_sub.source_list_id,
                    l_sub.election_id,
                    SUM(mbr_sub.vote_count) AS total_distributed_votes
                FROM modified_ballot_results mbr_sub
                JOIN candidacies c_sub ON mbr_sub.candidacy_id = c_sub.id
                JOIN lists l_sub ON c_sub.list_id = l_sub.id
                JOIN elections e ON l_sub.election_id = e.id
                WHERE e.power = 'legislative'
                GROUP BY mbr_sub.source_list_id, l_sub.election_id
            ) AS src_stats ON src_stats.election_id = e.id
                          AND src_stats.source_list_id <=> mbr.source_list_id

            LEFT JOIN (
                SELECT c_inner.list_id
                FROM candidacies c_inner
                LEFT JOIN (
                    SELECT candidacy_id, SUM(vote_count) AS votes
                    FROM modified_ballot_results
                    GROUP BY candidacy_id
                ) v_inner ON c_inner.id = v_inner.candidacy_id
                GROUP BY c_inner.list_id
            ) AS list_stats ON c.list_id = list_stats.list_id

            WHERE c.person_id = ? AND e.power = 'legislative'

            GROUP BY
                e.id, e.label, e.election_date,
                c.id, c.ballot_name, c.profession, c.compact_votes, c.elected, c.incumbent,
                c.candidate_position, l.id, l.list_number,
                source_list.id, source_list.list_number
            ORDER BY
                e.election_date DESC,
                ISNULL(source_list_number),
                source_list_number;
        ";

        $results = collect(DB::select($sql, [$person_id]));

        $electionsData = [];

        foreach ($results->groupBy('election_year') as $year => $rows) {
            $partiesHeader = $rows
                ->pluck('source_party_id')
                ->reject(fn($party) => $party === 'S/EN-T.')
                ->unique()
                ->values()
                ->toArray();

            $baseInfo = $rows->first();

            $candidateRow = [
                'number' => $baseInfo->candidate_number,
                'name' => $baseInfo->ballot_name,
                'profession' => $baseInfo->profession,
                'compact' => $baseInfo->compact_votes,
                'elected' => (bool) $baseInfo->elected,
                'incumbent' => (bool) $baseInfo->incumbent,
                'party_group' => $baseInfo->candidate_party_group,
                'panachage' => [],
                'sans_entete' => 0,
                'total' => $baseInfo->compact_votes,
            ];

            foreach ($rows as $row) {
                $cellData = [
                    'votes' => (int) $row->votes_received,
                    'score' => (float) $row->score_percentage,
                ];

                if ($row->source_party_id === 'S/EN-T.') {
                    $candidateRow['sans_entete'] = $cellData;
                } else {
                    $candidateRow['panachage'][$row->source_party_id] = $cellData;
                }

                $candidateRow['total'] += $row->votes_received;
            }

            $electionsData[$year] = [
                'election_name' => $baseInfo->election_name,
                'headers' => $partiesHeader,
                'candidate' => $candidateRow,
            ];
        }

        return response()->json($electionsData);
    }

    #[OA\Get(
        path: '/people/weathercocks',
        operationId: 'getPeopleWeathercock',
        summary: 'Get candidates who changed party affiliation across elections',
        description: 'A "weathercock" is a person who ran under at least two different parties across multiple legislative elections.',
        tags: ['People'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'List of weathercock candidates',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'person_id', type: 'integer', example: 42),
                            new OA\Property(property: 'known_names', type: 'array', items: new OA\Items(type: 'string')),
                            new OA\Property(property: 'total_elections', type: 'integer', example: 3),
                            new OA\Property(
                                property: 'history',
                                type: 'array',
                                items: new OA\Items(
                                    properties: [
                                        new OA\Property(property: 'year', type: 'integer', example: 2016),
                                        new OA\Property(property: 'name', type: 'string', example: 'DUPONT Marie'),
                                        new OA\Property(property: 'list_id', type: 'integer', example: 17),
                                        new OA\Property(property: 'elected', type: 'boolean', example: false),
                                    ]
                                )
                            ),
                        ]
                    )
                )
            ),
        ]
    )]
    public function weathercocks(): JsonResponse
    {
        $sql = "
            SELECT
                p.id AS person_id,
                GROUP_CONCAT(c.ballot_name ORDER BY e.election_date ASC SEPARATOR ' / ') AS candidate_names,
                COUNT(e.id) AS total_elections,
                GROUP_CONCAT(l.election_id ORDER BY e.election_date ASC SEPARATOR ',') AS election_years,
                GROUP_CONCAT(c.ballot_name  ORDER BY e.election_date ASC SEPARATOR ',') AS names_history,
                GROUP_CONCAT(c.elected      ORDER BY e.election_date ASC SEPARATOR ',') AS elected_list,
                GROUP_CONCAT(c.list_id      ORDER BY e.election_date ASC SEPARATOR ',') AS list_ids

            FROM people p
            JOIN candidacies c ON p.id = c.person_id
            JOIN lists l       ON c.list_id = l.id
            JOIN elections e   ON l.election_id = e.id

            WHERE p.id IN (
                SELECT stats.person_id
                FROM (
                    SELECT
                        c2.person_id,
                        COUNT(DISTINCT l2.election_id)    AS total_elections,
                        COUNT(DISTINCT lpa.party_id)      AS total_partisan_affiliations
                    FROM candidacies c2
                    JOIN lists l2 ON c2.list_id = l2.id
                    JOIN elections e ON l2.election_id = e.id
                    LEFT JOIN list_party_affiliation lpa ON l2.id = lpa.list_id
                    WHERE e.power = 'legislative'
                    GROUP BY c2.person_id
                ) AS stats
                JOIN (
                    SELECT person_id, MAX(participations) AS max_loyalty
                    FROM (
                        SELECT c3.person_id, lpa2.party_id, COUNT(DISTINCT l3.election_id) AS participations
                        FROM candidacies c3
                        JOIN lists l3 ON c3.list_id = l3.id
                        JOIN list_party_affiliation lpa2 ON l3.id = lpa2.list_id
                        JOIN elections e ON l3.election_id = e.id
                        WHERE e.power = 'legislative'
                        GROUP BY c3.person_id, lpa2.party_id
                    ) p_stats
                    GROUP BY person_id
                ) AS loyalty ON stats.person_id = loyalty.person_id
                WHERE stats.total_elections > 1
                  AND stats.total_partisan_affiliations > 0
                  AND loyalty.max_loyalty < stats.total_elections
            ) AND e.power = 'legislative'

            GROUP BY p.id
            HAVING COUNT(DISTINCT e.id) > 1;
        ";

        $rawResults = DB::select($sql);

        $formatted = collect($rawResults)->map(function ($row) {
            $years = explode(',', $row->election_years);
            $names = explode(',', $row->names_history);
            $listIds = explode(',', $row->list_ids);
            $electedList = explode(',', $row->elected_list);

            $history = [];
            foreach ($years as $index => $year) {
                $history[] = [
                    'year' => (int) $year,
                    'name' => $names[$index] ?? '',
                    'list_id' => (int) ($listIds[$index] ?? 0),
                    'elected' => (bool) ($electedList[$index] ?? 0),
                ];
            }

            return [
                'person_id' => (int) $row->person_id,
                'known_names' => explode(' / ', $row->candidate_names),
                'total_elections' => (int) $row->total_elections,
                'history' => $history,
            ];
        });

        return response()->json($formatted);
    }
}
