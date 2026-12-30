<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use pocketmine\math\Vector3;

final class Generator{
    public function __construct(
        private string $type,
        private int $tier,
        private Vector3 $position,
        private ?string $teamId = null
    ){}

    public function getType() : string{ return $this->type; }
    public function getTier() : int{ return $this->tier; }
    public function setTier(int $tier) : void{ $this->tier = $tier; }
    public function getPosition() : Vector3{ return $this->position; }
    public function getTeamId() : ?string{ return $this->teamId; }

    /** @return array<string, mixed> */
    public function toArray() : array{
        return [
            'type' => $this->type,
            'tier' => $this->tier,
            'x' => $this->position->getX(),
            'y' => $this->position->getY(),
            'z' => $this->position->getZ(),
            'team' => $this->teamId,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data) : self{
        return new self(
            (string) ($data['type'] ?? 'iron'),
            (int) ($data['tier'] ?? 1),
            new Vector3((float) ($data['x'] ?? 0), (float) ($data['y'] ?? 0), (float) ($data['z'] ?? 0)),
            isset($data['team']) && is_string($data['team']) ? $data['team'] : null
        );
    }
}
