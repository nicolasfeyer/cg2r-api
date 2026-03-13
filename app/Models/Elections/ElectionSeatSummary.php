<?php

namespace App\Models\Elections;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'ElectionSeatSummary',
    description: 'Seat allocation result for a single list in an election',
    required: ['list_number', 'list_label', 'short_label', 'party_votes', 'seats_won', 'positioning', 'color']
)]
class ElectionSeatSummary implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'List number on the ballot', example: 3)]
    public int $list_number;

    #[OA\Property(description: 'Full list label', example: 'Parti Socialiste Fribourgeois')]
    public string $list_label;

    #[OA\Property(description: 'Short label / abbreviation', example: 'PSF')]
    public string $short_label;

    #[OA\Property(description: 'Total weighted votes obtained by the list', example: 15420)]
    public int $party_votes;

    #[OA\Property(description: 'Number of seats won after allocation', example: 17)]
    public int $seats_won;

    #[OA\Property(description: 'Left-right political positioning score', example: 30)]
    public int $positioning;

    #[OA\Property(description: 'Display color in hex format', example: '#E3001B')]
    public string $color;

    public function __construct(
        int $list_number,
        string $list_label,
        string $short_label,
        int $party_votes,
        int $seats_won,
        int $positioning,
        string $color
    ) {
        $this->list_number = $list_number;
        $this->list_label = $list_label;
        $this->short_label = $short_label;
        $this->party_votes = $party_votes;
        $this->seats_won = $seats_won;
        $this->positioning = $positioning;
        $this->color = $color;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            list_number: (int) $row->list_number,
            list_label: (string) $row->list_label,
            short_label: (string) $row->short_label,
            party_votes: (int) $row->party_votes,
            seats_won: (int) $row->seats_won,
            positioning: (int) $row->positioning,
            color: (string) $row->color,
        );
    }

    public function toArray(): array
    {
        return [
            'list_number' => $this->list_number,
            'list_label' => $this->list_label,
            'short_label' => $this->short_label,
            'party_votes' => $this->party_votes,
            'seats_won' => $this->seats_won,
            'positioning' => $this->positioning,
            'color' => $this->color,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
