<?php

namespace App\Models\Elections;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'Election',
    description: 'An election event',
    required: ['election_date', 'election_year', 'label', 'available', 'seats']
)]
class Election implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Full date of the election', example: '2021-11-28')]
    public string $election_date;

    #[OA\Property(description: 'Year of the election', example: 2021)]
    public int $election_year;

    #[OA\Property(description: 'Human-readable election label', example: 'Elections cantonales 2021')]
    public string $label;

    #[OA\Property(description: 'Whether electoral data is available via the API', example: true)]
    public bool $available;

    #[OA\Property(description: 'Optional informational note about the election', nullable: true, example: null)]
    public ?string $info;

    #[OA\Property(description: 'Optional warning note about data completeness', nullable: true, example: null)]
    public ?string $warning;

    #[OA\Property(description: 'Total number of seats at stake', example: 110)]
    public int $seats;

    public function __construct(
        string $election_date,
        int $election_year,
        string $label,
        bool $available,
        ?string $info,
        ?string $warning,
        int $seats
    ) {
        $this->election_date = $election_date;
        $this->election_year = $election_year;
        $this->label = $label;
        $this->available = $available;
        $this->info = $info;
        $this->warning = $warning;
        $this->seats = $seats;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            election_date: (string) $row->election_date,
            election_year: (int) $row->election_year,
            label: (string) $row->label,
            available: (bool) $row->available,
            info: isset($row->info) ? (string) $row->info : null,
            warning: isset($row->warning) ? (string) $row->warning : null,
            seats: isset($row->seats) ? (int) $row->seats : 80,
        );
    }

    public function toArray(): array
    {
        return [
            'election_date' => $this->election_date,
            'election_year' => $this->election_year,
            'label' => $this->label,
            'available' => $this->available,
            'info' => $this->info,
            'warning' => $this->warning,
            'seats' => $this->seats,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
