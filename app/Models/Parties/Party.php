<?php

namespace App\Models\Parties;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'Party',
    description: 'A political party with its historical name and color data',
    required: ['id', 'party_id', 'name']
)]
class Party implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Party history record identifier', example: 7)]
    public int $id;

    #[OA\Property(description: 'Parent party identifier', example: 3)]
    public int $party_id;

    #[OA\Property(description: 'Party name valid for the given period', example: 'Parti Socialiste Fribourgeois')]
    public string $name;

    #[OA\Property(description: 'Short name / abbreviation', nullable: true, example: 'PSF')]
    public ?string $short_name;

    #[OA\Property(description: 'Display color in hex format', nullable: true, example: '#E3001B')]
    public ?string $color;

    #[OA\Property(description: 'Date from which this name/color is valid', nullable: true, example: '2010-01-01')]
    public ?string $valid_from;

    #[OA\Property(description: 'Date until which this name/color is valid (null = still current)', nullable: true, example: null)]
    public ?string $valid_to;

    public function __construct(
        int $id,
        int $party_id,
        string $name,
        ?string $short_name,
        ?string $color,
        ?string $valid_from,
        ?string $valid_to
    ) {
        $this->id = $id;
        $this->party_id = $party_id;
        $this->name = $name;
        $this->short_name = $short_name;
        $this->color = $color;
        $this->valid_from = $valid_from;
        $this->valid_to = $valid_to;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            id: (int) $row->id,
            party_id: (int) $row->party_id,
            name: (string) $row->name,
            short_name: isset($row->short_name) ? (string) $row->short_name : null,
            color: isset($row->color) ? (string) $row->color : null,
            valid_from: isset($row->valid_from) ? (string) $row->valid_from : null,
            valid_to: isset($row->valid_to) ? (string) $row->valid_to : null,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'party_id' => $this->party_id,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'color' => $this->color,
            'valid_from' => $this->valid_from,
            'valid_to' => $this->valid_to,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
