<?php

namespace App\Models\Candidacies;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'CandidacySummary',
    description: "Search result summarising a person's candidacy history",
    required: ['person_id', 'known_names', 'total_campaigns', 'last_campaign_year']
)]
class CandidacySummary implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Unique person identifier', example: 42)]
    public int $person_id;

    #[OA\Property(description: 'All known ballot names, separated by " $$$ "', example: 'DUPONT Marie $$$ DUPONT-ROCHAT Marie')]
    public string $known_names;

    #[OA\Property(description: 'All known professions, separated by " $$$ " (null if none recorded)', nullable: true, example: 'Enseignante $$$ Directrice')]
    public ?string $known_professions;

    #[OA\Property(description: 'Total number of election campaigns', example: 3)]
    public int $total_campaigns;

    #[OA\Property(description: 'Year of the most recent campaign', example: 2021)]
    public int $last_campaign_year;

    public function __construct(
        int $person_id,
        string $known_names,
        ?string $known_professions,
        int $total_campaigns,
        int $last_campaign_year
    ) {
        $this->person_id = $person_id;
        $this->known_names = $known_names;
        $this->known_professions = $known_professions;
        $this->total_campaigns = $total_campaigns;
        $this->last_campaign_year = $last_campaign_year;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            person_id: (int) $row->person_id,
            known_names: (string) $row->known_names,
            known_professions: isset($row->known_professions) ? (string) $row->known_professions : null,
            total_campaigns: (int) $row->total_campaigns,
            last_campaign_year: (int) $row->last_campaign_year,
        );
    }

    public function toArray(): array
    {
        return [
            'person_id' => $this->person_id,
            'known_names' => $this->known_names,
            'known_professions' => $this->known_professions,
            'total_campaigns' => $this->total_campaigns,
            'last_campaign_year' => $this->last_campaign_year,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
