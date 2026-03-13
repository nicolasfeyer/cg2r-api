<?php

namespace App\Models\Analytics;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'TradeBalance',
    description: 'Vote trade balance for a single list: votes received from vs. given to other lists',
    required: ['list_number', 'party_name', 'incoming_votes', 'outgoing_votes', 'net_score']
)]
class TradeBalance implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'List number on the ballot', example: 3)]
    public int $list_number;

    #[OA\Property(description: 'Short label or full label of the list', example: 'PSF')]
    public string $party_name;

    #[OA\Property(description: 'Total votes received from other lists (panachage in)', example: 1240)]
    public int $incoming_votes;

    #[OA\Property(description: 'Total votes given to other lists (panachage out)', example: 890)]
    public int $outgoing_votes;

    #[OA\Property(description: 'Net balance: incoming − outgoing (can be negative)', example: 350)]
    public int $net_score;

    public function __construct(
        int $list_number,
        string $party_name,
        int $incoming_votes,
        int $outgoing_votes,
        int $net_score
    ) {
        $this->list_number = $list_number;
        $this->party_name = $party_name;
        $this->incoming_votes = $incoming_votes;
        $this->outgoing_votes = $outgoing_votes;
        $this->net_score = $net_score;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            list_number: (int) $row->list_number,
            party_name: (string) $row->party_name,
            incoming_votes: (int) $row->incoming_votes,
            outgoing_votes: (int) $row->outgoing_votes,
            net_score: (int) $row->net_score,
        );
    }

    public function toArray(): array
    {
        return [
            'list_number' => $this->list_number,
            'party_name' => $this->party_name,
            'incoming_votes' => $this->incoming_votes,
            'outgoing_votes' => $this->outgoing_votes,
            'net_score' => $this->net_score,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
