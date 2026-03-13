<?php

namespace App\Models\Elections;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'ElectionList',
    description: 'A party list participating in an election',
    required: ['id', 'list_number']
)]
class ElectionList implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'Unique list identifier', example: 42)]
    public int $id;

    #[OA\Property(description: 'List number on the ballot', example: 3)]
    public int $list_number;

    #[OA\Property(description: 'Full list label', nullable: true, example: 'Parti Socialiste Fribourgeois')]
    public ?string $list_label;

    #[OA\Property(description: 'Short label / abbreviation', nullable: true, example: 'PSF')]
    public ?string $short_label;

    #[OA\Property(description: 'Display color in hex format', nullable: true, example: '#E3001B')]
    public ?string $color;

    public function __construct(
        int $id,
        int $list_number,
        ?string $list_label,
        ?string $short_label,
        ?string $color
    ) {
        $this->id = $id;
        $this->list_number = $list_number;
        $this->list_label = $list_label;
        $this->short_label = $short_label;
        $this->color = $color;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            id: (int) $row->id,
            list_number: (int) $row->list_number,
            list_label: isset($row->list_label) ? (string) $row->list_label : null,
            short_label: isset($row->short_label) ? (string) $row->short_label : null,
            color: isset($row->color) ? (string) $row->color : null,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'list_number' => $this->list_number,
            'list_label' => $this->list_label,
            'short_label' => $this->short_label,
            'color' => $this->color,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
