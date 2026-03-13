<?php

namespace App\Http\Controllers;

use App\Models\Candidacies\CandidacySummary;
use App\Models\Candidacies\CandidateScatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class CandidacyController extends Controller
{
    #[OA\Get(
        path: '/candidacies/{power}/{year}/scatter',
        operationId: 'getCandidateScatterByYear',
        summary: 'Get candidate scatter data for a specific election year',
        description: 'Returns votes, age, gender, and relative performance for every candidate in the given election.',
        tags: ['Candidacies'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2021)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Candidate scatter data ordered by relative performance descending',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/CandidateScatter'))
            ),
        ]
    )]
    #[OA\Get(
        path: '/candidacies/{power}/scatter',
        operationId: 'getCandidateScatterAllYears',
        summary: 'Get candidate scatter data across all election years',
        tags: ['Candidacies'],
        parameters: [
            new OA\Parameter(name: 'power', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['legislative', 'executive'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Candidate scatter data for all years',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/CandidateScatter'))
            ),
        ]
    )]
    #[OA\Schema(schema: 'CandidateScatter', ref: CandidateScatter::class)]
    public function scatter(string $power, ?int $year = null): JsonResponse
    {
        $yearFilter = $year ? 'WHERE YEAR(e.election_date) = ? AND e.power = ?' : 'WHERE e.power = ?';
        $yearFilterInner = $year ? 'WHERE YEAR(e_inner.election_date) = ? AND e_inner.power = ?' : 'WHERE e_inner.power = ?';

        $sql = "
            SELECT
                cv.election_year,
                cv.candidacy_id,
                cv.ballot_name,
                cv.list_number,
                cv.party_name,
                cv.gender,
                cv.age,
                cv.elected,
                cv.incumbent,
                cv.total_votes,
                -- Performance = (candidate votes / list average) × 100
                ROUND((cv.total_votes / NULLIF(la.list_avg_votes, 0)) * 100, 1) AS relative_performance
            FROM (
                -- 1. Total votes and metadata for each candidate
                SELECT
                    YEAR(e.election_date) AS election_year,
                    c.id                 AS candidacy_id,
                    c.list_id,
                    l.list_number,
                    COALESCE(l.short_label, l.list_label) AS party_name,
                    c.ballot_name,
                    c.elected,
                    c.incumbent,
                    p.gender,
                    (YEAR(e.election_date) - p.birth_year) AS age,
                    (c.compact_votes + COALESCE(SUM(mbr.vote_count), 0)) AS total_votes
                FROM candidacies c
                JOIN people p  ON c.person_id = p.id
                JOIN lists l   ON c.list_id = l.id
                JOIN elections e ON l.election_id = e.id
                LEFT JOIN modified_ballot_results mbr ON c.id = mbr.candidacy_id
                $yearFilter
                GROUP BY
                    c.id, c.list_id, l.list_number, party_name, c.ballot_name,
                    c.elected, c.incumbent, p.gender, age, c.compact_votes, election_year
            ) AS cv
            JOIN (
                -- 2. Average votes per list
                SELECT
                    c_inner.list_id,
                    AVG(c_inner.compact_votes + COALESCE(mbr_sum.votes, 0)) AS list_avg_votes
                FROM candidacies c_inner
                JOIN lists l_inner    ON c_inner.list_id = l_inner.id
                JOIN elections e_inner ON l_inner.election_id = e_inner.id
                LEFT JOIN (
                    SELECT candidacy_id, SUM(vote_count) AS votes
                    FROM modified_ballot_results
                    GROUP BY candidacy_id
                ) mbr_sum ON c_inner.id = mbr_sum.candidacy_id
                $yearFilterInner
                GROUP BY c_inner.list_id
            ) AS la ON cv.list_id = la.list_id
            ORDER BY election_year DESC, relative_performance DESC;
        ";

        $params = $year ? [$year, $power, $year, $power] : [$power, $power];

        return response()->json(array_map(
            fn($row) => CandidateScatter::fromDatabase($row),
            DB::select($sql, $params)
        ));
    }

    #[OA\Get(
        path: '/candidacies',
        operationId: 'searchCandidate',
        summary: 'Search candidates by name or profession',
        tags: ['Candidacies'],
        parameters: [
            new OA\Parameter(
                name: 'q',
                in: 'query',
                required: true,
                description: 'Search term (minimum 3 characters)',
                schema: new OA\Schema(type: 'string', minLength: 3, example: 'Dupont')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Matching people grouped by person_id',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/CandidacySummary'))
            ),
            new OA\Response(
                response: 400,
                description: 'Search term too short',
                content: new OA\JsonContent(
                    properties: [new OA\Property(property: 'error', type: 'string')]
                )
            ),
        ]
    )]
    public function search(Request $request): JsonResponse
    {
        $term = $request->query('q', '');

        if (strlen($term) < 3) {
            return response()->json([
                'error' => 'The search term must be at least 3 characters long.',
            ], 400);
        }

        $sql = '
            SELECT
                p.id AS person_id,
                GROUP_CONCAT(DISTINCT c.ballot_name COLLATE utf8_bin ORDER BY e.election_date DESC SEPARATOR \' $$$ \') AS known_names,
                GROUP_CONCAT(DISTINCT c.profession  COLLATE utf8_bin ORDER BY e.election_date DESC SEPARATOR \' $$$ \') AS known_professions,
                COUNT(c.id)                  AS total_campaigns,
                MAX(YEAR(e.election_date))   AS last_campaign_year
            FROM people p
            JOIN candidacies c ON p.id = c.person_id
            JOIN lists l       ON c.list_id = l.id
            JOIN elections e   ON l.election_id = e.id
            WHERE c.ballot_name LIKE ?
               OR c.profession  LIKE ?
            GROUP BY p.id
            ORDER BY last_campaign_year DESC, known_names ASC;
        ';

        $wildcard = "%{$term}%";

        return response()->json(array_map(
            fn($row) => CandidacySummary::fromDatabase($row),
            DB::select($sql, [$wildcard, $wildcard])
        ));
    }
}
