<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ElectionController extends Controller
{
    public function latestSummary()
    {
        $sql = "
            SELECT
                list_summary.list_number AS 'list_number',
                list_summary.list_label AS 'list_label',
                list_summary.party_total AS 'party_votes',
                COUNT(winners.priority_value) AS 'seats_won'
            FROM (
                SELECT
                    l.id, l.list_number, l.list_label,
                    (l.supplementary_votes + (MAX(c.compact_votes) * 80) + IFNULL(SUM_MOD.votes, 0)) AS party_total
                FROM lists l
                JOIN candidacies c ON l.id = c.list_id
                LEFT JOIN (
                    SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                    FROM modified_ballot_results mbr
                    JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                    GROUP BY c_inner.list_id
                ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                WHERE l.election_id = 2026
                GROUP BY l.id, l.list_number, l.list_label, l.supplementary_votes
            ) AS list_summary
            LEFT JOIN (
                SELECT all_quotients.id, all_quotients.priority_value
                FROM (
                    SELECT
                        ls_inner.id,
                        (ls_inner.party_total / seq.n) AS priority_value
                    FROM (
                        SELECT
                            l2.id,
                            (l2.supplementary_votes + (MAX(c2.compact_votes) * 80) + IFNULL(SM2.votes, 0)) AS party_total
                        FROM lists l2
                        JOIN candidacies c2 ON l2.id = c2.list_id
                        LEFT JOIN (
                            SELECT c3.list_id, SUM(mbr2.vote_count) as votes
                            FROM modified_ballot_results mbr2
                            JOIN candidacies c3 ON mbr2.candidacy_id = c3.id
                            GROUP BY c3.list_id
                        ) AS SM2 ON l2.id = SM2.list_id
                        WHERE l2.election_id = 2026
                        GROUP BY l2.id, l2.supplementary_votes
                    ) AS ls_inner
                    CROSS JOIN (
                        SELECT (t.i * 10 + u.i + 1) AS n
                        FROM (SELECT 0 AS i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) AS u
                        CROSS JOIN (SELECT 0 AS i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) AS t
                    ) AS seq
                    WHERE seq.n <= 80
                ) AS all_quotients
                ORDER BY all_quotients.priority_value DESC
                LIMIT 80
            ) AS winners ON list_summary.id = winners.id
            GROUP BY list_summary.id, list_summary.list_number, list_summary.list_label, list_summary.party_total
            ORDER BY list_summary.list_number;
        ";

        // Exécution de la requête
        $results = DB::select($sql);

        // On renvoie le résultat au format JSON (ce que React attend !)
        return response()->json([
            'election_year' => 2026,
            'total_seats' => 80,
            'results' => $results
        ]);
    }

    public function results_by_year_and_list(Request $request)
    {
        // 1. Validated and retrieve query parameters
        $year = $request->input('year');
        $list_number = $request->input('list_number');

        if (!$year || !$list_number) {
            return response()->json([
                'error' => 'Missing required query parameters: year and list_number'
            ], 400);
        }

        // 2. Fetch all lists participating in this election to build the dynamic columns
        $participatingLists = DB::select("
        SELECT list_number
        FROM lists
        WHERE election_id = ?
        ORDER BY list_number ASC
    ", [$year]);

        // 3. Dynamically build the 'CASE WHEN' parts for each list found
        $pivotColumns = "";
        foreach ($participatingLists as $list) {
            $colName = str_pad($list->list_number, 2, '0', STR_PAD_LEFT);
            $pivotColumns .= "SUM(CASE WHEN l_src.list_number = {$list->list_number} THEN mbr.vote_count ELSE 0 END) AS '{$colName}', \n";
        }

        // 4. Construct the full SQL query
        $sql = "
        SELECT
            CONCAT(LPAD(l_own.list_number, 2, '0'), '.', LPAD(c.candidate_position, 2, '0')) AS 'N°',
            c.ballot_name AS 'ont obtenu des suffrages',

            {$pivotColumns}

            SUM(CASE WHEN mbr.source_list_id IS NULL THEN mbr.vote_count ELSE 0 END) AS 's/en-t.',
            c.compact_votes AS 'compacte',
            (SUM(IFNULL(mbr.vote_count, 0)) + c.compact_votes) AS total

        FROM candidacies c
        JOIN lists l_own ON c.list_id = l_own.id
        LEFT JOIN modified_ballot_results mbr ON c.id = mbr.candidacy_id
        LEFT JOIN lists l_src ON mbr.source_list_id = l_src.id

        WHERE l_own.election_id = ?
          AND l_own.list_number = ?

        GROUP BY c.id
        ORDER BY total DESC, c.candidate_position
    ";

        // 5. Execute the query
        $results = DB::select($sql, [$year, $list_number]);

        return response()->json($results);
    }
}
