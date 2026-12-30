<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;

final class Generator{
    public const TYPE_IRON = 'iron';
    public const TYPE_GOLD = 'gold';
    public const TYPE_DIAMOND = 'diamond';
    public const TYPE_EMERALD = 'emerald';

    /** @return string[] */
    public static function types() : array{
        return [self::TYPE_IRON, self::TYPE_GOLD, self::TYPE_DIAMOND, self::TYPE_EMERALD];
    }

    public function __construct(
        private string $type,
        private int $tier,
        private Vector3 $position,
        private ?string $teamId = null
    ){
        $this->tier = max(1, min(3, $this->tier));
    }

    public function getType() : string{
        return $this->type;
    }

    public function getTier() : int{
        return $this->tier;
    }

    public function setTier(int $tier) : void{
        $this->tier = max(1, min(3, $tier));
    }

    public function getPosition() : Vector3{
        return $this->position;
    }

    public function getTeamId() : ?string{
        return $this->teamId;
    }

    public function isTeamGenerator() : bool{
        return $this->teamId !== null;
    }

    public function getItem() : Item{
        return match($this->type){
            self::TYPE_GOLD => VanillaItems::GOLD_INGOT(),
            self::TYPE_DIAMOND => VanillaItems::DIAMOND(),
            self::TYPE_EMERALD => VanillaItems::EMERALD(),
            default => VanillaItems::IRON_INGOT(),
        };
    }

    /**
     * @param array<string, mixed> $timings
     */
    public function getInterval(array $timings) : float{
        $typeTimings = $timings[$this->type] ?? null;
        if(!is_array($typeTimings)){
            return match($this->type){
                self::TYPE_IRON => 1.5,
                self::TYPE_GOLD => 6.0,
                self::TYPE_DIAMOND => 30.0,
                default => 65.0,
            };
        }
        $value = $typeTimings['tier' . $this->tier] ?? null;
        return is_numeric($value) ? max(0.1, (float) $value) : 5.0;
    }

    public function cloneGenerator() : self{
        return new self($this->type, $this->tier, $this->position->asVector3(), $this->teamId);
    }

    /** @return array<string, mixed> */
    public function toArray() : array{
        return [
            'type' => $this->type,
            'tier' => $this->tier,
            'x' => $this->position->getFloorX(),
            'y' => $this->position->getFloorY(),
            'z' => $this->position->getFloorZ(),
            'team' => $this->teamId,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data) : ?self{
        $type = $data['type'] ?? null;
        if(!is_string($type) || !in_array($type, self::types(), true)){
            return null;
        }
        $tier = is_numeric($data['tier'] ?? null) ? (int) $data['tier'] : 1;
        $x = is_numeric($data['x'] ?? null) ? (int) $data['x'] : 0;
        $y = is_numeric($data['y'] ?? null) ? (int) $data['y'] : 64;
        $z = is_numeric($data['z'] ?? null) ? (int) $data['z'] : 0;
        $team = is_string($data['team'] ?? null) ? $data['team'] : null;
        return new self($type, $tier, new Vector3($x, $y, $z), $team);
    }
}
