<?php

namespace App\Models\Elections;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'ElectionDetailedResult',
    description: 'Detailed ballot result for a single candidate, including panachage (cross-list votes)',
    required: ['no_candidate', 'name', 'incumbent', 'list_votes', 'without_header', 'compact', 'total']
)]
class ElectionDetailedResult implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Candidate number on the ballot (e.g. "03.02")', example: '03.02')]
    public string $no_candidate;

    #[OA\Property(description: 'Candidate full name as it appears on the ballot', example: 'DUPONT Marie')]
    public string $name;

    #[OA\Property(description: 'Whether the candidate was an incumbent at the time of the election', example: false)]
    public bool $incumbent;

    #[OA\Property(
        description: 'Party identifier for alliance lists (null if not an alliance)',
        nullable: true,
        example: 5
    )]
    public ?int $party_if_alliance;

    #[OA\Property(
        description: 'Votes received from each list, keyed by list number',
        type: 'object',
        additionalProperties: new OA\AdditionalProperties(type: 'integer'),
        example: ['1' => 120, '3' => 45]
    )]
    public array $list_votes = [];

    #[OA\Property(description: 'Votes received from ballots without a list header', example: 8)]
    public int $without_header;

    #[OA\Property(description: 'Votes received from compact (straight-ticket) ballots', example: 200)]
    public int $compact;

    #[OA\Property(description: 'Total votes received across all sources', example: 373)]
    public int $total;

    /** @var int[] */
    private array $list_numbers;

    public function __construct(object $row, array $participatingListNumbers)
    {
        $this->no_candidate = $row->no_candidate;
        $this->name = $row->name;
        $this->incumbent = (bool) $row->incumbent;
        $this->party_if_alliance = $row->party_if_alliance ?? null;
        $this->list_numbers = array_map('intval', $participatingListNumbers);
        $this->without_header = (int) $row->without_header;
        $this->compact = (int) $row->compact;
        $this->total = (int) $row->total;

        // Recover dynamic columns from SQL aliases: '01', '02', ...
        foreach ($this->list_numbers as $listNumber) {
            $colName = str_pad((string) $listNumber, 2, '0', STR_PAD_LEFT);
            $this->list_votes[$listNumber] = (int) ($row->{$colName} ?? 0);
        }
    }

    public function toArray(): array
    {
        return [
            'no_candidate' => $this->no_candidate,
            'name' => $this->name,
            'incumbent' => $this->incumbent,
            'party_if_alliance' => $this->party_if_alliance,
            'list_votes' => $this->list_votes,
            'without_header' => $this->without_header,
            'compact' => $this->compact,
            'total' => $this->total,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
