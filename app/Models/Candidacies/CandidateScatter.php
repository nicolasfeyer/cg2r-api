<?php

namespace App\Models\Candidacies;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'CandidateScatter',
    description: 'Candidate data point for scatter-plot visualisation',
    required: ['election_year', 'candidacy_id', 'ballot_name', 'list_number', 'party_name', 'gender', 'age', 'elected', 'incumbent', 'total_votes', 'relative_performance']
)]
class CandidateScatter implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Year of the election', example: 2021)]
    public int $election_year;

    #[OA\Property(description: 'Unique candidacy identifier', example: 1042)]
    public int $candidacy_id;

    #[OA\Property(description: 'Full name as it appears on the ballot', example: 'DUPONT Marie')]
    public string $ballot_name;

    #[OA\Property(description: 'List number the candidate ran on', example: 3)]
    public int $list_number;

    #[OA\Property(description: 'Short label or full label of the list', example: 'PSF')]
    public string $party_name;

    #[OA\Property(description: 'Gender of the candidate', enum: ['M', 'F'], example: 'F')]
    public string $gender;

    #[OA\Property(description: 'Age of the candidate at the time of the election', example: 42)]
    public int $age;

    #[OA\Property(description: 'Whether the candidate was elected', example: true)]
    public bool $elected;

    #[OA\Property(description: 'Whether the candidate was an incumbent', example: false)]
    public bool $incumbent;

    #[OA\Property(description: 'Total votes received (compact + modified)', example: 873)]
    public int $total_votes;

    #[OA\Property(description: 'Performance relative to list average × 100', format: 'float', example: 112.5)]
    public float $relative_performance;

    public function __construct(
        int $election_year,
        int $candidacy_id,
        string $ballot_name,
        int $list_number,
        string $party_name,
        string $gender,
        int $age,
        bool $elected,
        bool $incumbent,
        int $total_votes,
        float $relative_performance
    ) {
        $this->election_year = $election_year;
        $this->candidacy_id = $candidacy_id;
        $this->ballot_name = $ballot_name;
        $this->list_number = $list_number;
        $this->party_name = $party_name;
        $this->gender = $gender;
        $this->age = $age;
        $this->elected = $elected;
        $this->incumbent = $incumbent;
        $this->total_votes = $total_votes;
        $this->relative_performance = $relative_performance;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            election_year: (int) $row->election_year,
            candidacy_id: (int) $row->candidacy_id,
            ballot_name: (string) $row->ballot_name,
            list_number: (int) $row->list_number,
            party_name: (string) $row->party_name,
            gender: (string) $row->gender,
            age: (int) $row->age,
            elected: (bool) $row->elected,
            incumbent: (bool) $row->incumbent,
            total_votes: (int) $row->total_votes,
            relative_performance: (float) $row->relative_performance,
        );
    }

    public function toArray(): array
    {
        return [
            'election_year' => $this->election_year,
            'candidacy_id' => $this->candidacy_id,
            'ballot_name' => $this->ballot_name,
            'list_number' => $this->list_number,
            'party_name' => $this->party_name,
            'gender' => $this->gender,
            'age' => $this->age,
            'elected' => $this->elected,
            'incumbent' => $this->incumbent,
            'total_votes' => $this->total_votes,
            'relative_performance' => $this->relative_performance,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
