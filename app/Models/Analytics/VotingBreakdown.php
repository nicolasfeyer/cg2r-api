<?php

namespace App\Models\Analytics;

use Illuminate\Contracts\Support\Arrayable;
use OpenApi\Attributes as OA;
use JsonSerializable;

#[OA\Schema(
    schema: 'VotingBreakdown',
    description: 'Full suffrage breakdown for a single list, split by vote type',
    required: ['list_number', 'list_label', 'nomin_modified', 'nomin_without_header', 'nomin_compact', 'compl_compact', 'compl_modified', 'total']
)]
class VotingBreakdown implements Arrayable, JsonSerializable
{
    #[OA\Property(description: 'List number on the ballot', example: 3)]
    public int $list_number;

    #[OA\Property(description: 'Full list label', example: 'Parti Socialiste Fribourgeois')]
    public string $list_label;

    #[OA\Property(description: 'Short label / abbreviation', nullable: true, example: 'PSF')]
    public ?string $short_label;

    #[OA\Property(description: 'Nominative votes from modified ballots (with header)', example: 4200)]
    public int $nomin_modified;

    #[OA\Property(description: 'Nominative votes from ballots cast without a list header', example: 310)]
    public int $nomin_without_header;

    #[OA\Property(description: 'Nominative compact votes: candidates × compact ballots', example: 8800)]
    public int $nomin_compact;

    #[OA\Property(description: 'Supplementary compact votes: (seats − candidates) × compact ballots', example: 440)]
    public int $compl_compact;

    #[OA\Property(description: 'Supplementary votes from modified ballots', example: 120)]
    public int $compl_modified;

    #[OA\Property(description: 'Grand total of all vote types', example: 13870)]
    public int $total;

    public function __construct(
        int $list_number,
        string $list_label,
        ?string $short_label,
        int $nomin_modified,
        int $nomin_without_header,
        int $nomin_compact,
        int $compl_compact,
        int $compl_modified,
        int $total
    ) {
        $this->list_number = $list_number;
        $this->list_label = $list_label;
        $this->short_label = $short_label;
        $this->nomin_modified = $nomin_modified;
        $this->nomin_without_header = $nomin_without_header;
        $this->nomin_compact = $nomin_compact;
        $this->compl_compact = $compl_compact;
        $this->compl_modified = $compl_modified;
        $this->total = $total;
    }

    public static function fromDatabase(object $row): self
    {
        return new self(
            list_number: (int) $row->list_number,
            list_label: (string) $row->list_label,
            short_label: isset($row->short_label) ? (string) $row->short_label : null,
            nomin_modified: (int) $row->nomin_modified,
            nomin_without_header: (int) $row->nomin_without_header,
            nomin_compact: (int) $row->nomin_compact,
            compl_compact: (int) $row->compl_compact,
            compl_modified: (int) $row->compl_modified,
            total: (int) $row->total,
        );
    }

    public function toArray(): array
    {
        return [
            'list_number' => $this->list_number,
            'list_label' => $this->list_label,
            'short_label' => $this->short_label,
            'nomin_modified' => $this->nomin_modified,
            'nomin_without_header' => $this->nomin_without_header,
            'nomin_compact' => $this->nomin_compact,
            'compl_compact' => $this->compl_compact,
            'compl_modified' => $this->compl_modified,
            'total' => $this->total,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
