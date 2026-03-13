<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;

trait ComputesSeatAllocation
{
    // -----------------------------------------------------------------------
    // Hare quota algorithm (used for elections up to and including 2001)
    // -----------------------------------------------------------------------
    private static string $HARE = "
            SELECT
                final.list_id,
                final.list_number,
                final.list_label,
                final.short_label,
                final.party_total AS party_votes,
                final.base_seats + IF(final.rnk <= tb.unallocated_seats, 1, 0) AS seats_won,
                final.positioning,
                final.color,
                (SELECT GROUP_CONCAT(party_id ORDER BY party_id ASC SEPARATOR '-')
                 FROM list_party_affiliation
                 WHERE list_id = final.list_id) AS party_group
            FROM (
                -- Step 3: rank rows by largest remainder (simulate ROW_NUMBER)
                SELECT
                    initial_seats.*,
                    @rnk := @rnk + 1 AS rnk
                FROM (
                    -- Step 1: compute initial seats and remainders
                    SELECT
                        ls.list_id,
                        ls.list_number,
                        ls.list_label,
                        ls.short_label,
                        ls.party_total,
                        ls.positioning,
                        ls.color,
                        FLOOR(ls.party_total / q.quotient) AS base_seats,
                        ls.party_total - (FLOOR(ls.party_total / q.quotient) * q.quotient) AS remainder
                    FROM (
                        -- Sub-query A: total votes per list
                        SELECT
                            l.id AS list_id, l.list_number, l.list_label, l.short_label,
                            (l.supplementary_votes + (MAX(c.compact_votes) * MAX(e.seats)) + IFNULL(MAX(SUM_MOD.votes), 0)) AS party_total,
                            l.positioning, l.color
                        FROM lists l
                        JOIN elections e ON l.election_id = e.id
                        JOIN candidacies c ON l.id = c.list_id
                        LEFT JOIN (
                            SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                            FROM modified_ballot_results mbr JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                            GROUP BY c_inner.list_id
                        ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                        WHERE YEAR(e.election_date) = ? AND e.power = ? -- PARAMETER 1
                        GROUP BY l.id, l.list_number, l.list_label, l.short_label, l.supplementary_votes, l.color, l.positioning
                    ) AS ls
                    CROSS JOIN (
                        -- Sub-query B: compute Hare quota
                        SELECT FLOOR(SUM(party_total) / MAX(seats)) + 1 AS quotient
                        FROM (
                            SELECT (l.supplementary_votes + (MAX(c.compact_votes) * MAX(e.seats)) + IFNULL(MAX(SUM_MOD.votes), 0)) AS party_total, MAX(e.seats) AS seats
                            FROM lists l
                            JOIN elections e ON l.election_id = e.id
                            JOIN candidacies c ON l.id = c.list_id
                            LEFT JOIN (
                                SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                                FROM modified_ballot_results mbr JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                                GROUP BY c_inner.list_id
                            ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                            WHERE YEAR(e.election_date) = ? AND e.power = ? -- PARAMETER 2
                            GROUP BY l.id, l.supplementary_votes
                        ) AS sub_q
                    ) AS q
                    ORDER BY remainder DESC, party_total DESC
                ) AS initial_seats
                CROSS JOIN (SELECT @rnk := 0) AS init_vars
            ) AS final
            CROSS JOIN (
                -- Step 2: count unallocated seats
                SELECT MAX(e_seats) - SUM(FLOOR(ls2.party_total / q2.quotient)) AS unallocated_seats
                FROM (
                    -- Sub-query C: total votes to sum initial seats
                    SELECT (l.supplementary_votes + (MAX(c.compact_votes) * MAX(e.seats)) + IFNULL(MAX(SUM_MOD.votes), 0)) AS party_total, MAX(e.seats) AS e_seats
                    FROM lists l
                    JOIN elections e ON l.election_id = e.id
                    JOIN candidacies c ON l.id = c.list_id
                    LEFT JOIN (
                        SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                        FROM modified_ballot_results mbr JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                        GROUP BY c_inner.list_id
                    ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                    WHERE YEAR(e.election_date) = ? AND e.power = ? -- PARAMETER 3
                    GROUP BY l.id, l.supplementary_votes
                ) AS ls2
                CROSS JOIN (
                    -- Sub-query D: recompute quota
                    SELECT FLOOR(SUM(party_total) / MAX(seats)) + 1 AS quotient
                    FROM (
                        SELECT (l.supplementary_votes + (MAX(c.compact_votes) * MAX(e.seats)) + IFNULL(MAX(SUM_MOD.votes), 0)) AS party_total, MAX(e.seats) AS seats
                        FROM lists l
                        JOIN elections e ON l.election_id = e.id
                        JOIN candidacies c ON l.id = c.list_id
                        LEFT JOIN (
                            SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                            FROM modified_ballot_results mbr JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                            GROUP BY c_inner.list_id
                        ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                        WHERE YEAR(e.election_date) = ? AND e.power = ? -- PARAMETER 4
                        GROUP BY l.id, l.supplementary_votes
                    ) AS sub_q2
                ) AS q2
            ) AS tb
            ORDER BY final.list_number;
    ";

    // -----------------------------------------------------------------------
    // Hagenbach-Bischoff quota algorithm (used for elections from 2002 onward)
    // -----------------------------------------------------------------------
    private static string $HAGENBACH_BISCHFF = "
            SELECT
                list_summary.id AS list_id,
                list_summary.list_number,
                list_summary.list_label,
                list_summary.short_label,
                list_summary.party_total AS party_votes,
                COUNT(winners.priority_value) AS seats_won,
                list_summary.positioning,
                list_summary.color,

                -- Party group to identify alliances in stats
                (SELECT GROUP_CONCAT(party_id ORDER BY party_id ASC SEPARATOR '-')
                 FROM list_party_affiliation
                 WHERE list_id = list_summary.id) AS party_group

            FROM (
                -- 1. List summary
                SELECT
                    l.id, l.list_number, l.list_label, l.short_label,
                    (l.supplementary_votes + (MAX(c.compact_votes) * MAX(e.seats)) + IFNULL(MAX(SUM_MOD.votes), 0)) AS party_total,
                    l.positioning,
                    l.color
                FROM lists l
                JOIN elections e ON l.election_id = e.id
                JOIN candidacies c ON l.id = c.list_id
                LEFT JOIN (
                    SELECT c_inner.list_id, SUM(mbr.vote_count) as votes
                    FROM modified_ballot_results mbr
                    JOIN candidacies c_inner ON mbr.candidacy_id = c_inner.id
                    GROUP BY c_inner.list_id
                ) AS SUM_MOD ON l.id = SUM_MOD.list_id
                WHERE YEAR(e.election_date) = ? AND e.power = ?
                GROUP BY l.id, l.list_number, l.list_label, l.short_label, l.supplementary_votes, l.color, l.positioning
            ) AS list_summary
            LEFT JOIN (
                -- 2. Compute winners using ranked d'Hondt-style quotients
                SELECT ranked_winners.id, ranked_winners.priority_value
                FROM (
                    SELECT sorted_quotients.*, @rnk_hb := @rnk_hb + 1 AS rnk
                    FROM (
                        SELECT
                            ls_inner.id,
                            ls_inner.party_total,
                            (ls_inner.party_total / seq.n) AS priority_value,
                            (ls_inner.party_total - (FLOOR(ls_inner.party_total / global_stats.quotient) * global_stats.quotient)) AS remainder,
                            global_stats.seats
                        FROM (
                            SELECT
                                l2.id,
                                (l2.supplementary_votes + (MAX(c2.compact_votes) * MAX(e2.seats)) + IFNULL(MAX(SM2.votes), 0)) AS party_total
                            FROM lists l2
                            JOIN elections e2 ON l2.election_id = e2.id
                            JOIN candidacies c2 ON l2.id = c2.list_id
                            LEFT JOIN (
                                SELECT c3.list_id, SUM(mbr2.vote_count) as votes
                                FROM modified_ballot_results mbr2
                                JOIN candidacies c3 ON mbr2.candidacy_id = c3.id
                                GROUP BY c3.list_id
                            ) AS SM2 ON l2.id = SM2.list_id
                            WHERE YEAR(e2.election_date) = ? AND e2.power = ?
                            GROUP BY l2.id, l2.supplementary_votes
                        ) AS ls_inner
                        CROSS JOIN (
                            -- Dynamic electoral quota (e.seats + 1)
                            SELECT FLOOR(SUM(party_total) / (MAX(seats) + 1)) + 1 AS quotient, MAX(seats) AS seats
                            FROM (
                                SELECT (l_g.supplementary_votes + (MAX(c_g.compact_votes) * MAX(e_g.seats)) + IFNULL(MAX(SM_g.votes), 0)) AS party_total, MAX(e_g.seats) AS seats
                                FROM lists l_g
                                JOIN elections e_g ON l_g.election_id = e_g.id
                                JOIN candidacies c_g ON l_g.id = c_g.list_id
                                LEFT JOIN (
                                    SELECT c3_g.list_id, SUM(mbr_g.vote_count) as votes
                                    FROM modified_ballot_results mbr_g JOIN candidacies c3_g ON mbr_g.candidacy_id = c3_g.id GROUP BY c3_g.list_id
                                ) AS SM_g ON l_g.id = SM_g.list_id
                                WHERE YEAR(e_g.election_date) = ? AND e_g.power = ?
                                GROUP BY l_g.id, l_g.supplementary_votes
                            ) AS global_totals
                        ) AS global_stats
                        CROSS JOIN (
                            -- Sequence generator 1..100
                            SELECT (t.i * 10 + u.i + 1) AS n
                            FROM (SELECT 0 AS i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) AS u
                            CROSS JOIN (SELECT 0 AS i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) AS t
                        ) AS seq
                        WHERE seq.n <= global_stats.seats
                        -- Apply Art. 75: sort by quotient, then remainder (Art. 74), then total
                        ORDER BY
                            priority_value DESC,
                            remainder DESC,
                            party_total DESC
                    ) AS sorted_quotients
                    CROSS JOIN (SELECT @rnk_hb := 0) AS init_var
                ) AS ranked_winners
                WHERE ranked_winners.rnk <= ranked_winners.seats

            ) AS winners ON list_summary.id = winners.id
            GROUP BY list_summary.id, list_summary.list_number, list_summary.list_label, list_summary.short_label, list_summary.party_total, list_summary.color, list_summary.positioning
            ORDER BY list_summary.list_number;
    ";

    /**
     * Core seat calculation using the official cantonal rules.
     * Dispatches to Hare (≤ 2001) or Hagenbach-Bischoff (> 2001).
     */
    private function getSeatSummaryRows(string $power, int $year): array
    {
        if ($year <= 2001) {
            return DB::select(self::$HARE, [$year, $power, $year, $power, $year, $power, $year, $power]);
        }

        return DB::select(self::$HAGENBACH_BISCHFF, [$year, $power, $year, $power, $year, $power]);
    }
}
